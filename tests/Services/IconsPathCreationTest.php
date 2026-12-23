<?php

declare(strict_types=1);

use craft\helpers\App;
use verbb\iconpicker\IconPicker;
use verbb\iconpicker\iconsets\SvgFolder;
use verbb\iconpicker\iconsets\SvgSprite;
use verbb\iconpicker\iconsets\WebFont;

it('keeps the control panel working when the Icons Path can’t be created', function() {
    // A folder can't be created inside a file, as with a path whose parent isn't writable
    $file = tempnam(sys_get_temp_dir(), 'icon-path-');
    $settings = IconPicker::$plugin->getSettings();
    $previousPath = $settings->iconSetsPath;
    $settings->iconSetsPath = $file . '/icons';

    try {
        // Runs on every control panel request in dev mode
        IconPicker::$plugin->getService()->checkToInvalidateCache();

        expect($settings->getIconSetsPath())->toBe($file . '/icons')
            ->and(is_dir($file . '/icons'))->toBeFalse();

        // The icon set edit pages list the folder's contents, so the path can be fixed after opening one
        expect((new SvgFolder(['folder' => '[root]']))->getFolderOptions())->toBe([['label' => '/', 'value' => '[root]']])
            ->and((new WebFont(['fontFile' => 'brands.ttf']))->getFolderOptions())->toBe([['label' => 'brands.ttf (Missing)', 'value' => 'brands.ttf']])
            ->and((new SvgSprite(['spriteFile' => 'brands-sprites.svg']))->getFolderOptions())->toBe([['label' => 'brands-sprites.svg (Missing)', 'value' => 'brands-sprites.svg']]);
    } finally {
        $settings->iconSetsPath = $previousPath;
        unlink($file);
    }
})->skip(fn() => !App::devMode(), 'Yii only turns the failed mkdir() into an exception in dev mode.');
