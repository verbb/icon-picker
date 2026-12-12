<?php

declare(strict_types=1);

use craft\helpers\App;
use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\models\Icon;

class SyncRegenerateFailingIconSet extends IconSet
{
    public function fetchIcons(): void
    {
        throw new RuntimeException('Unable to reach the provider.');
    }
}

class SyncRegenerateWorkingIconSet extends IconSet
{
    public function fetchIcons(): void
    {
        $this->icons[] = new Icon(['type' => Icon::TYPE_CSS, 'value' => 'working-icon']);
    }
}

it('keeps regenerating other icon sets when one fails without the cache', function() {
    $settings = IconPicker::$plugin->getSettings();
    $previous = $settings->enableCache;
    $settings->enableCache = false;
    $failing = new SyncRegenerateFailingIconSet(['handle' => 'syncFailing' . bin2hex(random_bytes(4))]);
    $working = new SyncRegenerateWorkingIconSet(['handle' => 'syncWorking' . bin2hex(random_bytes(4))]);

    try {
        IconPicker::$plugin->getService()->clearAndRegenerateCache([$failing, $working]);

        expect($working->icons)->toHaveCount(1);
    } finally {
        $settings->enableCache = $previous;
    }
});

it('survives a failing icon set when the icons folder changes in dev mode without the cache', function() {
    $root = sys_get_temp_dir() . '/sync-regenerate-' . bin2hex(random_bytes(4));
    mkdir($root);
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsPath, $settings->enableCache];
    $sets = IconPicker::$plugin->getIconSets();
    $failing = new SyncRegenerateFailingIconSet(['name' => 'Failing', 'handle' => 'syncFailingSaved' . bin2hex(random_bytes(4))]);
    $cache = Craft::$app->getCache();

    try {
        expect($sets->saveIconSet($failing))->toBeTrue();
        $settings->iconSetsPath = $root;
        $settings->enableCache = false;
        $cache->set('icon-picker:modified-time', 1);

        IconPicker::$plugin->getService()->checkToInvalidateCache();

        clearstatcache();
        expect($cache->get('icon-picker:modified-time'))->toBe(filemtime($root));
    } finally {
        [$settings->iconSetsPath, $settings->enableCache] = $previous;
        $cache->delete('icon-picker:modified-time');

        if ($saved = $sets->getIconSetByHandle($failing->handle)) {
            $sets->deleteIconSet($saved);
        }

        rmdir($root);
    }
})->skip(fn() => !App::devMode(), 'The icons folder check only runs in dev mode.');
