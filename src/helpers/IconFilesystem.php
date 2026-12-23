<?php
namespace verbb\iconpicker\helpers;

use verbb\iconpicker\IconPicker;

use Craft;
use craft\base\FsInterface;
use craft\helpers\Json;
use craft\helpers\StringHelper;

use yii\caching\TagDependency;

use Throwable;

/**
 * Reads icon files from a Craft filesystem, such as Amazon S3, when the `iconSetsFs` setting is in use.
 *
 * Paths are relative to the icon root (the filesystem plus `iconSetsSubpath`), use forward slashes and have no leading
 * slash. Listing and reading a remote filesystem is slow, so catalogs rely on the icon set cache and inline SVG
 * contents are cached here.
 */
class IconFilesystem
{
    // Static Methods
    // =========================================================================

    public static function isEnabled(): bool
    {
        return IconPicker::$plugin->getSettings()->usesIconSetsFs();
    }

    /**
     * Returns how many listings and reads were requested from the filesystem since this process started. Compare the
     * count before and after building something to tell whether it used the filesystem.
     */
    public static function getRequestCount(): int
    {
        return self::$_requests;
    }

    /**
     * Returns how many listings and reads have failed since this process started. Compare the count before and after
     * building something to tell whether it's complete.
     */
    public static function getFailureCount(): int
    {
        return self::$_failures;
    }

    public static function getFs(): ?FsInterface
    {
        return IconPicker::$plugin->getSettings()->getIconSetsFs();
    }

    /**
     * Normalizes a path relative to the icon root, returning `null` for paths that would leave it.
     */
    public static function normalizePath(string $path): ?string
    {
        if (str_contains($path, "\0")) {
            return null;
        }

        $segments = [];

        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            // Paths can come from saved field values and templates, so they must never climb out of the icon root
            if ($segment === '..') {
                return null;
            }

            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    /**
     * Returns the path on the filesystem for a path relative to the icon root.
     */
    public static function getFsPath(string $path): string
    {
        $subpath = IconPicker::$plugin->getSettings()->getIconSetsSubpath();

        return implode('/', array_filter([$subpath, $path], fn($part) => $part !== ''));
    }

    /**
     * Finds files in a folder of the icon root, matching the `only`, `except` and `recursive` options of
     * `FileHelper::findFiles()` that the local folder uses. `only` patterns match file names, and `except` patterns
     * match the name of each file and subfolder. Returns paths relative to the icon root, sorted by file name.
     */
    public static function findFiles(string $folder, array $options = []): array
    {
        self::_countRequest();

        $fs = self::getFs();
        $folder = self::normalizePath($folder);

        if (!$fs || $folder === null) {
            return [];
        }

        $files = [];

        try {
            foreach ($fs->getFileList(self::getFsPath($folder), $options['recursive'] ?? true) as $listing) {
                if ($listing->getIsDir()) {
                    continue;
                }

                $path = self::_relativeToRoot($listing->getUri());

                if ($path === null || ($folder !== '' && !str_starts_with($path, $folder . '/'))) {
                    continue;
                }

                $pathInFolder = $folder !== '' ? substr($path, strlen($folder) + 1) : $path;

                if (self::_matchesOptions($pathInFolder, $options)) {
                    $files[] = $path;
                }
            }
        } catch (Throwable $e) {
            self::$_failures++;
            IconPicker::error('Unable to list icon files in “' . self::getFsPath($folder) . '” on the icon sets filesystem: ' . $e->getMessage());

            return [];
        }

        usort($files, fn($a, $b) => strcmp(basename($a), basename($b)));

        return $files;
    }

    /**
     * Returns every folder in the icon root, relative to it.
     */
    public static function findDirectories(): array
    {
        self::_countRequest();

        $fs = self::getFs();

        if (!$fs) {
            return [];
        }

        $directories = [];

        try {
            foreach ($fs->getFileList(self::getFsPath(''), true) as $listing) {
                $path = self::_relativeToRoot($listing->getUri());

                if ($path === null || $path === '') {
                    continue;
                }

                // Object storage such as S3 may only list files, so folders are also taken from each file's location
                $directory = $listing->getIsDir() ? $path : dirname($path);

                while ($directory !== '.' && $directory !== '' && !isset($directories[$directory])) {
                    $directories[$directory] = true;
                    $directory = dirname($directory);
                }
            }
        } catch (Throwable $e) {
            self::$_failures++;
            IconPicker::error('Unable to list icon folders on the icon sets filesystem: ' . $e->getMessage());

            return [];
        }

        $directories = array_keys($directories);
        sort($directories);

        return $directories;
    }

    public static function fileExists(string $path): bool
    {
        self::_countRequest();

        $fs = self::getFs();
        $path = self::normalizePath($path);

        if (!$fs || $path === null || $path === '') {
            return false;
        }

        try {
            return $fs->fileExists(self::getFsPath($path));
        } catch (Throwable $e) {
            self::$_failures++;
            IconPicker::error('Unable to check for “' . self::getFsPath($path) . '” on the icon sets filesystem: ' . $e->getMessage());
        }

        return false;
    }

    /**
     * Reads a file from the icon root, returning `null` when it can't be read.
     */
    public static function read(string $path): ?string
    {
        self::_countRequest();

        $fs = self::getFs();
        $path = self::normalizePath($path);

        if (!$fs || $path === null || $path === '') {
            return null;
        }

        try {
            return $fs->read(self::getFsPath($path));
        } catch (Throwable $e) {
            self::$_failures++;
            IconPicker::error('Unable to read “' . self::getFsPath($path) . '” from the icon sets filesystem: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Reads an SVG from the icon root for inline output. Like the local folder, only SVG files inside the icon root
     * can be read, and the contents are cached so rendering an icon doesn't request the filesystem each time.
     */
    public static function readSvg(string $path): string
    {
        if (str_contains($path, '://')) {
            return '';
        }

        $path = self::normalizePath($path);

        if ($path === null || !preg_match('/\.svg$/i', $path) || !self::getFs()) {
            return '';
        }

        $settings = IconPicker::$plugin->getSettings();
        $cache = Craft::$app->getCache();
        $cacheKey = self::getCacheKey('file:' . $path);

        if ($settings->enableCache) {
            $cached = $cache->get($cacheKey);

            if (is_string($cached)) {
                return $cached;
            }
        }

        $contents = self::read($path) ?? '';

        if ($settings->enableCache) {
            // A missing file is only remembered briefly, so a broken selection doesn't request the filesystem on every
            // render, while a file added later still appears without clearing caches.
            $duration = $contents === '' ? self::FAILED_READ_DURATION : null;

            $cache->set($cacheKey, $contents, $duration, new TagDependency(['tags' => [self::_cacheTag()]]));
        }

        return $contents;
    }

    /**
     * Copies a file from the icon root to Craft's temp folder, for libraries that can only read local files. The
     * caller deletes the copy.
     */
    public static function downloadToTemp(string $path): ?string
    {
        $contents = self::read($path);

        if ($contents === null) {
            return null;
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $tempPath = Craft::$app->getPath()->getTempPath() . DIRECTORY_SEPARATOR . 'icon-picker-' . StringHelper::randomString(12) . ($extension !== '' ? '.' . $extension : '');

        if (file_put_contents($tempPath, $contents) === false) {
            IconPicker::error('Unable to write a temporary copy of “' . self::getFsPath((string)self::normalizePath($path)) . '” from the icon sets filesystem.');

            return null;
        }

        return $tempPath;
    }

    /**
     * Returns a cache key scoped to the current filesystem and subpath, so changing either never serves stale files.
     */
    public static function getCacheKey(string $key): string
    {
        $settings = IconPicker::$plugin->getSettings();
        $source = [$settings->getIconSetsFsHandle(), $settings->getIconSetsSubpath(), $key];

        return 'icon-picker:fs:' . hash('sha256', Json::encode($source));
    }

    /**
     * Clears cached file contents, so the next render reads changed files from the filesystem.
     */
    public static function invalidateCaches(): void
    {
        TagDependency::invalidate(Craft::$app->getCache(), self::_cacheTag());
    }


    // Constants
    // =========================================================================

    /**
     * How long, in seconds, a missing file, or a catalog built empty or while the filesystem failed, is kept in the cache.
     */
    public const FAILED_READ_DURATION = 300;


    // Properties
    // =========================================================================

    private static int $_requests = 0;
    private static int $_failures = 0;


    // Private Methods
    // =========================================================================

    private static function _countRequest(): void
    {
        // A filesystem handle that doesn't resolve still counts, so what was built without it isn't kept for long
        if (self::isEnabled()) {
            self::$_requests++;
        }
    }

    private static function _cacheTag(): string
    {
        return 'icon-picker:filesystem';
    }

    private static function _relativeToRoot(string $uri): ?string
    {
        $uri = self::normalizePath($uri);
        $root = self::getFsPath('');

        if ($uri === null || $root === '') {
            return $uri;
        }

        if ($uri === $root) {
            return '';
        }

        return str_starts_with($uri, $root . '/') ? substr($uri, strlen($root) + 1) : null;
    }

    private static function _matchesOptions(string $path, array $options): bool
    {
        $segments = explode('/', $path);
        $basename = array_pop($segments);

        // `FileHelper::findFiles()` skips a subfolder matching an `except` pattern, along with everything inside it
        foreach ($options['except'] ?? [] as $pattern) {
            foreach ([...$segments, $basename] as $segment) {
                if (fnmatch($pattern, $segment)) {
                    return false;
                }
            }
        }

        if (empty($options['only'])) {
            return true;
        }

        foreach ($options['only'] as $pattern) {
            if (fnmatch($pattern, $basename)) {
                return true;
            }
        }

        return false;
    }
}
