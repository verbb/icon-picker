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
        $path = (string)$path;

        // Read the sheet from disk, rather than over HTTP from a URL that can be derived from the request host. A
        // version query string or fragment isn't part of the file name.
        $sheet = IconPickerHelper::getLocalSvgContents(preg_replace('/[?#].*$/s', '', $path));

        // Sheets that aren't in the icon sets folder, such as ones only on a CDN, are still fetched when the URL is fixed
        if ($sheet === '' && IconPickerHelper::hasFixedIconSetsUrl()) {
            $sheet = IconPickerHelper::getFileContents(IconPickerHelper::getIconUrl($path));
        }

        return Template::raw($sheet);
    }

    public function fontUrl($path): string
    {
        return IconPickerHelper::getIconUrl($path);
    }
}
