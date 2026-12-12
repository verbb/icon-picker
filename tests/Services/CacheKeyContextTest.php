<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\iconsets\WebFont;
use verbb\iconpicker\services\IconSets;

it('uses the same catalog cache key in web and console requests', function() {
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsUrl, Craft::getAlias('@web', false)];

    try {
        $settings->iconSetsUrl = '@web/icon-picker/';

        // Web requests detect `@web` from the request, while console requests set it to `/`
        Craft::setAlias('@web', 'https://example.test');
        $web = IconSet::getCacheKey('contextSet');
        Craft::setAlias('@web', '/');
        $console = IconSet::getCacheKey('contextSet');

        expect($console)->toBe($web);
    } finally {
        $settings->iconSetsUrl = $previous[0];
        Craft::setAlias('@web', $previous[1] === false ? null : $previous[1]);
    }
});

it('resolves cached web font URLs for the current request', function() {
    $root = sys_get_temp_dir() . '/icon-font-context-' . bin2hex(random_bytes(4));
    mkdir($root);
    copy(Craft::getAlias('@app/web/assets/cp/dist/fonts/Craft.ttf'), $root . '/context.ttf');
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsPath, $settings->iconSetsUrl, $settings->enableCache, Craft::getAlias('@web', false)];
    $settings->iconSetsPath = $root;
    $settings->iconSetsUrl = '@web/icon-picker/';
    $settings->enableCache = true;
    $handle = 'fontContext' . bin2hex(random_bytes(4));

    try {
        // A console queue job builds the catalog
        Craft::setAlias('@web', '/');
        (new WebFont(['name' => 'Font context', 'handle' => $handle, 'fontFile' => 'context.ttf']))->populateIcons(false);

        // A control panel request, with nothing held in memory yet, reads it from the cache
        (new ReflectionProperty(IconSets::class, '_preloadedIconSets'))->setValue(IconPicker::$plugin->getIconSets(), null);
        Craft::setAlias('@web', 'https://example.test');
        $set = new WebFont(['name' => 'Font context', 'handle' => $handle, 'fontFile' => 'context.ttf']);
        $set->populateResources();

        expect($set->getFonts()[0]['url'])->toBe('https://example.test/icon-picker/context.ttf');
    } finally {
        Craft::$app->getCache()->delete(IconSet::getCacheKey($handle));
        [$settings->iconSetsPath, $settings->iconSetsUrl, $settings->enableCache] = $previous;
        Craft::setAlias('@web', $previous[3] === false ? null : $previous[3]);
        \craft\helpers\FileHelper::removeDirectory($root);
    }
});

it('uses the same catalog cache key in web and console requests for a filesystem', function() {
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsFs, Craft::getAlias('@web', false)];
    $root = realpath(sys_get_temp_dir()) . '/icon-cache-key-' . bin2hex(random_bytes(4));
    mkdir($root);
    $fs = new craft\fs\Local(['name' => 'Cache key', 'handle' => 'cacheKey' . bin2hex(random_bytes(4)), 'hasUrls' => true, 'url' => '@web/icons', 'path' => $root]);
    expect(Craft::$app->getFs()->saveFilesystem($fs))->toBeTrue();
    $settings->iconSetsFs = $fs->handle;

    try {
        Craft::setAlias('@web', 'https://example.test');
        $web = IconSet::getCacheKey('contextSet');
        Craft::setAlias('@web', '/');

        expect(IconSet::getCacheKey('contextSet'))->toBe($web);
    } finally {
        $settings->iconSetsFs = $previous[0];
        Craft::setAlias('@web', $previous[1] === false ? null : $previous[1]);
        Craft::$app->getFs()->removeFilesystem($fs);
        rmdir($root);
    }
});
