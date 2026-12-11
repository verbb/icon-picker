<?php
namespace verbb\iconpicker\variables;

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\helpers\IconFilesystem;
use verbb\iconpicker\helpers\IconPickerHelper;
use verbb\iconpicker\models\Icon;

use Craft;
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
        $localPath = preg_replace('/[?#].*$/s', '', $path);

        // A filesystem's URL serves the same files, so there's nothing else to try when a sheet can't be read from it
        if (IconFilesystem::isEnabled()) {
            return Template::raw(IconFilesystem::readSvg($localPath));
        }

        $sheet = IconPickerHelper::getLocalSvgContents($localPath);

        // Sheets kept elsewhere in the web root, such as a build folder, were previously reachable through `..`
        if ($sheet === '' && ($webroot = Craft::getAlias('@webroot', false))) {
            $sheet = IconPickerHelper::getLocalSvgContents($localPath, $webroot);
        }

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
