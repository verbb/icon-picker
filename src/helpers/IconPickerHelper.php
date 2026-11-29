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
     * Reads an SVG from the icon sets folder on disk. The resolved path must stay inside the configured folder, so stored or template-supplied values can't reach other files.
     */
    public static function getLocalSvgContents($path)
    {
        $resolved = self::getLocalSvgPath($path);

        if (!$resolved) {
            return '';
        }

        return (string)@file_get_contents($resolved);
    }

    /**
     * Resolves a path relative to the icon sets folder, returning an empty string unless it's an SVG file inside that folder.
     */
    public static function getLocalSvgPath($path)
    {
        $settings = IconPicker::$plugin->getSettings();
        $root = realpath((string)$settings->getIconSetsPath());

        if ($root === false || !is_dir($root)) {
            return '';
        }

        $path = ltrim(str_replace('\\', '/', (string)$path), '/');
        $resolved = realpath($root . DIRECTORY_SEPARATOR . $path);

        // Containment check against the resolved root, after symlinks and `..` are resolved
        if ($resolved === false || strpos($resolved, $root . DIRECTORY_SEPARATOR) !== 0) {
            return '';
        }

        if (!is_file($resolved) || !preg_match('/\.svg$/i', $resolved)) {
            return '';
        }

        return $resolved;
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
