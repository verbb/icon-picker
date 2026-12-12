<?php

declare(strict_types=1);

use verbb\iconpicker\iconsets\FontAwesome;

it('keeps saved kits selectable when the kit list can’t be loaded', function() {
    // An API key from an environment variable that isn't set here returns no kits, without contacting the API
    $set = new FontAwesome(['type' => 'kit', 'apiKey' => '$BH_ICON_PICKER_UNSET_FA_KEY', 'kits' => ['abc123:6.5.1:pro']]);

    expect($set->getKitOptions())->toBe([
        ['label' => 'abc123:6.5.1:pro (Unavailable)', 'value' => 'abc123:6.5.1:pro'],
    ]);
});

it('lists saved kits once when the API returns them', function() {
    $cache = Craft::$app->getCache();
    $cacheKey = 'icon-picker:fa-kits:v2:fixture-kit-options';
    $cache->set($cacheKey, [['name' => 'Example', 'token' => 'abc123', 'version' => '6.5.1', 'licenseSelected' => 'pro']]);

    try {
        $set = new FontAwesome(['type' => 'kit', 'apiKey' => 'fixture-kit-options', 'kits' => ['abc123:6.5.1:pro', 'old999:5.15.4:free']]);

        expect($set->getKitOptions())->toBe([
            ['label' => 'Example (abc123)', 'value' => 'abc123:6.5.1:pro'],
            ['label' => 'old999:5.15.4:free (Unavailable)', 'value' => 'old999:5.15.4:free'],
        ]);
    } finally {
        $cache->delete($cacheKey);
    }
});

it('keeps a kit selected when its version or licence changed since it was saved', function() {
    $cache = Craft::$app->getCache();
    $cacheKey = 'icon-picker:fa-kits:v2:fixture-kit-version';
    $cache->set($cacheKey, [['name' => 'Example', 'token' => 'abc123', 'version' => '7.0.0', 'licenseSelected' => 'pro']]);

    try {
        $set = new FontAwesome(['type' => 'kit', 'apiKey' => 'fixture-kit-version', 'kits' => ['abc123:6.5.1:pro']]);
        $options = $set->getKitOptions();

        // Listed once, not also as unavailable, and selected so saving keeps the kit with its current version
        expect($options)->toBe([['label' => 'Example (abc123)', 'value' => 'abc123:7.0.0:pro']])
            ->and($set->getSelectedKitValues($options))->toBe(['abc123:7.0.0:pro']);
    } finally {
        $cache->delete($cacheKey);
    }
});

it('selects unavailable saved kits by their saved value', function() {
    $set = new FontAwesome(['type' => 'kit', 'apiKey' => '$BH_ICON_PICKER_UNSET_FA_KEY', 'kits' => ['abc123:6.5.1:pro']]);

    expect($set->getSelectedKitValues($set->getKitOptions()))->toBe(['abc123:6.5.1:pro']);
});
