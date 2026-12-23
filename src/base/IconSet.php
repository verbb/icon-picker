<?php
namespace verbb\iconpicker\base;

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\helpers\IconFilesystem;
use verbb\iconpicker\helpers\IconPickerHelper;
use verbb\iconpicker\models\Icon;
use verbb\iconpicker\records\IconSet as IconSetRecord;

use Craft;
use craft\base\SavableComponent;
use craft\helpers\App;
use craft\helpers\FileHelper;
use craft\helpers\Json;
use craft\helpers\UrlHelper;
use craft\validators\HandleValidator;
use craft\validators\UniqueValidator;

use yii\base\InvalidArgumentException;

abstract class IconSet extends SavableComponent implements IconSetInterface, \JsonSerializable
{
    // Static Methods
    // =========================================================================

    public static function getCacheKey(string $handle): string
    {
        $settings = IconPicker::$plugin->getSettings();
        // Resolved settings also cover project config, aliases and environment overrides. The URL icons are served from isn't
        // part of the key, because an automatically detected `@web` differs between web and console requests, and nothing
        // cached depends on it.
        $source = [FileHelper::normalizePath(App::parseEnv($settings->iconSetsPath))];

        // A separate key for filesystems keeps the local folder's existing caches valid
        if ($settings->usesIconSetsFs()) {
            $source = ['fs', $settings->getIconSetsFsHandle(), $settings->getIconSetsSubpath()];
        }

        return 'icon-picker:v7:' . $handle . ':' . hash('sha256', Json::encode($source));
    }


    // Properties
    // =========================================================================

    public ?string $name = null;
    public ?string $handle = null;
    public ?string $type = null;
    public ?int $sortOrder = null;
    public ?string $uid = null;

    public string $cssAttribute = 'class';
    public array $icons = [];
    public array $fonts = [];
    public array $spriteSheets = [];
    public array $scripts = [];

    private bool|string $_enabled = true;
    private bool $_refreshMetadata = false;
    private array $_metadata = [];


    // Public Methods
    // =========================================================================

    public function jsonSerialize(): mixed
    {
        // Return a minimal array for the front-end Vue field
        return array_filter([
            'icons' => $this->icons,
            'fonts' => $this->fonts,
            'spriteSheets' => $this->spriteSheets,
            'scripts' => $this->scripts,
            'cssAttribute' => $this->cssAttribute,
        ]);
    }

    public function getName(): string
    {
        return $this->name ?? '';
    }

    public function getHandle(): string
    {
        return $this->handle ?? '';
    }

    public function getEnabled(bool $parse = true): bool|string
    {
        if ($parse) {
            return App::parseBooleanEnv($this->_enabled) ?? true;
        }

        return $this->_enabled;
    }

    public function setEnabled(bool|string $name): void
    {
        $this->_enabled = $name;
    }

    public function getSettingsHtml(): ?string
    {
        return null;
    }

    public function getSettings(): array
    {
        $settings = parent::getSettings();

        // Project config removes empty arrays. Preserve an explicit empty selection;
        // Craft converts the JSON back to the provider's array property on load.
        if (isset($settings['variants']) && $settings['variants'] === []) {
            $settings['variants'] = '[]';
        }

        return $settings;
    }

    public function populateIcons(bool $fromCache = true): void
    {
        $settings = IconPicker::$plugin->getSettings();
        $cacheKey = self::getCacheKey((string)$this->handle);

        // Check to see if loaded in-memory already, rather than loading from the cache
        if ($fromCache && ($preloadedData = IconPicker::$plugin->getIconSets()->getPreloadedIconSet($cacheKey))) {
            $this->setAttributes($preloadedData->getAttributes(), false);

            return;
        }

        $source = $this->_getCatalogSource();

        // A catalog cached under this key before the set's settings changed, such as one kept for the local folder while
        // the set was edited using a filesystem, describes other icons and is built again.
        if ($fromCache && $settings->enableCache) {
            if (($cachedData = Craft::$app->getCache()->get($cacheKey)) && ($cachedData = $this->_unserializeFromCache($cachedData, $source))) {
                $this->setAttributes($cachedData, false);

                // Save the data as preloaded, in case we need it again for the same request.
                // Faster than the cache for large icon sets
                IconPicker::$plugin->getIconSets()->setPreloadedIconSet($cacheKey, $this);

                return;
            }
        }

        // A forced rebuild must replace every derived value, even on a reused
        // instance in a queue worker or after this request has opened the picker.
        $this->icons = [];
        $this->fonts = [];
        $this->spriteSheets = [];
        $this->scripts = [];
        $this->_metadata = [];
        $this->_refreshMetadata = !$fromCache;

        $fsRequests = IconFilesystem::getRequestCount();
        $fsFailures = IconFilesystem::getFailureCount();

        // Populates the icons (and fonts/spritesheets) based on the icon set class.
        $this->fetchIcons();

        // Save the icon set to the cache, if using
        if ($settings->enableCache) {
            // A filesystem error leaves the catalog incomplete, and Craft's Local filesystem lists a folder it can't
            // read as empty, so only keep these briefly and build them again once the filesystem answers.
            $failed = IconFilesystem::getFailureCount() > $fsFailures;
            $emptyFromFs = !$this->icons && IconFilesystem::getRequestCount() > $fsRequests;
            $duration = $failed || $emptyFromFs ? IconFilesystem::FAILED_READ_DURATION : null;

            Craft::$app->getCache()->set($cacheKey, $this->_serializeToCache($this, $source), $duration);
        }

        // Save the data as preloaded, in case we need it again for the same request.
        // Faster than the cache for large icon sets
        IconPicker::$plugin->getIconSets()->setPreloadedIconSet($cacheKey, $this);
    }

    public function fetchIcons(): void
    {
        return;
    }

    public function getMetadata(string $path, string $key): ?string
    {
        // Get or set the metadata from the cache
        $metadata = $this->_fetchMetadata($path);
        $itemMetadata = $metadata[$key] ?? [];

        if ($itemMetadata) {
            if (!is_array($itemMetadata)) {
                $itemMetadata = [$itemMetadata];
            }

            return implode(' ', $itemMetadata);
        }

        return null;
    }

    /**
     * Returns the fonts this icon set needs, with any URLs resolved for the current request.
     */
    public function getFonts(): array
    {
        return $this->fonts;
    }

    public function getSpriteSheets(bool $includeSprites = false): array
    {
        // CP only needs name + url to fetch the sheet once. The parsed `sprites`
        // map is large and unused by the field UI — keep it opt-in for diagnostics.
        $spriteSheets = [];
        $usesFs = IconFilesystem::isEnabled();
        // Sheets on a filesystem are keyed by their path relative to the icon root, rather than a local path
        $iconSetsPath = $usesFs ? '' : FileHelper::normalizePath(IconPicker::$plugin->getSettings()->getIconSetsPath());

        foreach ($this->spriteSheets as $spriteSheet => $sprites) {
            $spriteSheet = (string)$spriteSheet;

            $row = [
                'url' => IconPickerHelper::getUrlForPath($spriteSheet),
                'name' => pathinfo($spriteSheet, PATHINFO_FILENAME),
                'path' => $usesFs ? ltrim($spriteSheet, '/') : ltrim(str_replace($iconSetsPath, '', FileHelper::normalizePath($spriteSheet)), '/\\'),
            ];

            if ($includeSprites) {
                $row['sprites'] = $sprites;
            }

            $spriteSheets[] = $row;
        }

        return $spriteSheets;
    }

    /**
     * Load fonts / spritesheets / scripts for a field without hydrating the icon catalog.
     * Used by `resources-for-field` so a saved glyph/sprite/css value can paint its chip
     * without decoding thousands of Icon models.
     */
    public function populateResources(bool $fromCache = true): void
    {
        $settings = IconPicker::$plugin->getSettings();
        $cacheKey = self::getCacheKey((string)$this->handle);

        if ($fromCache && ($preloadedData = IconPicker::$plugin->getIconSets()->getPreloadedIconSet($cacheKey))) {
            $this->fonts = $preloadedData->fonts;
            $this->spriteSheets = $preloadedData->spriteSheets;
            $this->scripts = $preloadedData->scripts;
            $this->cssAttribute = $preloadedData->cssAttribute;

            return;
        }

        if ($fromCache && $settings->enableCache) {
            // Element indexes ask for resources once per element, so decode the cached catalog once per request
            $iconSets = IconPicker::$plugin->getIconSets();
            $resources = $iconSets->getPreloadedResources($cacheKey);

            if ($resources === null && ($cachedData = Craft::$app->getCache()->get($cacheKey)) && ($data = Json::decode($cachedData)) && ($data['source'] ?? null) === $this->_getCatalogSource()) {
                $resources = [
                    'fonts' => $data['fonts'] ?? [],
                    'spriteSheets' => $data['spriteSheets'] ?? [],
                    'scripts' => $data['scripts'] ?? [],
                    'cssAttribute' => $data['cssAttribute'] ?? 'class',
                ];

                $iconSets->setPreloadedResources($cacheKey, $resources);
            }

            if ($resources !== null) {
                $this->fonts = $resources['fonts'];
                $this->spriteSheets = $resources['spriteSheets'];
                $this->scripts = $resources['scripts'];
                $this->cssAttribute = $resources['cssAttribute'];
                // Intentionally leave `icons` empty — callers only need resources.

                return;
            }
        }

        // Cold cache: full populate (also writes the slim v2 blob).
        $this->populateIcons($fromCache);
    }

    /**
     * Whether this set's icons carry a display value other than their stored value, such as Feather's inline SVG.
     * Saved field values only store the value, so fields load the set's icons to find it. Sets whose icons only show
     * their value can return false, so fields don't load every icon to show a saved one.
     */
    public function hasIconDisplayValues(): bool
    {
        return true;
    }

    public function getCpEditUrl(): ?string
    {
        return UrlHelper::cpUrl('icon-picker/settings/icon-sets/edit/' . $this->id);
    }

    public function getResourcesForIcon(Icon $icon): array
    {
        $this->populateResources();

        return [
            'fonts' => $this->getFonts(),
            'spriteSheets' => $this->getSpriteSheets(),
            'scripts' => $this->scripts,
        ];
    }

    public function getIconDiagnosticsSummary(Icon $icon): array
    {
        return $icon->toArray();
    }

    public function getDiagnosticsSummary(): array
    {
        return [];
    }


    // Protected Methods
    // =========================================================================

    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['name', 'handle'], 'required'];
        $rules[] = [['name'], 'string', 'max' => 255];
        $rules[] = [['handle'], 'string', 'max' => 64];
        $rules[] = [['handle'], HandleValidator::class];
        $rules[] = [['handle'], UniqueValidator::class, 'targetClass' => IconSetRecord::class];

        return $rules;
    }


    // Private Methods
    // =========================================================================

    private function _serializeToCache(IconSet $iconSet, string $source): string
    {
        $icons = [];
        $data = $iconSet->jsonSerialize();
        $data['source'] = $source;

        foreach ($iconSet->icons as $key => $icon) {
            $data['icons'][$key] = $icon->serializeValueForCache();
        }

        return Json::encode($data);
    }

    private function _unserializeFromCache(string $data, string $source): ?array
    {
        $data = Json::decode($data);

        if (($data['source'] ?? null) !== $source) {
            return null;
        }

        unset($data['source']);
        $icons = $data['icons'] ?? [];

        foreach ($icons as $key => $icon) {
            // Drop any legacy SVG markup that may still sit in an old blob shape.
            if (($icon['type'] ?? null) === Icon::TYPE_SVG) {
                unset($icon['displayValue']);
            }

            $data['icons'][$key] = new Icon($icon);
        }

        return $data;
    }

    /**
     * Returns a hash of the set's type and settings, which a cached catalog must have been built from to be used.
     */
    private function _getCatalogSource(): string
    {
        // A set type that declares its own catalog properties would otherwise list values that building the catalog sets
        $settings = array_diff_key($this->getSettings(), array_flip(['cssAttribute', 'icons', 'fonts', 'spriteSheets', 'scripts']));

        return hash('sha256', Json::encode([static::class, $settings]));
    }

    private function _fetchMetadata(string $path): ?array
    {
        if (array_key_exists($path, $this->_metadata)) {
            return $this->_metadata[$path];
        }

        $usesFs = IconFilesystem::isEnabled();
        $cacheKey = 'icon-picker-metadata: ' . md5($usesFs ? IconFilesystem::getCacheKey('metadata:' . $path) : $path);

        if ($this->_refreshMetadata) {
            Craft::$app->getCache()->delete($cacheKey);
        }

        return $this->_metadata[$path] = Craft::$app->getCache()->getOrSet($cacheKey, function() use ($path, $usesFs) {
            // On a filesystem, the path is relative to the icon root. Most folders have no metadata, so check for the
            // file first rather than logging a failed read.
            if ($usesFs) {
                $contents = IconFilesystem::fileExists($path) ? IconFilesystem::read($path) : null;

                return $contents !== null ? $this->_decodeMetadata($contents, IconFilesystem::getFsPath($path)) : null;
            }

            $filename = basename($path);
            $folderPath = str_replace($filename, '', $path);

            $metadataFiles = IconPickerHelper::getFiles($folderPath, [
                'only' => [$filename],
                'recursive' => false,
            ]);

            $metadataFile = $metadataFiles[0] ?? null;

            if ($metadataFile) {
                return $this->_decodeMetadata((string)file_get_contents($metadataFile), $metadataFile);
            }

            return null;
        });
    }

    private function _decodeMetadata(string $contents, string $path): ?array
    {
        // Editors such as Notepad can save JSON with a byte order mark, which PHP doesn't accept as JSON
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);

        try {
            $metadata = Json::decode($contents);
        } catch (InvalidArgumentException $e) {
            // Metadata only adds search keywords, so a mistake in a hand-written file mustn't stop the icons loading
            IconPicker::error('Unable to read icon metadata in “' . $path . '”: ' . $e->getMessage());

            return null;
        }

        if (!is_array($metadata)) {
            IconPicker::error('Unable to read icon metadata in “' . $path . '”: it must be a JSON object.');

            return null;
        }

        return $metadata;
    }
}
