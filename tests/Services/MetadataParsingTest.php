<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\iconsets\SvgFolder;

dataset('unreadable metadata', [
    'trailing comma' => ['{"a": ["love", "medical"],}'],
    'not an object' => ['"love"'],
]);

it('still loads the icons when the metadata file can’t be read', function(string $metadata) {
    $root = sys_get_temp_dir() . '/icon-metadata-' . bin2hex(random_bytes(4));
    mkdir($root);
    file_put_contents($root . '/a.svg', '<svg/>');
    file_put_contents($root . '/b.svg', '<svg/>');
    file_put_contents($root . '/metadata.json', $metadata);
    $settings = IconPicker::$plugin->getSettings();
    $previousPath = $settings->iconSetsPath;
    $settings->iconSetsPath = $root;
    $set = new SvgFolder(['handle' => basename($root), 'folder' => '[root]']);

    try {
        $set->populateIcons(false);

        // Without metadata, an icon's keywords fall back to its label
        expect(array_column($set->icons, 'value'))->toBe(['/a.svg', '/b.svg'])
            ->and(array_column($set->icons, 'keywords'))->toBe(array_column($set->icons, 'label'));
    } finally {
        // The cache key includes the icons path, so clear it before restoring the setting
        Craft::$app->getCache()->delete(SvgFolder::getCacheKey($set->handle));
        $settings->iconSetsPath = $previousPath;
        foreach (glob($root . '/*') as $file) {
            unlink($file);
        }
        rmdir($root);
    }
})->with('unreadable metadata');

it('reads a metadata file saved with a byte order mark', function() {
    $root = sys_get_temp_dir() . '/icon-metadata-' . bin2hex(random_bytes(4));
    mkdir($root);
    file_put_contents($root . '/a.svg', '<svg/>');
    file_put_contents($root . '/metadata.json', "\u{FEFF}" . '{"a": ["love", "medical"]}');
    $settings = IconPicker::$plugin->getSettings();
    $previousPath = $settings->iconSetsPath;
    $settings->iconSetsPath = $root;
    $set = new SvgFolder(['handle' => basename($root), 'folder' => '[root]']);

    try {
        $set->populateIcons(false);

        expect(array_column($set->icons, 'keywords'))->toBe(['love medical']);
    } finally {
        // The cache key includes the icons path, so clear it before restoring the setting
        Craft::$app->getCache()->delete(SvgFolder::getCacheKey($set->handle));
        $settings->iconSetsPath = $previousPath;
        foreach (glob($root . '/*') as $file) {
            unlink($file);
        }
        rmdir($root);
    }
});
