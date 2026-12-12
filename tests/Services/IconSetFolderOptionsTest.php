<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\iconsets\SvgFolder;
use verbb\iconpicker\iconsets\SvgSprite;
use verbb\iconpicker\iconsets\WebFont;

it('keeps a saved folder or file that isn’t on disk selectable', function() {
    $root = sys_get_temp_dir() . '/folder-options-' . bin2hex(random_bytes(4));
    mkdir($root . '/other', 0777, true);
    file_put_contents($root . '/other-sprites.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
    $settings = IconPicker::$plugin->getSettings();
    $previous = $settings->iconSetsPath;
    $settings->iconSetsPath = $root;
    Craft::$app->getView()->setTemplateMode(\craft\web\View::TEMPLATE_MODE_CP);

    try {
        $folder = new SvgFolder(['folder' => '/brands']);
        $sprite = new SvgSprite(['spriteFile' => 'brands-sprites.svg']);
        $font = new WebFont(['fontFile' => 'brands.ttf']);

        expect($folder->getFolderOptions())->toContain(['label' => '/brands (Missing)', 'value' => '/brands'])
            ->and($sprite->getFolderOptions())->toContain(['label' => 'brands-sprites.svg (Missing)', 'value' => 'brands-sprites.svg'])
            ->and($font->getFolderOptions())->toContain(['label' => 'brands.ttf (Missing)', 'value' => 'brands.ttf']);

        // The saved value stays selected, so saving the set keeps it
        expect($folder->getSettingsHtml())->toMatch('/<option value="\/brands" selected/');

        // Folders and files that exist aren't listed twice
        expect(array_column((new SvgFolder(['folder' => '/other']))->getFolderOptions(), 'value'))->toBe(['[root]', '/other'])
            ->and(array_column((new SvgSprite(['spriteFile' => 'other-sprites.svg']))->getFolderOptions(), 'value'))->toBe(['other-sprites.svg']);
    } finally {
        $settings->iconSetsPath = $previous;
        \craft\helpers\FileHelper::removeDirectory($root);
    }
});
