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

    /**
     * Returns the file in a folder (not its subfolders) whose name is exactly `$name`. Unlike an `only` pattern, a name
     * such as `MaterialSymbolsOutlined[FILL,GRAD,opsz,wght].ttf` isn't read as wildcards.
     */
    public static function findFile(string $path, string $name): ?string
    {
        $name = ltrim(str_replace('\\', '/', $name), '/');

        foreach (self::getFiles($path, ['recursive' => false]) as $file) {
            if (basename($file) === $name) {
                return $file;
            }
        }

        return null;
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

        // A filesystem's root-relative URL already includes any subfolder, as Craft's own file URLs for it do
        if (IconFilesystem::isEnabled() && str_starts_with($url, '/')) {
            $webPath = '';
        }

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
     * Loads a sprite sheet that isn't in the icon sets folder from its URL, when the icon sets URL is fixed. A URL on
     * this site's own host serves a file from the web root, so that file is read from disk instead. Fetching it would
     * return the site's 404 page when the file is missing, and that page may load the same sheet again, which ties up
     * every PHP worker.
     */
    public static function getSpriteSheetFromUrl(string $url): string
    {
        if ($url === '' || !self::hasFixedIconSetsUrl()) {
            return '';
        }

        $path = self::getWebrootPathForUrl($url);

        if ($path === null) {
            return self::getFileContents($url);
        }

        $webroot = rtrim(FileHelper::normalizePath((string)Craft::getAlias('@webroot', false)), DIRECTORY_SEPARATOR);

        if ($webroot === '' || str_contains($path, "\0")) {
            return '';
        }

        $resolved = FileHelper::normalizePath($webroot . DIRECTORY_SEPARATOR . $path);

        if (!str_starts_with($resolved, $webroot . DIRECTORY_SEPARATOR) || !is_file($resolved) || !preg_match('/\.svg$/i', $resolved)) {
            return '';
        }

        return (string)@file_get_contents($resolved);
    }

    /**
     * Returns the path relative to `@webroot` that a URL on this site's own host serves, or null for a URL on another
     * host, such as a CDN. The site's own host is the host of `@web`, of any site's base URL, or of the current request.
     */
    public static function getWebrootPathForUrl(string $url): ?string
    {
        $origin = static function(?string $value): ?string {
            $parts = parse_url((string)$value);
            $host = strtolower($parts['host'] ?? '');

            if ($host === '') {
                return null;
            }

            $port = $parts['port'] ?? null;

            return $port && !in_array($port, [80, 443], true) ? "{$host}:{$port}" : $host;
        };

        $target = $origin($url);

        if ($target === null) {
            return null;
        }

        $web = (string)Craft::getAlias('@web', false);
        $own = [$origin($web)];

        foreach (Craft::$app->getSites()->getAllSites(true) as $site) {
            $own[] = $origin($site->getBaseUrl());
        }

        // The request's own host covers alias domains that aren't `@web` or a site's base URL, so a request for a
        // missing sheet on one of them stops after one level. The scheme is ignored, since both serve the same files.
        $request = Craft::$app->getRequest();

        if (!$request->getIsConsoleRequest()) {
            $own[] = $origin($request->getHostInfo());
        }

        if (!in_array($target, $own, true)) {
            return null;
        }

        // Files are served relative to `@web`, which can be a subfolder
        $path = rawurldecode((string)parse_url($url, PHP_URL_PATH));
        $webPath = rtrim((string)parse_url($web, PHP_URL_PATH), '/');

        if ($webPath !== '' && str_starts_with($path, $webPath . '/')) {
            $path = substr($path, strlen($webPath));
        }

        return ltrim($path, '/');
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
