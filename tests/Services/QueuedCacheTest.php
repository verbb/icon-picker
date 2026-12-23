<?php

declare(strict_types=1);

use craft\db\Query;
use craft\helpers\Db;
use craft\helpers\Json;
use craft\queue\Queue;
use verbb\iconpicker\IconPicker;
use verbb\iconpicker\iconsets\Heroicons;
use verbb\iconpicker\queue\jobs\GenerateIconSetCache;

it('generates the cache from an icon set’s current settings when another process changed them', function() {
    $service = IconPicker::$plugin->getIconSets();
    $set = new Heroicons(['name' => 'Queued', 'handle' => 'queued' . bin2hex(random_bytes(4)), 'variants' => ['outline']]);
    expect($service->saveIconSet($set))->toBeTrue();

    try {
        // An earlier job in the same process loads the icon sets
        $service->getIconSetByUid($set->uid)->populateIcons();

        // Another request then changes the settings, which this process isn't told about
        $table = '{{%iconpicker_iconsets}}';
        $settings = Json::decode((new Query())->select('settings')->from($table)->where(['id' => $set->id])->scalar());
        Db::update($table, ['settings' => Json::encode(['variants' => ['solid']] + $settings)], ['id' => $set->id]);

        $queue = new class() extends Queue {
            public function setProgress(int $progress, ?string $label = null): void
            {
            }
        };
        (new GenerateIconSetCache(['iconSetUid' => $set->uid, 'iconSetHandle' => $set->handle]))->execute($queue);

        $current = $service->getIconSetByUid($set->uid);
        $current->populateIcons();

        expect(array_values(array_unique(array_column($current->icons, 'iconSet'))))->toBe(['solid']);
    } finally {
        Craft::$app->getProjectConfig()->saveModifiedConfigData();
        Craft::$app->getProjectConfig()->reset();
        $service->deleteIconSet($set);
    }
});
