<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\helpers\IconPickerHelper;
use verbb\iconpicker\models\Icon;

it('encodes file names that contain URL delimiters in SVG icon URLs', function(string $value, string $expected) {
    $settings = IconPicker::$plugin->getSettings();
    $previous = $settings->iconSetsUrl;
    $settings->iconSetsUrl = 'https://example.test/icons/';

    try {
        $icon = new Icon(['type' => Icon::TYPE_SVG, 'value' => $value]);

        expect($icon->getUrl())->toBe($expected);
    } finally {
        $settings->iconSetsUrl = $previous;
    }
})->with([
    ['/c#.svg', 'https://example.test/icons/c%23.svg'],
    ['/help?.svg', 'https://example.test/icons/help%3F.svg'],
    ['/lang/f#/x.svg', 'https://example.test/icons/lang/f%23/x.svg'],
    ['/brand/a.svg', 'https://example.test/icons/brand/a.svg'],
    ['/sp ace.svg', 'https://example.test/icons/sp%20ace.svg'],
    ['/100%.svg', 'https://example.test/icons/100%25.svg'],
]);

it('encodes file names that contain URL delimiters in file URLs', function() {
    $root = sys_get_temp_dir() . '/icon-file-url-' . bin2hex(random_bytes(4));
    mkdir($root);
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsPath, $settings->iconSetsUrl];
    $settings->iconSetsPath = $root;
    $settings->iconSetsUrl = 'https://example.test/icons';

    try {
        expect(IconPickerHelper::getUrlForPath($root . '/c#-sprites.svg'))->toBe('https://example.test/icons/c%23-sprites.svg');
    } finally {
        [$settings->iconSetsPath, $settings->iconSetsUrl] = $previous;
        rmdir($root);
    }
});

it('keeps query strings in sprite sheet and font URLs built from template paths', function() {
    $settings = IconPicker::$plugin->getSettings();
    $previous = $settings->iconSetsUrl;
    $settings->iconSetsUrl = 'https://example.test/icons/';

    try {
        expect(IconPickerHelper::getIconUrl('fonts/icons.woff?v=2'))->toBe('https://example.test/icons/fonts/icons.woff?v=2');
    } finally {
        $settings->iconSetsUrl = $previous;
    }
});
