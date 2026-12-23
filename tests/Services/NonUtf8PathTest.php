<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\iconsets\SvgFolder;

it('leaves out icons in a folder whose name isn’t UTF-8 and caches the rest of the set', function() {
    // Linux allows any bytes in a name, as when a folder comes from an older zip with Latin-1 names
    $root = sys_get_temp_dir() . '/icon-encoding-' . bin2hex(random_bytes(4));
    $latin = $root . '/l' . "\xE8" . 'tin';
    mkdir($latin, 0775, true);
    file_put_contents($root . '/a.svg', '<svg/>');
    file_put_contents($latin . '/arrow.svg', '<svg/>');
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsPath, $settings->enableCache];
    $settings->iconSetsPath = $root;
    $settings->enableCache = true;
    $set = new SvgFolder(['handle' => basename($root), 'folder' => '[root]', 'recursive' => true]);

    try {
        $set->populateIcons(false);

        expect(array_column($set->icons, 'value'))->toBe(['/a.svg'])
            ->and(Craft::$app->getCache()->get(SvgFolder::getCacheKey($set->handle)))->not->toBeFalse();
    } finally {
        // The cache key includes the icons path, so clear it before restoring the setting
        Craft::$app->getCache()->delete(SvgFolder::getCacheKey($set->handle));
        [$settings->iconSetsPath, $settings->enableCache] = $previous;
        unlink($latin . '/arrow.svg');
        rmdir($latin);
        unlink($root . '/a.svg');
        rmdir($root);
    }
})->skip(PHP_OS_FAMILY !== 'Linux', 'Only Linux allows a folder name that isn’t UTF-8');
