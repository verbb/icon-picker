<?php
namespace verbb\iconpicker\iconsets;

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\helpers\IconFilesystem;
use verbb\iconpicker\helpers\IconPickerHelper;
use verbb\iconpicker\models\Icon;

use Craft;
use craft\helpers\Json;

use Throwable;

use FontLib\Font;
use FontLib\TrueType\File as FontFile;

class WebFont extends IconSet
{
    // Static Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('icon-picker', 'Web Font');
    }


    // Properties
    // =========================================================================

    public ?string $fontFile = null;


    // Public Methods
    // =========================================================================

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('icon-picker/icon-sets/web-font', [
            'iconSet' => $this,
        ]);
    }

    public function getFolderOptions(): array
    {
        $options = [];

        // Only formats FontLib can glyph-index (TTF / OTF / WOFF). WOFF2 is listed in
        // some kits but cannot be parsed for the catalog — omit it from the picker (#107).
        if (IconFilesystem::isEnabled()) {
            $fonts = IconFilesystem::findFiles('', [
                'only' => ['*.ttf', '*.woff', '*.otf'],
                'recursive' => false,
            ]);

            foreach ($fonts as $font) {
                $options[] = ['label' => '/' . $font, 'value' => basename($font)];
            }

            return IconPickerHelper::withMissingOption($options, $this->fontFile, IconFilesystem::fileExists((string)$this->fontFile));
        }

        $settings = IconPicker::$plugin->getSettings();
        $iconSetsPath = $settings->getIconSetsPath();

        // Unlike `findFiles()`, this returns no files rather than throwing when the folder is missing
        $fonts = IconPickerHelper::getFiles($iconSetsPath, [
            'only' => ['*.ttf', '*.woff', '*.otf'],
            'recursive' => false,
        ]);

        foreach ($fonts as $font) {
            $path = str_replace($iconSetsPath, '', $font);
            $filename = basename($font);

            $options[] = ['label' => $path, 'value' => $filename];
        }

        return IconPickerHelper::withMissingOption($options, $this->fontFile, is_file($iconSetsPath . DIRECTORY_SEPARATOR . $this->fontFile));
    }

    public function fetchIcons(): void
    {
        if (!$this->fontFile) {
            return;
        }

        // Guard saved configs that still point at a .woff2 from older docs/UI.
        if (strtolower(pathinfo($this->fontFile, PATHINFO_EXTENSION)) === 'woff2') {
            IconPicker::error('Web Font icon set “' . $this->handle . '” uses a .woff2 file. Glyph indexing requires .ttf, .woff, or .otf — use one of those beside (or instead of) the woff2.');

            return;
        }

        if (IconFilesystem::isEnabled()) {
            $this->_fetchFilesystemIcons();

            return;
        }

        // Only resolve the local folder once the filesystem is ruled out, because resolving it creates the folder
        $iconSetsPath = IconPicker::$plugin->getSettings()->getIconSetsPath();
        $fontFilename = pathinfo($this->fontFile, PATHINFO_FILENAME);

        $fonts = array_filter([IconPickerHelper::findFile($iconSetsPath, (string)$this->fontFile)]);

        $metadataPath = $iconSetsPath . DIRECTORY_SEPARATOR . $fontFilename . '-metadata.json';

        foreach ($fonts as $key => $file) {
            $glyphs = $this->_fetchFontGlyphs($file);

            foreach ($glyphs as $i => $glyph) {
                // Find any metadata alongside the icons
                $keywords = $this->getMetadata($metadataPath, $glyph['name']);

                $this->icons[] = new Icon([
                    'type' => Icon::TYPE_GLYPH,
                    'iconSet' => $fontFilename,
                    'iconSetHandle' => $this->handle,
                    'value' => $glyph['name'] . ':' . $glyph['glyphId'],
                    'keywords' => $keywords,
                ]);
            }

            // Cache the font's path, not its URL, which can depend on the request
            $this->fonts[] = [
                'type' => 'local',
                'name' => IconPickerHelper::getFontClass($fontFilename),
                'path' => basename($file),
            ];
        }
    }

    public function getFonts(): array
    {
        $root = IconFilesystem::isEnabled() ? '' : IconPicker::$plugin->getSettings()->getIconSetsPath() . DIRECTORY_SEPARATOR;

        return array_map(function(array $font) use ($root) {
            if (isset($font['path'])) {
                $font['url'] = IconPickerHelper::getUrlForPath($root . $font['path']);
                unset($font['path']);
            }

            return $font;
        }, $this->fonts);
    }

    public function getDiagnosticsSummary(): array
    {
        if (IconFilesystem::isEnabled()) {
            $path = (string)IconFilesystem::normalizePath((string)$this->fontFile);

            $lines = [
                'Font Filesystem Path: ' . IconFilesystem::getFsPath($path),
                'Font URL: ' . IconPickerHelper::getUrlForPath($path),
            ];
        } else {
            $settings = IconPicker::$plugin->getSettings();
            $iconSetsPath = $settings->getIconSetsPath();

            $fullPath = $iconSetsPath . DIRECTORY_SEPARATOR . $this->fontFile;

            $lines = [
                'Font Path: ' . $fullPath,
                'Font URL: ' . IconPickerHelper::getUrlForPath($fullPath),
            ];
        }

        if ($this->fontFile && strtolower(pathinfo($this->fontFile, PATHINFO_EXTENSION)) === 'woff2') {
            $lines[] = 'Warning: .woff2 cannot be glyph-indexed. Use .ttf, .woff, or .otf for the Web Font icon set.';
        }

        return $lines;
    }


    // Protected Methods
    // =========================================================================

    protected function defineRules(): array
    {
        $rules = parent::defineRules();

        $rules[] = [['fontFile'], 'required'];
        $rules[] = [
            ['fontFile'],
            function(string $attribute) {
                if (!$this->fontFile) {
                    return;
                }

                $ext = strtolower(pathinfo($this->fontFile, PATHINFO_EXTENSION));

                if ($ext === 'woff2') {
                    $this->addError($attribute, Craft::t(
                        'icon-picker',
                        'WOFF2 files cannot be used for glyph indexing. Choose a .ttf, .woff, or .otf file (you can still serve .woff2 on the front end separately).'
                    ));
                } elseif (!in_array($ext, ['ttf', 'woff', 'otf'], true)) {
                    $this->addError($attribute, Craft::t(
                        'icon-picker',
                        'Font file must be a .ttf, .woff, or .otf file.'
                    ));
                }
            },
        ];

        return $rules;
    }


    // Private Methods
    // =========================================================================

    private function _fetchFilesystemIcons(): void
    {
        $fontFile = IconFilesystem::normalizePath((string)$this->fontFile);

        if (!$fontFile) {
            return;
        }

        // FontLib can only parse a local file, so index a temporary copy
        $tempPath = IconFilesystem::downloadToTemp($fontFile);

        if ($tempPath === null) {
            return;
        }

        try {
            $glyphs = $this->_fetchFontGlyphs($tempPath, IconFilesystem::getFsPath($fontFile));
        } finally {
            @unlink($tempPath);
        }

        $fontFilename = pathinfo($fontFile, PATHINFO_FILENAME);
        $folder = dirname($fontFile);
        $metadataPath = ($folder !== '.' ? $folder . '/' : '') . $fontFilename . '-metadata.json';

        foreach ($glyphs as $glyph) {
            // Find any metadata alongside the icons
            $keywords = $this->getMetadata($metadataPath, $glyph['name']);

            $this->icons[] = new Icon([
                'type' => Icon::TYPE_GLYPH,
                'iconSet' => $fontFilename,
                'iconSetHandle' => $this->handle,
                'value' => $glyph['name'] . ':' . $glyph['glyphId'],
                'keywords' => $keywords,
            ]);
        }

        $this->fonts[] = [
            'type' => 'local',
            'name' => IconPickerHelper::getFontClass($fontFilename),
            'path' => $fontFile,
        ];
    }

    private function _fetchFontGlyphs(string $file, ?string $label = null): array
    {
        $items = [];

        try {
            $font = Font::load($file);
            $font->parse();

            if ($font) {
                $glyphs = $this->_getFontCharMap($font);
                $names = $font->getData('post', 'names');
                $materialNames = null;

                // Support specific icon kits where they don't contain names
                if (!$names && $font->getFontName() == 'Material Icons') {
                    // Unicode assignments remain stable when font releases reorder glyphs.
                    $materialNames = Json::decodeFromFile(dirname(__DIR__) . '/json/material.json');
                }

                foreach ($glyphs as $id => $gid) {
                    // Material's ASCII glyphs are ligature inputs, not selectable icons.
                    if ($materialNames !== null && (($id >= 48 && $id <= 57) || $id === 95 || ($id >= 97 && $id <= 122))) {
                        continue;
                    }

                    $items[] = [
                        'name' => ($materialNames !== null ? ($materialNames[$id] ?? null) : ($names[$gid] ?? null)) ?? sprintf("uni%04x", $id),
                        'glyphIndex' => $gid,
                        'glyphId' => $id,
                    ];
                }
            }
        } catch (Throwable $e) {
            IconPicker::error('Error processing icon font ' . ($label ?? $file) . ': ' . $e->getMessage());
        }

        return $items;
    }

    /**
     * Returns the font's code point → glyph map. `getUnicodeCharMap()` only reads one of the font's tables, usually the one
     * that stops at U+FFFF, while fonts such as Material Design Icons keep all of their icons above that in another.
     */
    private function _getFontCharMap(FontFile $font): array
    {
        $map = $font->getUnicodeCharMap() ?? [];
        // Some fonts, such as Font Awesome 6, repeat icons at a second code point, so only add glyphs the first table doesn’t list
        $listed = array_flip($map);

        foreach ($font->getData('cmap', 'subtables') as $subtable) {
            if ($subtable['platformID'] !== 0 && ($subtable['platformID'] !== 3 || $subtable['platformSpecificID'] !== 10)) {
                continue;
            }

            foreach ($subtable['glyphIndexArray'] ?? [] as $id => $glyphIndex) {
                if (!isset($map[$id]) && !isset($listed[$glyphIndex])) {
                    $map[$id] = $glyphIndex;
                }
            }
        }

        return $map;
    }
}
