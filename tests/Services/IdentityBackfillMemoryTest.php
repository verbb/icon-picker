<?php

declare(strict_types=1);

use craft\db\Query;
use craft\elements\GlobalSet;
use craft\fieldlayoutelements\CustomField;
use craft\helpers\Json;
use craft\helpers\StringHelper;
use craft\models\FieldLayout;
use craft\models\FieldLayoutTab;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\helpers\IconSetIdentity;
use yii\db\JsonExpression;

it('backfills icon set identity without holding every element’s content in memory', function() {
    $db = Craft::$app->getDb();
    $suffix = bin2hex(random_bytes(4));
    $padType = 'tests\\IdentityBackfillPad' . $suffix;

    // The backfill only runs when a field layout holds an Icon Picker field
    $field = new IconPickerField(['name' => 'Backfill memory', 'handle' => 'backfillMemory' . $suffix, 'iconSets' => '*']);
    expect(Craft::$app->getFields()->saveField($field))->toBeTrue();
    $layout = new FieldLayout(['type' => GlobalSet::class]);
    $layout->setTabs([new FieldLayoutTab(['layout' => $layout, 'name' => 'Content', 'elements' => [new CustomField($field)]])]);
    expect(Craft::$app->getFields()->saveLayout($layout))->toBeTrue();
    $column = $layout->getCustomFieldElements()[0]->uid;

    try {
        // About 60 MB of unrelated content, then one stored icon that needs its set's UID
        $text = str_repeat('x', 60000);

        for ($batch = 0; $batch < 10; $batch++) {
            $ids = [];

            for ($i = 0; $i < 100; $i++) {
                $db->createCommand()->insert('{{%elements}}', ['type' => $padType, 'enabled' => true, 'archived' => false, 'uid' => StringHelper::UUID()])->execute();
                $ids[] = (int)$db->getLastInsertID('{{%elements}}');
            }

            $db->createCommand()->batchInsert('{{%elements_sites}}', ['elementId', 'siteId', 'content', 'enabled', 'uid'], array_map(
                fn($id) => [$id, Craft::$app->getSites()->getPrimarySite()->id, new JsonExpression(['unrelated' => $text]), true, StringHelper::UUID()],
                $ids,
            ))->execute();
        }

        $db->createCommand()->insert('{{%elements}}', ['type' => $padType, 'enabled' => true, 'archived' => false, 'uid' => StringHelper::UUID()])->execute();
        $iconElementId = (int)$db->getLastInsertID('{{%elements}}');
        $db->createCommand()->insert('{{%elements_sites}}', [
            'elementId' => $iconElementId,
            'siteId' => Craft::$app->getSites()->getPrimarySite()->id,
            'content' => new JsonExpression([$column => ['type' => 'svg', 'value' => '/a.svg', 'iconSetHandle' => 'backfillMemory' . $suffix]]),
            'enabled' => true,
            'uid' => StringHelper::UUID(),
        ])->execute();

        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();

        IconSetIdentity::backfill('backfillMemory' . $suffix, 'backfill-memory-uid');

        $used = memory_get_peak_usage() - $before;
        $stored = Json::decode((new Query())->select('content')->from('{{%elements_sites}}')->where(['elementId' => $iconElementId])->scalar());
        $storedIcon = is_string($stored[$column]) ? Json::decode($stored[$column]) : $stored[$column];

        expect($used)->toBeLessThan(30 * 1024 * 1024)
            ->and($storedIcon['iconSetUid'])->toBe('backfill-memory-uid');
    } finally {
        $db->createCommand()->delete('{{%elements}}', ['type' => $padType])->execute();
        Craft::$app->getFields()->deleteLayout($layout);
        Craft::$app->getFields()->deleteField($field);
    }
});
