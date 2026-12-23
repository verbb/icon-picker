<?php

declare(strict_types=1);

use GraphQL\GraphQL;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Schema;
use craft\errors\FsException;
use craft\fs\Local;
use craft\helpers\FileHelper;
use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\helpers\IconFilesystem;
use verbb\iconpicker\helpers\IconPickerHelper;
use verbb\iconpicker\iconsets\SvgFolder;
use verbb\iconpicker\iconsets\SvgSprite;
use verbb\iconpicker\iconsets\WebFont;
use verbb\iconpicker\models\Icon;
use verbb\iconpicker\variables\IconPickerVariable;
use yii\caching\ArrayCache;

/**
 * A Local filesystem stands in for remote storage such as S3. It goes through the same Craft filesystem API, and
 * icons sit outside the local `iconSetsPath`, so any fallback to the local folder would fail these tests.
 */
function iconFilesystemFixture(array $files, bool $hasUrls = true, string $type = Local::class): array
{
    // Local filesystems list real paths, so the root can't sit behind a symlinked temp folder
    $root = realpath(sys_get_temp_dir()) . '/icon-fs-' . bin2hex(random_bytes(4));

    foreach ($files as $path => $contents) {
        FileHelper::writeToFile($root . '/' . $path, $contents);
    }

    $fs = Craft::$app->getFs()->createFilesystem([
        'type' => $type,
        'name' => 'Icon storage',
        'handle' => 'iconStorage' . bin2hex(random_bytes(4)),
        'hasUrls' => $hasUrls,
        'url' => 'https://cdn.example.test/storage',
        'path' => $root,
    ]);

    expect(Craft::$app->getFs()->saveFilesystem($fs))->toBeTrue();

    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsFs, $settings->iconSetsSubpath, $settings->iconSetsPath];
    $settings->iconSetsFs = $fs->handle;
    $settings->iconSetsSubpath = 'icons';
    // An empty local folder proves nothing is read from it
    $settings->iconSetsPath = sys_get_temp_dir() . '/icon-fs-local-' . bin2hex(random_bytes(4));

    $restore = function() use ($fs, $root, $settings, $previous) {
        [$settings->iconSetsFs, $settings->iconSetsSubpath, $localPath] = $previous;
        FileHelper::removeDirectory($settings->iconSetsPath);
        $settings->iconSetsPath = $localPath;
        Craft::$app->getFs()->removeFilesystem($fs);
        FileHelper::removeDirectory($root);
        IconFilesystem::invalidateCaches();
    };

    return [$fs, $root, $restore];
}

it('builds SVG folder catalogs from a filesystem subpath', function() {
    [$fs, $root, $restore] = iconFilesystemFixture([
        'icons/brand/arrow.svg' => '<svg id="arrow"/>',
        'icons/brand/social/x.svg' => '<svg id="x"/>',
        'icons/brand/_drafts/draft.svg' => '<svg/>',
        'icons/brand/_skip.svg' => '<svg/>',
        'icons/brand/notes.txt' => 'not an icon',
        'icons/brand/metadata.json' => '{"arrow": ["direction", "next"]}',
        'icons/root.svg' => '<svg/>',
        'outside.svg' => '<svg/>',
    ]);

    try {
        $set = new SvgFolder(['handle' => 'fsFolder', 'folder' => '/brand']);
        $set->fetchIcons();

        expect(array_column($set->icons, 'value'))->toBe(['/brand/arrow.svg', '/brand/social/x.svg'])
            ->and($set->icons[0]->keywords)->toBe('direction next')
            ->and($set->icons[0]->getUrl())->toBe('https://cdn.example.test/storage/icons/brand/arrow.svg')
            ->and(array_column($set->getFolderOptions(), 'value'))->toBe(['[root]', '/brand', '/brand/_drafts', '/brand/social']);

        $flat = new SvgFolder(['handle' => 'fsFlat', 'folder' => '/brand', 'recursive' => false]);
        $flat->fetchIcons();
        expect(array_column($flat->icons, 'value'))->toBe(['/brand/arrow.svg']);

        $rootSet = new SvgFolder(['handle' => 'fsRoot', 'folder' => '[root]']);
        $rootSet->fetchIcons();
        expect(array_column($rootSet->icons, 'value'))->toBe(['/brand/arrow.svg', '/root.svg', '/brand/social/x.svg']);
    } finally {
        $restore();
    }
});

it('renders inline SVGs from the filesystem without leaving the icon root', function() {
    [$fs, $root, $restore] = iconFilesystemFixture([
        'icons/arrow.svg' => '<svg id="arrow"/>',
        'icons/readme.txt' => 'text',
        'secret.svg' => '<svg id="secret"/>',
    ]);

    try {
        $icon = new Icon(['type' => Icon::TYPE_SVG, 'value' => '/arrow.svg']);

        expect($icon->getPath())->toBe('')
            ->and((string)$icon->getInline())->toBe('<svg id="arrow"/>')
            ->and((string)(new Icon(['type' => Icon::TYPE_SVG, 'value' => '../secret.svg']))->getInline())->toBe('')
            ->and((string)(new Icon(['type' => Icon::TYPE_SVG, 'value' => '/readme.txt']))->getInline())->toBe('')
            ->and(IconFilesystem::readSvg('https://cdn.example.test/storage/icons/arrow.svg'))->toBe('');

        // Inline contents are cached until icon caches are cleared
        file_put_contents($root . '/icons/arrow.svg', '<svg id="changed"/>');
        expect((string)$icon->getInline())->toBe('<svg id="arrow"/>');

        IconPicker::$plugin->getService()->clearAndRegenerateCache([]);
        expect((string)$icon->getInline())->toBe('<svg id="changed"/>');

        $field = new IconPickerField(['name' => 'Filesystem', 'handle' => 'fsGraphql']);
        $schema = new Schema(['query' => new ObjectType([
            'name' => 'Query',
            'fields' => ['icon' => ['type' => $field->getContentGqlType(), 'resolve' => fn() => $icon]],
        ])]);
        $result = GraphQL::executeQuery($schema, '{ icon { inline url } }')->toArray();

        expect($result)->not->toHaveKey('errors')
            ->and($result['data']['icon'])->toBe(['inline' => '<svg id="changed"/>', 'url' => 'https://cdn.example.test/storage/icons/arrow.svg']);
    } finally {
        $restore();
    }
});

it('loads sprite sheets from the filesystem', function() {
    [$fs, $root, $restore] = iconFilesystemFixture([
        'icons/ui-sprites.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><symbol id="one"/><symbol id="two"/></svg>',
        'icons/ui-sprites-metadata.json' => '{"two": "second"}',
    ]);

    try {
        $set = new SvgSprite(['handle' => 'fsSprite', 'spriteFile' => 'ui-sprites.svg']);
        $set->fetchIcons();
        $sheets = $set->getSpriteSheets();

        expect(array_column($set->icons, 'value'))->toBe(['one', 'two'])
            ->and($set->icons[1]->keywords)->toBe('second')
            ->and($set->getFolderOptions())->toBe([['label' => '/ui-sprites.svg', 'value' => 'ui-sprites.svg']])
            ->and($sheets[0]['url'])->toBe('https://cdn.example.test/storage/icons/ui-sprites.svg')
            ->and($sheets[0]['path'])->toBe('ui-sprites.svg')
            ->and(IconPickerHelper::getSvgContents($sheets[0]['path']))->toContain('<symbol id="one"/>')
            ->and((string)(new IconPickerVariable())->spritesheet('ui-sprites.svg?v=2'))->toContain('<symbol id="two"/>');
    } finally {
        $restore();
    }
});

it('keeps a saved folder or file that isn’t on the filesystem selectable', function() {
    [$fs, $root, $restore] = iconFilesystemFixture(['icons/other/a.svg' => '<svg/>', 'icons/other-sprites.svg' => '<svg/>']);

    try {
        expect((new SvgFolder(['folder' => '/brands']))->getFolderOptions())->toContain(['label' => '/brands (Missing)', 'value' => '/brands'])
            ->and((new SvgSprite(['spriteFile' => 'brands-sprites.svg']))->getFolderOptions())->toContain(['label' => 'brands-sprites.svg (Missing)', 'value' => 'brands-sprites.svg'])
            ->and((new WebFont(['fontFile' => 'brands.ttf']))->getFolderOptions())->toBe([['label' => 'brands.ttf (Missing)', 'value' => 'brands.ttf']])
            ->and(array_column((new SvgFolder(['folder' => '/other']))->getFolderOptions(), 'value'))->toBe(['[root]', '/other']);
    } finally {
        $restore();
    }
});

it('encodes filesystem file names that contain URL delimiters', function() {
    [$fs, $root, $restore] = iconFilesystemFixture(['icons/lang/c#.svg' => '<svg id="c-sharp"/>']);

    try {
        $icon = new Icon(['type' => Icon::TYPE_SVG, 'value' => '/lang/c#.svg']);

        expect($icon->getUrl())->toBe('https://cdn.example.test/storage/icons/lang/c%23.svg')
            ->and(IconPickerHelper::getUrlForPath('c#-sprites.svg'))->toBe('https://cdn.example.test/storage/icons/c%23-sprites.svg')
            ->and((string)$icon->getInline())->toBe('<svg id="c-sharp"/>');
    } finally {
        $restore();
    }
});

it('indexes web fonts stored on the filesystem', function() {
    [$fs, $root, $restore] = iconFilesystemFixture([
        'icons/glyphs.ttf' => file_get_contents(Craft::getAlias('@app/web/assets/cp/dist/fonts/Craft.ttf')),
    ]);

    try {
        $set = new WebFont(['handle' => 'fsFont', 'fontFile' => 'glyphs.ttf']);
        $set->fetchIcons();

        expect($set->icons)->not->toBeEmpty()
            ->and($set->icons[0]->type)->toBe(Icon::TYPE_GLYPH)
            ->and($set->getFonts()[0]['url'])->toBe('https://cdn.example.test/storage/icons/glyphs.ttf')
            ->and($set->getFolderOptions())->toBe([['label' => '/glyphs.ttf', 'value' => 'glyphs.ttf']])
            ->and(glob(Craft::$app->getPath()->getTempPath() . '/icon-picker-*.ttf'))->toBe([]);
    } finally {
        $restore();
    }
});

it('indexes filesystem web fonts without using the local folder', function() {
    [$fs, $root, $restore] = iconFilesystemFixture([
        'icons/glyphs.ttf' => file_get_contents(Craft::getAlias('@app/web/assets/cp/dist/fonts/Craft.ttf')),
    ]);

    $settings = IconPicker::$plugin->getSettings();
    $localPath = $settings->iconSetsPath;

    try {
        $set = new WebFont(['handle' => 'fsFont', 'fontFile' => 'glyphs.ttf']);
        $set->fetchIcons();

        expect($set->icons)->not->toBeEmpty()
            ->and(is_dir($localPath))->toBeFalse();

        // Icons Path is optional with a filesystem, so a blank one must not stop the font being indexed
        $settings->iconSetsPath = '';
        $set = new WebFont(['handle' => 'fsFont', 'fontFile' => 'glyphs.ttf']);
        $set->fetchIcons();

        expect($set->icons)->not->toBeEmpty();
    } finally {
        $settings->iconSetsPath = $localPath;
        $restore();
    }
});

it('uses a root-relative filesystem URL as is on subfolder installs', function() {
    [$fs, $root, $restore] = iconFilesystemFixture([
        'icons/brands/arrow.svg' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
    ]);

    // Change the instance the plugin uses, which is the filesystem service's own copy
    $fs = IconPicker::$plugin->getSettings()->getIconSetsFs();
    $site = Craft::$app->getSites()->getCurrentSite();
    $previous = [$site->getBaseUrl(false), Craft::getAlias('@web', false), $fs->url];

    try {
        Craft::setAlias('@web', 'https://example.test/sub');
        $site->setBaseUrl('https://example.test/sub/');

        // Craft serves this filesystem's files from `/sub/storage/...`, so icons must use the same URL
        $fs->url = '/sub/storage';
        expect(IconPickerHelper::getUrlForPath('brands/arrow.svg'))->toBe('https://example.test/sub/storage/icons/brands/arrow.svg')
            ->and((new Icon(['type' => Icon::TYPE_SVG, 'value' => '/brands/arrow.svg']))->getUrl())->toBe('https://example.test/sub/storage/icons/brands/arrow.svg');

        $fs->url = '@web/storage';
        expect(IconPickerHelper::getUrlForPath('brands/arrow.svg'))->toBe('https://example.test/sub/storage/icons/brands/arrow.svg');
    } finally {
        $site->setBaseUrl($previous[0]);
        Craft::setAlias('@web', $previous[1] === false ? null : $previous[1]);
        $fs->url = $previous[2];
        $restore();
    }
});

it('only keeps a catalog briefly when the filesystem fails while building it', function() {
    [$fs, $root, $restore] = iconFilesystemFixture([
        'icons/brands/a.svg' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
        'icons/brands/b.svg' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
    ], true, FailingListingFs::class);

    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->enableCache, Craft::$app->get('cache')];
    $cache = new DurationRecordingCache(['defaultDuration' => 86400]);
    $settings->enableCache = true;
    Craft::$app->set('cache', $cache);
    $cacheKey = $cache->buildKey(IconSet::getCacheKey('flakyBrands'));

    try {
        FailingListingFs::$fail = true;
        $set = new SvgFolder(['handle' => 'flakyBrands', 'folder' => '/brands']);
        $set->populateIcons(false);

        expect($set->icons)->toBe([])
            ->and($cache->durations[$cacheKey])->toBe(300);

        FailingListingFs::$fail = false;
        $set = new SvgFolder(['handle' => 'flakyBrands', 'folder' => '/brands']);
        $set->populateIcons(false);

        expect($set->icons)->toHaveCount(2)
            ->and($cache->durations[$cacheKey])->toBe(86400);
    } finally {
        FailingListingFs::$fail = false;
        $settings->enableCache = $previous[0];
        Craft::$app->set('cache', $previous[1]);
        $restore();
    }
});

it('only keeps an empty filesystem catalog briefly, as Craft hides a folder it can’t list', function() {
    [$fs, $root, $restore] = iconFilesystemFixture([
        'icons/brands/a.svg' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
        'icons/brands/b.svg' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
    ], true, FailingListingFs::class);

    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->enableCache, Craft::$app->get('cache')];
    $cache = new DurationRecordingCache(['defaultDuration' => 86400]);
    $settings->enableCache = true;
    Craft::$app->set('cache', $cache);
    $cacheKey = $cache->buildKey(IconSet::getCacheKey('hiddenBrands'));

    try {
        FailingListingFs::$hide = true;
        $set = new SvgFolder(['handle' => 'hiddenBrands', 'folder' => '/brands']);
        $set->populateIcons(false);

        expect($set->icons)->toBe([])
            ->and($cache->durations[$cacheKey])->toBe(300);

        // A failure outside the build, such as an inline read of a missing file, doesn't shorten a healthy catalog
        FailingListingFs::$hide = false;
        IconFilesystem::read('icons/missing.svg');
        $set = new SvgFolder(['handle' => 'hiddenBrands', 'folder' => '/brands']);
        $set->populateIcons(false);

        expect($set->icons)->toHaveCount(2)
            ->and($cache->durations[$cacheKey])->toBe(86400);
    } finally {
        FailingListingFs::$hide = false;
        $settings->enableCache = $previous[0];
        Craft::$app->set('cache', $previous[1]);
        $restore();
    }
});

it('validates the filesystem setting and only requires the local folder without one', function() {
    [$fs, $root, $restore] = iconFilesystemFixture([], false);
    $settings = IconPicker::$plugin->getSettings();
    [$previousUrl, $previousPath] = [$settings->iconSetsUrl, $settings->iconSetsPath];

    try {
        $settings->iconSetsUrl = '';
        $settings->iconSetsPath = '';

        expect($settings->validate())->toBeFalse()
            ->and($settings->getErrors())->toHaveKeys(['iconSetsFs'])
            ->and($settings->getErrors())->not->toHaveKeys(['iconSetsUrl', 'iconSetsPath']);

        $settings->iconSetsFs = 'missingFilesystem';
        expect($settings->validate(['iconSetsFs']))->toBeFalse()
            ->and($settings->getFirstError('iconSetsFs'))->toContain('missingFilesystem');

        $fs->hasUrls = true;
        expect(Craft::$app->getFs()->saveFilesystem($fs))->toBeTrue();
        $settings->iconSetsFs = $fs->handle;
        expect($settings->validate())->toBeTrue();

        $settings->iconSetsFs = '';
        expect($settings->validate())->toBeFalse()
            ->and($settings->getErrors())->toHaveKeys(['iconSetsUrl', 'iconSetsPath']);
    } finally {
        [$settings->iconSetsUrl, $settings->iconSetsPath] = [$previousUrl, $previousPath];
        $restore();
    }
});

it('never falls back to the local folder when the filesystem is missing', function() {
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsFs, $settings->iconSetsPath];
    $local = sys_get_temp_dir() . '/icon-fs-fallback-' . bin2hex(random_bytes(4));
    FileHelper::writeToFile($local . '/local.svg', '<svg id="local"/>');
    $settings->iconSetsPath = $local;
    $settings->iconSetsFs = null;

    try {
        // Local folders keep their existing cache keys and inline reads
        $localKey = IconSet::getCacheKey('fallback');
        $source = [FileHelper::normalizePath($local)];

        expect($localKey)->toBe('icon-picker:v7:fallback:' . hash('sha256', craft\helpers\Json::encode($source)))
            ->and((string)(new Icon(['type' => Icon::TYPE_SVG, 'value' => '/local.svg']))->getInline())->toBe('<svg id="local"/>');

        $settings->iconSetsFs = 'deletedFilesystem';
        $set = new SvgFolder(['handle' => 'fsMissing', 'folder' => '[root]']);
        $set->fetchIcons();

        expect($set->icons)->toBe([])
            ->and((string)(new Icon(['type' => Icon::TYPE_SVG, 'value' => '/local.svg']))->getInline())->toBe('')
            ->and(IconSet::getCacheKey('fallback'))->not->toBe($localKey);
    } finally {
        [$settings->iconSetsFs, $settings->iconSetsPath] = $previous;
        FileHelper::removeDirectory($local);
    }
});

/**
 * A Local filesystem whose listing can be made to fail, standing in for a remote filesystem with a transient error, or
 * to list nothing, as Craft's Local filesystem does for a folder it can't read.
 */
class FailingListingFs extends Local
{
    public static bool $fail = false;
    public static bool $hide = false;

    public function getFileList(string $directory = '', bool $recursive = true): Generator
    {
        if (self::$fail) {
            throw new FsException('Simulated timeout');
        }

        if (self::$hide) {
            return (fn() => yield from [])();
        }

        return parent::getFileList($directory, $recursive);
    }
}

/**
 * Records the duration each cache entry is stored with.
 */
class DurationRecordingCache extends ArrayCache
{
    public array $durations = [];

    protected function setValue($key, $value, $duration)
    {
        $this->durations[$key] = $duration;

        return parent::setValue($key, $value, $duration);
    }
}
