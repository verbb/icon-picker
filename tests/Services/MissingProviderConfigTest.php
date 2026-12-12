<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\iconsets\SvgFolder;
use verbb\iconpicker\models\MissingIconSet;

it('keeps the original type and settings in project config while an icon set’s class is missing', function() {
    $sets = IconPicker::$plugin->getIconSets();
    $settings = ['folder' => '/brand', 'recursive' => false];

    $missing = $sets->createIconSet([
        'name' => 'Custom provider',
        'handle' => 'customProvider',
        'type' => 'modules\\icons\\UnavailableIconSet',
        'settings' => $settings,
    ]);

    expect($missing)->toBeInstanceOf(MissingIconSet::class);

    $config = $sets->createIconSetConfig($missing);

    expect($config['type'])->toBe('modules\\icons\\UnavailableIconSet')
        ->and($config['settings'])->toBe($settings);

    // Available providers are still exported as their own class
    $available = new SvgFolder(['name' => 'Folder', 'handle' => 'folder', 'folder' => '/brand']);

    expect($sets->createIconSetConfig($available)['type'])->toBe(SvgFolder::class)
        ->and($sets->createIconSetConfig($available)['settings']['folder'])->toBe('/brand');
});
