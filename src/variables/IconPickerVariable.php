<?php
namespace verbb\iconpicker\variables;

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\helpers\IconPickerHelper;
use verbb\iconpicker\models\Icon;

use craft\helpers\Template;

use Twig\Markup;

class IconPickerVariable
{
    // Public Methods
    // =========================================================================

    public function spritesheet($path): Markup
    {
        // Read the sheet from disk, rather than over HTTP from a URL that can be derived from the request host
        $sheet = IconPickerHelper::getLocalSvgContents((string)$path);

        return Template::raw($sheet);
    }

    public function fontUrl($path): string
    {
        return IconPickerHelper::getIconUrl($path);
    }
}
