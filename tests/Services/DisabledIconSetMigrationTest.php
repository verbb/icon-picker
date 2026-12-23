<?php

declare(strict_types=1);

use craft\helpers\Db;
use verbb\iconpicker\IconPicker;
use verbb\iconpicker\iconsets\BootstrapIcons;
use verbb\iconpicker\services\IconSets;

it('disables icon sets that older versions stored as an empty string', function() {
    $service = IconPicker::$plugin->getIconSets();
    $set = new BootstrapIcons(['name' => 'Disabled before 3.1', 'handle' => 'legacyDisabled' . bin2hex(random_bytes(4)), 'enabled' => false]);
    expect($service->saveIconSet($set))->toBeTrue();
    $migration = 'verbb\\iconpicker\\migrations\\m261221_000000_disabled_icon_sets';
    $resetMemo = fn() => (new ReflectionProperty(IconSets::class, '_iconSets'))->setValue($service, null);

    try {
        // 2.x and 3.0 wrote the project config's `false` to the string column as ''
        Db::update('{{%iconpicker_iconsets}}', ['enabled' => ''], ['uid' => $set->uid], [], false);
        expect(class_exists($migration))->toBeTrue();

        $instance = new $migration();
        $instance->compact = true;
        $instance->safeUp();
        $resetMemo();

        expect($service->getIconSetByUid($set->uid)->getEnabled())->toBeFalse()
            ->and(array_column($service->getAllEnabledIconSets(), 'uid'))->not->toContain($set->uid);
    } finally {
        $resetMemo();
        Craft::$app->getProjectConfig()->saveModifiedConfigData();
        Craft::$app->getProjectConfig()->reset();
        $service->deleteIconSet($service->getIconSetByUid($set->uid) ?? $set);
    }
});
