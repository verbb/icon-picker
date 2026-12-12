<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\helpers\IconPickerHelper;

it('builds relative Icons URLs from the web root rather than as site routes', function(string $setting) {
    $settings = IconPicker::$plugin->getSettings();
    $general = Craft::$app->getConfig()->getGeneral();
    $site = Craft::$app->getSites()->getCurrentSite();
    $previous = [$settings->iconSetsUrl, $general->omitScriptNameInUrls, $site->getBaseUrl(false), Craft::getAlias('@web', false)];

    try {
        $settings->iconSetsUrl = $setting;
        Craft::setAlias('@web', 'https://example.test');

        // A site with a base path, and script names left in URLs, must not change where the files are
        $general->omitScriptNameInUrls = false;
        $site->setBaseUrl('https://example.test/fr/');

        expect(IconPickerHelper::getIconUrl('/brand/a.svg'))->toBe('https://example.test/icon-picker/brand/a.svg');
    } finally {
        [$settings->iconSetsUrl, $general->omitScriptNameInUrls] = $previous;
        $site->setBaseUrl($previous[2]);
        Craft::setAlias('@web', $previous[3] === false ? null : $previous[3]);
    }
})->with(['/icon-picker/', '/icon-picker', 'icon-picker/']);

it('keeps the web root path for relative Icons URLs on subfolder installs', function(string $setting) {
    $settings = IconPicker::$plugin->getSettings();
    $general = Craft::$app->getConfig()->getGeneral();
    $site = Craft::$app->getSites()->getCurrentSite();
    $previous = [$settings->iconSetsUrl, $site->getBaseUrl(false), Craft::getAlias('@web', false), $general->omitScriptNameInUrls];

    try {
        // Subfolder installs that omit the script name already got working URLs, and must keep them
        $settings->iconSetsUrl = $setting;
        $general->omitScriptNameInUrls = true;
        Craft::setAlias('@web', 'https://example.test/sub');
        $site->setBaseUrl('https://example.test/sub/');

        expect(IconPickerHelper::getIconUrl('/brand/a.svg'))->toBe('https://example.test/sub/icon-picker/brand/a.svg');
    } finally {
        $settings->iconSetsUrl = $previous[0];
        $site->setBaseUrl($previous[1]);
        Craft::setAlias('@web', $previous[2] === false ? null : $previous[2]);
        $general->omitScriptNameInUrls = $previous[3];
    }
})->with(['/icon-picker/', 'icon-picker/']);

it('leaves absolute Icons URLs unchanged', function(string $setting, string $expected) {
    $settings = IconPicker::$plugin->getSettings();
    $site = Craft::$app->getSites()->getCurrentSite();
    $previous = [$settings->iconSetsUrl, $site->getBaseUrl(false)];

    try {
        $settings->iconSetsUrl = $setting;
        $site->setBaseUrl('https://example.test/fr/');

        expect(IconPickerHelper::getIconUrl('/brand/a.svg'))->toBe($expected);
    } finally {
        $settings->iconSetsUrl = $previous[0];
        $site->setBaseUrl($previous[1]);
    }
})->with([
    ['https://cdn.example.test/icons/', 'https://cdn.example.test/icons/brand/a.svg'],
    ['//cdn.example.test/icons/', '//cdn.example.test/icons/brand/a.svg'],
]);
