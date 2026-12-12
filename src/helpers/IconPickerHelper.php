<?php
namespace verbb\iconpicker\helpers;

use verbb\iconpicker\IconPicker;

use Craft;
use craft\helpers\FileHelper;
use craft\helpers\Html;
use craft\helpers\UrlHelper;

use URL\Normalizer;
use Throwable;

class IconPickerHelper
{
    // Static Methods
    // =========================================================================

    public static function getFontClass(string $name): string
    {
        // Filename punctuation and whitespace must not become CSS syntax or class separators.
        return 'font-face-' . bin2hex($name);
    }

    public static function namespaceSpriteSheet(string $svg, string $namespace): string
    {
        // Craft's reference rewriter expects unquoted local url() references.
        $svg = preg_replace('/url\(\s*([\'"])#([^\'"\s)]+)\1\s*\)/', 'url(#$2)', $svg);

        // Include selectors with pseudo-classes, which Craft's HTML rewriter leaves unchanged.
        preg_match_all('/\sid=([\'"])([^\'"\s]+)\1/', $svg, $matches);
        $ids = array_fill_keys($matches[2], true);
        $svg = preg_replace_callback('/(<style\b[^>]*>)(.*?)(<\/style>)/is', function($style) use ($namespace, $ids) {
            $css = preg_replace_callback('/([^{}]+)\{/', function($rule) use ($namespace, $ids) {
                return preg_replace_callback('/#([\w-]+)/', fn($id) => isset($ids[$id[1]]) ? '#' . $namespace . '-' . $id[1] : $id[0], $rule[1]) . '{';
            }, $style[2]);

            return $style[1] . $css . $style[3];
        }, $svg);

        return Html::namespaceAttributes($svg, $namespace);
    }

    public static function getFiles($path, $options): array
    {
        $settings = IconPicker::$plugin->getSettings();
        $iconSetsPath = $settings->getIconSetsPath();

        if (!is_dir($iconSetsPath) || !is_dir($path)) {
            return [];
        }

        $files = FileHelper::findFiles($path, $options);

        // Sort alphabetically
        uasort($files, function($a, $b) {
            return strcmp(basename($a), basename($b));
        });

        return $files;
    }

    public static function getIconUrl($path): string
    {
        $settings = IconPicker::$plugin->getSettings();
        $iconSetsUrl = $settings->getIconSetsUrl();

        // Deal with Windows paths
        $path = str_replace('\\', '/', $path);

        // This is for a URL - a string `/` is okay
        $normalizer = new Normalizer($iconSetsUrl . '/' . $path);
        $url = $normalizer->normalize();

        if (UrlHelper::isAbsoluteUrl($url) || UrlHelper::isProtocolRelativeUrl($url)) {
            return $url;
        }

        // A relative Icons URL points at files in the web root. It isn't a site route, so it mustn't pick up a site's
        // base path or `index.php?p=`, but it keeps the web root's own path when Craft is installed in a subfolder.
        $webPath = rtrim((string)parse_url((string)Craft::getAlias('@web', false), PHP_URL_PATH), '/');

        return UrlHelper::hostInfo(UrlHelper::baseSiteUrl()) . $webPath . '/' . ltrim($url, '/');
    }

    public static function getFileContents($url): string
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
        } catch (Throwable $e) {
            IconPicker::error('Error getting file content for ' . $url . ': ' . $e->getMessage());
        }

        return '';
    }

    /**
     * Returns whether the icon sets URL is a fixed absolute URL, rather than one built from the request's host.
     */
    public static function hasFixedIconSetsUrl(): bool
    {
        $url = (string)IconPicker::$plugin->getSettings()->getIconSetsUrl();

        if (!preg_match('/^https?:\/\//i', $url)) {
            return false;
        }

        if (!Craft::$app->getRequest()->isWebAliasSetDynamically) {
            return true;
        }

        // When `@web` isn't set in config, Craft builds it from the request, so a URL that starts with it isn't fixed
        $web = rtrim((string)Craft::getAlias('@web', false), '/');

        return $web === '' || !str_starts_with($url, $web);
    }

    /**
     * Reads an SVG from the icon sets filesystem when one is set, or from the icon sets folder on disk.
     */
    public static function getSvgContents(string $path): string
    {
        if (IconFilesystem::isEnabled()) {
            return IconFilesystem::readSvg($path);
        }

        return self::getLocalSvgContents($path);
    }

    /**
     * Reads an SVG from the icon sets folder on disk. The resolved path must stay inside the configured folder, or the given boundary folder, so template-supplied values can't reach other files.
     */
    public static function getLocalSvgContents(string $path, ?string $boundary = null): string
    {
        $resolved = self::getLocalSvgPath($path, $boundary);

        if ($resolved === '') {
            return '';
        }

        return (string)@file_get_contents($resolved);
    }

    /**
     * Resolves a path relative to the icon sets folder, returning an empty string unless it's an SVG file inside that folder, or inside the given boundary folder.
     */
    public static function getLocalSvgPath(string $path, ?string $boundary = null): string
    {
        $settings = IconPicker::$plugin->getSettings();
        $root = rtrim(FileHelper::normalizePath($settings->getIconSetsPath()), DIRECTORY_SEPARATOR);
        $limit = $boundary !== null ? rtrim(FileHelper::normalizePath($boundary), DIRECTORY_SEPARATOR) : $root;

        if ($root === '' || $limit === '' || !is_dir($root) || str_contains($path, "\0")) {
            return '';
        }

        $path = ltrim(str_replace('\\', '/', $path), '/');
        $resolved = FileHelper::normalizePath($root . DIRECTORY_SEPARATOR . $path);

        // Containment is checked on the normalized path, so `..` can't leave the folder, but symlinks the site has
        // placed inside it still work
        if (!str_starts_with($resolved, $limit . DIRECTORY_SEPARATOR)) {
            return '';
        }

        if (!is_file($resolved) || !preg_match('/\.svg$/i', $resolved)) {
            return '';
        }

        return $resolved;
    }

    /**
     * Keeps a saved folder or file in a dropdown's options when no option has that exact value, so saving the icon set
     * doesn't silently switch it to the first option. It's only labelled missing when it can't be found.
     */
    public static function withMissingOption(array $options, ?string $value, bool $exists): array
    {
        if ($value === null || $value === '' || in_array($value, array_column($options, 'value'), true)) {
            return $options;
        }

        $label = $exists ? $value : Craft::t('icon-picker', '{name} (Missing)', ['name' => $value]);
        $options[] = ['label' => $label, 'value' => $value];

        return $options;
    }

    public static function getUrlForPath(string $file): string
    {
        // Filesystem paths are already relative to the icon root
        if (IconFilesystem::isEnabled()) {
            return self::getIconUrl(self::encodeFilePath($file));
        }

        $settings = IconPicker::$plugin->getSettings();
        $iconSetsPath = $settings->getIconSetsPath();

        // This is the path, relative to the config variable, including the filename
        $relativeFilePath = str_replace($iconSetsPath, '', $file);

        // Get the resulting URL
        return self::getIconUrl(self::encodeFilePath($relativeFilePath));
    }

    /**
     * Encodes each segment of a file path for use in a URL, so characters such as `#` and `?` in file names aren't read as
     * a fragment or query string.
     */
    public static function encodeFilePath(string $path): string
    {
        $segments = explode('/', str_replace('\\', '/', $path));

        return implode('/', array_map('rawurlencode', $segments));
    }
}
