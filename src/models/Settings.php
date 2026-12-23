<?php
namespace verbb\iconpicker\models;

use verbb\iconpicker\IconPicker;

use Craft;
use craft\base\FsInterface;
use craft\base\Model;
use craft\helpers\App;
use craft\helpers\FileHelper;

use Throwable;

class Settings extends Model
{
    // Properties
    // =========================================================================

    public bool $enableCache = true;
    public string $iconSetsPath = '@webroot/icon-picker/';
    public string $iconSetsUrl = '@web/icon-picker/';
    public ?string $iconSetsFs = null;
    public ?string $iconSetsSubpath = null;
    public string $redactorFieldHandle = '';
    public array $iconSources = [];
    public int $iconItemWrapperSize = 56;
    public int $iconItemWrapperSizeLarge = 72;
    public int $iconItemSize = 32;
    public int $iconItemSizeLarge = 40;

    private array $_uncreatablePaths = [];


    // Public Methods
    // =========================================================================

    public function __construct(array $config = [])
    {
        // Config normalization
        if (array_key_exists('maxIconsShown', $config)) {
            unset($config['maxIconsShown']);
        }

        if (array_key_exists('iconSources', $config)) {
            unset($config['iconSources']);
        }

        parent::__construct($config);
    }

    public function getIconSetsPath(): string
    {
        $path = $this->iconSetsPath;

        if ($path) {
            $path = FileHelper::normalizePath(App::parseEnv($path));
        }

        // Create the path if not set. In dev mode Yii turns a failed `mkdir()` into an exception, and this runs on every
        // control panel request, so a path that can't be created is logged and treated by callers as a missing folder.
        if (!is_dir($path) && !isset($this->_uncreatablePaths[$path])) {
            try {
                FileHelper::createDirectory($path);
            } catch (Throwable $e) {
                $this->_uncreatablePaths[$path] = true;

                IconPicker::error('Unable to create the Icons Path folder “' . $path . '”: ' . $e->getMessage());
            }
        }

        return $path;
    }

    public function getIconSetsUrl(): bool|string|null
    {
        // Icons on a filesystem are served from its public URL, so `iconSetsUrl` only applies to the local folder
        if ($this->usesIconSetsFs()) {
            $rootUrl = $this->getIconSetsFs()?->getRootUrl();

            if (!$rootUrl) {
                return null;
            }

            $subpath = $this->getIconSetsSubpath();

            return rtrim($rootUrl, '/') . ($subpath !== '' ? '/' . $subpath : '');
        }

        return App::parseEnv($this->iconSetsUrl);
    }

    /**
     * Returns the handle of the filesystem icons are loaded from, or `null` when they're loaded from `iconSetsPath`.
     */
    public function getIconSetsFsHandle(): ?string
    {
        $handle = trim((string)App::parseEnv((string)$this->iconSetsFs));

        return $handle !== '' ? $handle : null;
    }

    /**
     * Whether icons are loaded from a filesystem. A filesystem that has since been deleted still counts, so icons are
     * never silently loaded from the local folder instead.
     */
    public function usesIconSetsFs(): bool
    {
        return $this->getIconSetsFsHandle() !== null;
    }

    public function getIconSetsFs(): ?FsInterface
    {
        $handle = $this->getIconSetsFsHandle();

        return $handle !== null ? Craft::$app->getFs()->getFilesystemByHandle($handle) : null;
    }

    public function getIconSetsSubpath(): string
    {
        return trim(str_replace('\\', '/', (string)App::parseEnv((string)$this->iconSetsSubpath)), '/');
    }


    // Protected Methods
    // =========================================================================

    protected function defineRules(): array
    {
        $rules = parent::defineRules();

        $rules[] = [['iconSetsUrl', 'iconSetsPath'], 'trim'];
        $rules[] = [['iconSetsUrl', 'iconSetsPath'], 'required', 'when' => fn() => !$this->usesIconSetsFs()];
        $rules[] = [['iconSetsFs'], function(string $attribute) {
            $handle = $this->getIconSetsFsHandle();

            if ($handle === null) {
                return;
            }

            $fs = $this->getIconSetsFs();

            if (!$fs) {
                $this->addError($attribute, Craft::t('icon-picker', 'No filesystem exists with the handle “{handle}”.', ['handle' => $handle]));

                return;
            }

            // The field shows icons and loads fonts from their URLs, so the files must be public
            if (!$fs->getRootUrl()) {
                $this->addError($attribute, Craft::t('icon-picker', 'Files in this filesystem must have public URLs.'));
            }
        }];

        return $rules;
    }
}
