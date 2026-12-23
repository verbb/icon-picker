<?php
namespace verbb\iconpicker\web\assets\cp;

use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset;

use verbb\base\web\assets\cp\CpAsset as VerbbCpAsset;

class IconPickerCacheAsset extends AssetBundle
{
    // Public Methods
    // =========================================================================

    public function init(): void
    {
        $this->sourcePath = '@verbb/iconpicker/web/assets/cp/dist';

        $this->depends = [
            VerbbCpAsset::class,
            CpAsset::class,
        ];

        $this->js = [
            'icon-picker-cache.js',
        ];

        // Craft shows Redactor content without the editor in revisions and to users who can't save, so the editor's styles
        // aren't loaded there
        $this->css = [
            'icon-picker-readonly.css',
        ];

        parent::init();
    }
}
