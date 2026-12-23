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

use Cake\Utility\Xml as XmlParser;
use Cake\Utility\Hash;

class SvgSprite extends IconSet
{
    // Static Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('icon-picker', 'SVG Sprite');
    }


    // Properties
    // =========================================================================

    public ?string $spriteFile = null;


    // Public Methods
    // =========================================================================

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('icon-picker/icon-sets/svg-sprite', [
            'iconSet' => $this,
        ]);
    }

    public function getFolderOptions(): array
    {
        $options = [];

        if (IconFilesystem::isEnabled()) {
            $spriteSheets = IconFilesystem::findFiles('', [
                'only' => ['*-sprites.svg'],
                'recursive' => false,
            ]);

            foreach ($spriteSheets as $spriteSheet) {
                $options[] = ['label' => '/' . $spriteSheet, 'value' => basename($spriteSheet)];
            }

            return IconPickerHelper::withMissingOption($options, $this->spriteFile, IconFilesystem::fileExists((string)$this->spriteFile));
        }

        $settings = IconPicker::$plugin->getSettings();
        $iconSetsPath = $settings->getIconSetsPath();

        // Unlike `findFiles()`, this returns no files rather than throwing when the folder is missing
        $spriteSheets = IconPickerHelper::getFiles($iconSetsPath, [
            'only' => ['*-sprites.svg'],
            'recursive' => false,
        ]);

        foreach ($spriteSheets as $spriteSheet) {
            $path = str_replace($iconSetsPath, '', $spriteSheet);
            $filename = basename($spriteSheet);

            $options[] = ['label' => $path, 'value' => $filename];
        }

        return IconPickerHelper::withMissingOption($options, $this->spriteFile, is_file($iconSetsPath . DIRECTORY_SEPARATOR . $this->spriteFile));
    }

    public function fetchIcons(): void
    {
        if (IconFilesystem::isEnabled()) {
            $this->_fetchFilesystemIcons();

            return;
        }

        $settings = IconPicker::$plugin->getSettings();
        $iconSetsPath = $settings->getIconSetsPath();

        $spriteFilename = pathinfo($this->spriteFile, PATHINFO_FILENAME);
        $iconSetName = str_replace('-sprites', '', $spriteFilename);

        $spriteSheets = array_filter([IconPickerHelper::findFile($iconSetsPath, (string)$this->spriteFile)]);

        $fullPath = $iconSetsPath . DIRECTORY_SEPARATOR . $this->spriteFile;
        $metadataPath = str_replace('.svg', '-metadata.json', $fullPath);

        foreach ($spriteSheets as $spriteSheet) {
            $files = $this->_fetchSvgsFromSprites($spriteSheet);

            foreach ($files as $i => $file) {
                // Find any metadata alongside the icons
                $keywords = $this->getMetadata($metadataPath, $file['@id']);

                $this->icons[] = new Icon([
                    'type' => Icon::TYPE_SPRITE,
                    'iconSet' => $iconSetName,
                    'iconSetHandle' => $this->handle,
                    'value' => $file['@id'],
                    'keywords' => $keywords,
                ]);
            }

            $this->spriteSheets[$spriteSheet] = $files;
        }
    }

    public function getDiagnosticsSummary(): array
    {
        if (IconFilesystem::isEnabled()) {
            $path = (string)IconFilesystem::normalizePath((string)$this->spriteFile);

            return [
                'Spritesheet Filesystem Path: ' . IconFilesystem::getFsPath($path),
                'Spritesheet URL: ' . IconPickerHelper::getUrlForPath($path),
            ];
        }

        $settings = IconPicker::$plugin->getSettings();
        $iconSetsPath = $settings->getIconSetsPath();

        $fullPath = $iconSetsPath . DIRECTORY_SEPARATOR . $this->spriteFile;

        return [
            'Spritesheet Path: ' . $fullPath,
            'Spritesheet URL: ' . IconPickerHelper::getUrlForPath($fullPath),
        ];
    }

    public function getSpriteNamespace(): string
    {
        return 'icon-picker-sprite-' . hash('sha256', IconPickerHelper::getIconUrl((string)$this->spriteFile));
    }

    public function getSpriteSheets(bool $includeSprites = false): array
    {
        $sheets = parent::getSpriteSheets($includeSprites);

        foreach ($sheets as &$sheet) {
            $sheet['namespace'] = $this->getSpriteNamespace();
        }

        return $sheets;
    }


    // Protected Methods
    // =========================================================================

    protected function defineRules(): array
    {
        $rules = parent::defineRules();

        $rules[] = [['spriteFile'], 'required'];

        return $rules;
    }


    // Private Methods
    // =========================================================================

    private function _fetchFilesystemIcons(): void
    {
        $spriteFile = IconFilesystem::normalizePath((string)$this->spriteFile);

        if (!$spriteFile) {
            return;
        }

        $data = IconFilesystem::read($spriteFile);

        if ($data === null) {
            return;
        }

        $iconSetName = str_replace('-sprites', '', pathinfo($spriteFile, PATHINFO_FILENAME));
        $metadataPath = str_replace('.svg', '-metadata.json', $spriteFile);
        $files = $this->_parseSprites($data, IconFilesystem::getFsPath($spriteFile));

        foreach ($files as $file) {
            // Find any metadata alongside the icons
            $keywords = $this->getMetadata($metadataPath, $file['@id']);

            $this->icons[] = new Icon([
                'type' => Icon::TYPE_SPRITE,
                'iconSet' => $iconSetName,
                'iconSetHandle' => $this->handle,
                'value' => $file['@id'],
                'keywords' => $keywords,
            ]);
        }

        // Keyed by the path relative to the icon root, which `getSpriteSheets()` turns into a URL
        $this->spriteSheets[$spriteFile] = $files;
    }

    private function _fetchSvgsFromSprites(string $file): array
    {
        return $this->_parseSprites((string)@file_get_contents($file), $file);
    }

    private function _parseSprites(string $data, string $file): array
    {
        $items = [];
        $previousLibxmlErrors = libxml_use_internal_errors(true);

        try {
            $xml = XmlParser::toArray(XmlParser::build($data));

            $items = Hash::get($xml, 'svg.defs.symbol');

            if (!$items) {
                $items = Hash::get($xml, 'svg.symbol');
            }

            if (!$items) {
                $items = Hash::get($xml, 'svg.defs');
            }
        } catch (Throwable $e) {
            // Get a more useful error from parsing - if available
            $parseErrors = libxml_get_errors();
            IconPicker::error('Error processing SVG spritesheet ' . $file . ': ' . Json::encode($parseErrors) . ': ' . $e->getMessage());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousLibxmlErrors);
        }

        if (!is_array($items)) {
            return [];
        }

        // A single symbol is associative regardless of how deeply its paths nest.
        if (isset($items['@id'])) {
            $items = [$items];
        }

        return array_values(array_filter($items, fn($item) => is_array($item) && isset($item['@id'])));
    }
}
