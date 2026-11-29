<?php
namespace verbb\iconpicker\helpers;

use verbb\iconpicker\IconPicker;

use Craft;
use craft\helpers\FileHelper;
use craft\helpers\Json;
use craft\helpers\UrlHelper;

use URL\Normalizer;

class IconPickerHelper
{
    // Public Methods
    // =========================================================================

    public static function getIconUrl($path)
    {
        $settings = IconPicker::$plugin->getSettings();
        $iconSetsUrl = $settings->getIconSetsUrl();

        // Deal with Windows paths
        $path = str_replace('\\', '/', $path);

        // This is for a URL - a string `/` is okay
        $normalizer = new Normalizer($iconSetsUrl . '/' . $path);
        $url = $normalizer->normalize();

        return UrlHelper::siteUrl($url);
    }

    /**
     * Reads an SVG from the icon sets folder on disk. The path must stay inside the configured folder (or `$boundary`, when given), so stored or template-supplied values can't reach other files.
     */
    public static function getLocalSvgContents($path, $boundary = null)
    {
        $resolved = self::getLocalSvgPath($path, $boundary);

        if (!$resolved) {
            return '';
        }

        return (string)@file_get_contents($resolved);
    }

    /**
     * Resolves a path relative to the icon sets folder, returning an empty string unless it's an SVG file inside that folder (or `$boundary`, when given).
     */
    public static function getLocalSvgPath($path, $boundary = null)
    {
        $settings = IconPicker::$plugin->getSettings();
        $root = rtrim(FileHelper::normalizePath((string)$settings->getIconSetsPath()), '/\\');
        $boundary = ($boundary !== null) ? rtrim(FileHelper::normalizePath((string)$boundary), '/\\') : $root;
        $path = str_replace('\\', '/', (string)$path);

        if ($root === '' || $boundary === '' || !is_dir($root) || strpos($path, "\0") !== false) {
            return '';
        }

        $resolved = FileHelper::normalizePath($root . DIRECTORY_SEPARATOR . ltrim($path, '/'));

        // Containment is checked on the normalized path rather than with `realpath()`, so `..` can't leave the folder, but symlinked icon folders the site has set up inside it keep working
        if (strpos($resolved, $boundary . DIRECTORY_SEPARATOR) !== 0) {
            return '';
        }

        if (!is_file($resolved) || !preg_match('/\.svg$/i', $resolved)) {
            return '';
        }

        return $resolved;
    }

    /**
     * Whether the icon sets URL is fixed by the site's config, rather than built from the host the visitor sent. Craft derives `@web` from the request when it isn't set explicitly.
     */
    public static function isIconSetsUrlFixed()
    {
        $request = Craft::$app->getRequest();

        if ($request->getIsConsoleRequest() || !$request->isWebAliasSetDynamically) {
            return true;
        }

        $iconSetsUrl = (string)IconPicker::$plugin->getSettings()->getIconSetsUrl();
        $web = (string)Craft::getAlias('@web');

        // A relative URL is resolved against the site URL, which can also be based on `@web`
        if (!preg_match('#^https?://#i', $iconSetsUrl)) {
            return false;
        }

        return $web === '' || stripos($iconSetsUrl, $web) !== 0;
    }

    public static function getFileContents($url)
    {
        try {
            $options = [];

            // Disable any SSL errors locally (or, when devMode is on)
            if (Craft::$app->getConfig()->getGeneral()->devMode) {
                $options['verify'] = false;
            }

            $client = Craft::createGuzzleClient($options);

            $response = $client->get($url);

            return $response->getBody()->getContents();
        } catch (\Throwable $e) {
            IconPicker::error('Error getting file content for ' . $url . ': ' . $e->getMessage());
        }

        return '';
    }
}
