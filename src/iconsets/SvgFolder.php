<?php
namespace verbb\iconpicker\iconsets;

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\helpers\IconFilesystem;
use verbb\iconpicker\helpers\IconPickerHelper;
use verbb\iconpicker\models\Icon;

use Craft;
use craft\helpers\FileHelper;

class SvgFolder extends IconSet
{
    // Static Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('icon-picker', 'SVG Folder');
    }


    // Properties
    // =========================================================================

    public ?string $folder = null;
    public bool $recursive = true;
    public bool $groupBySubfolder = false;


    // Public Methods
    // =========================================================================

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('icon-picker/icon-sets/svg-folder', [
            'iconSet' => $this,
        ]);
    }

    public function getFolderOptions(): array
    {
        $options = [
            ['label' => Craft::t('icon-picker', '/'), 'value' => '[root]'],
        ];

        // Values keep the leading slash the local folder produces, so a set keeps its folder if icons move between them
        if (IconFilesystem::isEnabled()) {
            $directories = IconFilesystem::findDirectories();

            foreach ($directories as $directory) {
                $options[] = ['label' => '/' . $directory, 'value' => '/' . $directory];
            }

            return IconPickerHelper::withMissingOption($options, $this->folder, in_array(IconFilesystem::normalizePath((string)$this->folder), $directories, true));
        }

        $settings = IconPicker::$plugin->getSettings();
        $iconSetsPath = $settings->getIconSetsPath();

        if (is_dir($iconSetsPath)) {
            $folders = FileHelper::findDirectories($iconSetsPath, [
                'recursive' => true,
            ]);

            foreach ($folders as $folder) {
                $path = str_replace($iconSetsPath, '', $folder);
                $name = basename($folder);

                $options[] = ['label' => $path, 'value' => $path];
            }
        }

        return IconPickerHelper::withMissingOption($options, $this->folder, is_dir($iconSetsPath . DIRECTORY_SEPARATOR . $this->folder));
    }

    public function fetchIcons(): void
    {
        if (IconFilesystem::isEnabled()) {
            $this->_fetchFilesystemIcons();

            return;
        }

        $settings = IconPicker::$plugin->getSettings();
        $iconSetsPath = $settings->getIconSetsPath();

        $folder = ($this->folder === '[root]') ? '' : $this->folder;

        // We only store a reference to the outer folder name without the path. Add it here
        $folderPath = FileHelper::normalizePath($iconSetsPath . DIRECTORY_SEPARATOR . $folder);

        $files = IconPickerHelper::getFiles($folderPath, [
            'only' => ['*.svg'],
            'except' => ['*-sprites.svg', '_*'],
            'recursive' => $this->recursive,
        ]);

        $files = $this->_withoutInvalidPaths($files);

        foreach ($files as $key => $file) {
            $item = str_replace($iconSetsPath, '', $file);
            $name = pathinfo($item, PATHINFO_FILENAME);

            // Find any metadata alongside the icons
            $keywords = $this->getMetadata($folderPath . DIRECTORY_SEPARATOR . 'metadata.json', $name);

            $this->icons[] = new Icon([
                'type' => Icon::TYPE_SVG,
                'iconSet' => $this->handle,
                'iconSetHandle' => $this->handle,
                'value' => $item,
                'keywords' => $keywords,
            ]);
        }
    }

    /** Return browsing metadata independently of the cached or saved icon value. */
    public function getIconGroupPath(Icon $icon): string
    {
        if (!$this->groupBySubfolder) {
            return '';
        }

        $folder = $this->folder === '[root]' ? '' : trim(str_replace('\\', '/', (string)$this->folder), '/');
        $value = ltrim(str_replace('\\', '/', (string)$icon->value), '/');

        if ($folder !== '') {
            if (!str_starts_with($value, $folder . '/')) {
                return '';
            }

            $value = substr($value, strlen($folder) + 1);
        }

        $directory = dirname($value);

        return $directory === '.' ? '' : $directory;
    }

    public function getIconDiagnosticsSummary(Icon $icon): array
    {
        $options = parent::getIconDiagnosticsSummary($icon);
        $options['path'] = $icon->getPath();
        $options['url'] = $icon->getUrl();

        return $options;
    }


    // Protected Methods
    // =========================================================================

    protected function defineRules(): array
    {
        $rules = parent::defineRules();

        $rules[] = [['folder'], 'required'];
        $rules[] = [['recursive', 'groupBySubfolder'], 'boolean'];

        return $rules;
    }


    // Private Methods
    // =========================================================================

    private function _fetchFilesystemIcons(): void
    {
        $folder = IconFilesystem::normalizePath($this->folder === '[root]' ? '' : (string)$this->folder);

        if ($folder === null) {
            return;
        }

        $files = IconFilesystem::findFiles($folder, [
            'only' => ['*.svg'],
            'except' => ['*-sprites.svg', '_*'],
            'recursive' => $this->recursive,
        ]);

        $files = $this->_withoutInvalidPaths($files);
        $metadataPath = ($folder !== '' ? $folder . '/' : '') . 'metadata.json';

        foreach ($files as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME);

            // Find any metadata alongside the icons
            $keywords = $this->getMetadata($metadataPath, $name);

            // Values match those from the local folder, so saved selections still resolve if icons move between them
            $this->icons[] = new Icon([
                'type' => Icon::TYPE_SVG,
                'iconSet' => $this->handle,
                'iconSetHandle' => $this->handle,
                'value' => '/' . $file,
                'keywords' => $keywords,
            ]);
        }
    }

    private function _withoutInvalidPaths(array $paths): array
    {
        $invalid = array_filter($paths, fn($path) => !mb_check_encoding($path, 'UTF-8'));

        // A folder copied through an older zip or FTP tool can have a name that isn't UTF-8, which can't be cached or
        // sent to the picker, so leave its icons out rather than fail the whole set
        if ($invalid) {
            IconPicker::error('Skipped ' . count($invalid) . ' icon(s) in the “' . $this->handle . '” icon set, as their paths aren’t valid UTF-8, such as “' . mb_scrub((string)reset($invalid), 'UTF-8') . '”.');
        }

        return array_diff_key($paths, $invalid);
    }
}
