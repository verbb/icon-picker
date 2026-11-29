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
        // Read the sheet from disk, rather than over HTTP from a URL that can be derived from the request host
        $sheet = IconPickerHelper::getLocalSvgContents($path);

        return Template::raw($sheet);
    }

    public function fontUrl($path)
    {
        return IconPickerHelper::getIconUrl($path);
    }
}
