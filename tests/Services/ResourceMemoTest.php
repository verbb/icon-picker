<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\iconsets\SvgSprite;
use verbb\iconpicker\services\IconSets;

it('reads a cached catalog once per request when rendering resources for many elements', function() {
    $root = sys_get_temp_dir() . '/resource-memo-' . bin2hex(random_bytes(4));
    mkdir($root);
    file_put_contents($root . '/memo-sprites.svg', '<svg><symbol id="memo-square" viewBox="0 0 24 24"><path d="M0 0h24v24z"/></symbol></svg>');
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsPath, $settings->iconSetsUrl, $settings->enableCache];
    $settings->iconSetsPath = $root;
    $settings->iconSetsUrl = 'https://example.test/icons';
    $settings->enableCache = true;
    $sets = IconPicker::$plugin->getIconSets();
    $handle = 'memoSprite' . bin2hex(random_bytes(4));
    $set = new SvgSprite(['name' => 'Memo sprite', 'handle' => $handle, 'spriteFile' => 'memo-sprites.svg']);
    $preloaded = new ReflectionProperty(IconSets::class, '_preloadedIconSets');

    try {
        expect($sets->saveIconSet($set))->toBeTrue();
        $set->populateIcons(false);
        $icon = $set->icons[0];
        $key = IconSet::getCacheKey($handle);

        // A later request: the catalog is cached, but nothing is held in memory yet
        $preloaded->setValue($sets, null);

        $first = new SvgSprite(['name' => 'Memo sprite', 'handle' => $handle, 'spriteFile' => 'memo-sprites.svg']);
        expect($first->getResourcesForIcon($icon)['spriteSheets'][0]['name'])->toBe('memo-sprites');

        // Further elements in the same request use the decoded resources. Without them, a missing cache entry would be
        // read, rebuilt from disk and written again for every element.
        Craft::$app->getCache()->delete($key);
        $second = new SvgSprite(['name' => 'Memo sprite', 'handle' => $handle, 'spriteFile' => 'memo-sprites.svg']);
        expect($second->getResourcesForIcon($icon)['spriteSheets'][0]['name'])->toBe('memo-sprites')
            ->and(Craft::$app->getCache()->get($key))->toBeFalse();
    } finally {
        if ($set->id) {
            $sets->deleteIconSet($set);
        }

        [$settings->iconSetsPath, $settings->iconSetsUrl, $settings->enableCache] = $previous;
        unlink($root . '/memo-sprites.svg');
        rmdir($root);
    }
});

it('forgets memoised resources when an icon set changes', function() {
    $root = sys_get_temp_dir() . '/resource-memo-' . bin2hex(random_bytes(4));
    mkdir($root);
    file_put_contents($root . '/one-sprites.svg', '<svg><symbol id="one" viewBox="0 0 24 24"><path d="M0 0h24v24z"/></symbol></svg>');
    file_put_contents($root . '/two-sprites.svg', '<svg><symbol id="two" viewBox="0 0 24 24"><path d="M0 0h24v24z"/></symbol></svg>');
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsPath, $settings->iconSetsUrl, $settings->enableCache];
    $settings->iconSetsPath = $root;
    $settings->iconSetsUrl = 'https://example.test/icons';
    $settings->enableCache = true;
    $sets = IconPicker::$plugin->getIconSets();
    $handle = 'memoChange' . bin2hex(random_bytes(4));
    $set = new SvgSprite(['name' => 'Memo change', 'handle' => $handle, 'spriteFile' => 'one-sprites.svg']);
    $preloaded = new ReflectionProperty(IconSets::class, '_preloadedIconSets');

    try {
        expect($sets->saveIconSet($set))->toBeTrue();
        $set->populateIcons(false);
        $icon = $set->icons[0];
        $preloaded->setValue($sets, null);
        expect((new SvgSprite(['handle' => $handle, 'spriteFile' => 'one-sprites.svg']))->getResourcesForIcon($icon)['spriteSheets'][0]['name'])->toBe('one-sprites');

        $saved = $sets->getIconSetByHandle($handle);
        $saved->spriteFile = 'two-sprites.svg';
        expect($sets->saveIconSet($saved))->toBeTrue();
        Craft::$app->getProjectConfig()->saveModifiedConfigData();

        $preloaded->setValue($sets, null);
        expect((new SvgSprite(['handle' => $handle, 'spriteFile' => 'two-sprites.svg']))->getResourcesForIcon($icon)['spriteSheets'][0]['name'])->toBe('two-sprites');
    } finally {
        if ($saved = $sets->getIconSetByHandle($handle)) {
            $sets->deleteIconSet($saved);
        }

        [$settings->iconSetsPath, $settings->iconSetsUrl, $settings->enableCache] = $previous;
        array_map('unlink', glob($root . '/*'));
        rmdir($root);
    }
});
