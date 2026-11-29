<?php
namespace verbb\iconpicker\variables;

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\helpers\IconPickerHelper;

use Craft;
use craft\helpers\FileHelper;
use craft\helpers\Template;

class IconPickerVariable
{
    // Public Methods
    // =========================================================================

    public function getIcon($icon)
    {
        return IconPicker::$plugin->getService()->getModel($icon);
    }

    public function getDimensions($icon, $height = null)
    {
        return $this->getIcon($icon)->getDimensions($height);
    }

    public function inline($icon)
    {
        return $this->getIcon($icon)->getInline();
    }

    public function spritesheet($path)
    {
        // Read the sheet from disk where we can, ignoring any cache-busting query string. Template paths have always been able to reach any public file through `..`, so allow anything in the web root as well.
        $diskPath = preg_replace('/[?#].*$/', '', (string)$path);
        $sheet = IconPickerHelper::getLocalSvgContents($diskPath);

        if ($sheet === '' && ($webroot = Craft::getAlias('@webroot', false))) {
            $sheet = IconPickerHelper::getLocalSvgContents($diskPath, $webroot);
        }

        // Sheets that aren't on disk (a CDN, or a dynamically served file) are still fetched over HTTP, but only when the URL comes from the site's config. Otherwise the visitor's Host header would decide where it goes.
        if ($sheet === '' && IconPickerHelper::isIconSetsUrlFixed()) {
            $sheet = IconPickerHelper::getFileContents(IconPickerHelper::getIconUrl($path));
        }

        return Template::raw($sheet);
    }

    public function fontUrl($path)
    {
        return IconPickerHelper::getIconUrl($path);
    }
}
