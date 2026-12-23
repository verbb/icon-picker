<?php

declare(strict_types=1);

use craft\helpers\FileHelper;
use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\iconsets\SvgFolder;
use verbb\iconpicker\services\IconSets;

it('builds a cached catalog again when its icon set’s settings have changed', function() {
    $root = sys_get_temp_dir() . '/icon-catalog-settings-' . bin2hex(random_bytes(4));
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"></svg>';
    FileHelper::writeToFile($root . '/brands/a.svg', $svg);
    FileHelper::writeToFile($root . '/logos/x.svg', $svg);
    FileHelper::writeToFile($root . '/logos/y.svg', $svg);

    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsPath, $settings->enableCache];
    $settings->iconSetsPath = $root;
    $settings->enableCache = true;
    $handle = 'catalogSettings' . bin2hex(random_bytes(4));
    $values = fn(IconSet $set) => array_map(fn($icon) => $icon->value, $set->icons);

    // Each step stands for a later request, with nothing held in memory
    $populate = function(string $folder) use ($handle) {
        (new ReflectionProperty(IconSets::class, '_preloadedIconSets'))->setValue(IconPicker::$plugin->getIconSets(), null);
        $set = new SvgFolder(['handle' => $handle, 'folder' => $folder]);
        $set->populateIcons();

        return $set;
    };

    try {
        expect($values($populate('/brands')))->toBe(['/brands/a.svg']);

        // The set now uses another folder, while the catalog cached for this location still lists the old one
        expect($values($populate('/logos')))->toBe(['/logos/x.svg', '/logos/y.svg']);

        // Unchanged settings keep using the cached catalog
        unlink($root . '/logos/y.svg');
        expect($values($populate('/logos')))->toBe(['/logos/x.svg', '/logos/y.svg']);
    } finally {
        Craft::$app->getCache()->delete(IconSet::getCacheKey($handle));
        [$settings->iconSetsPath, $settings->enableCache] = $previous;
        FileHelper::removeDirectory($root);
    }
});
