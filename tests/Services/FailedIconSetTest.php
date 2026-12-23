<?php

declare(strict_types=1);

use craft\elements\Entry;
use craft\elements\User;
use Tests\Support\CpRequestContext;
use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\controllers\IconsController;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\helpers\CpInputContext;
use verbb\iconpicker\iconsets\BootstrapIcons;
use verbb\iconpicker\models\Icon;

class FailingIconSet extends IconSet
{
    public static bool $fails = true;
    public static int $calls = 0;

    public function fetchIcons(): void
    {
        self::$calls++;

        if (self::$fails) {
            throw new RuntimeException('Provider unavailable');
        }

        $this->icons[] = new Icon(['type' => Icon::TYPE_CSS, 'iconSetHandle' => $this->handle, 'value' => 'star']);
    }
}

it('keeps the other icon sets when one can’t load', function() {
    $service = IconPicker::$plugin->getIconSets();
    $settings = IconPicker::$plugin->getSettings();
    $config = Craft::$app->getProjectConfig();
    $previousCache = Craft::$app->getCache();
    $suffix = bin2hex(random_bytes(4));
    Craft::$app->set('cache', new \yii\caching\ArrayCache());
    FailingIconSet::$fails = true;
    $failing = new FailingIconSet(['name' => 'Provider', 'handle' => 'failingSet' . $suffix, 'enabled' => true]);
    $working = new BootstrapIcons(['name' => 'Bootstrap', 'handle' => 'workingSet' . $suffix, 'enabled' => true]);
    expect($service->saveIconSet($failing))->toBeTrue()
        ->and($service->saveIconSet($working))->toBeTrue();
    $field = new IconPickerField(['name' => 'Failed set', 'handle' => 'failedSet' . $suffix, 'iconSets' => [$failing->uid, $working->uid]]);
    expect(Craft::$app->getFields()->saveField($field))->toBeTrue();

    try {
        $siteId = Craft::$app->getSites()->getCurrentSite()->id;
        Craft::$app->getUser()->setIdentity(User::find()->admin(true)->one());
        CpRequestContext::activate('actions/icon-picker/icons/icons-for-field');
        $context = CpInputContext::create($field, null);
        Craft::$app->getRequest()->setIsConsoleRequest(true);
        Craft::$app->getRequest()->setBodyParams([
            'fieldId' => $field->id,
            'siteId' => $siteId,
            'context' => $context,
        ]);
        $run = function(string $action): array {
            $controller = new IconsController('icons', IconPicker::$plugin);
            $controller->enableCsrfValidation = false;

            return $controller->runAction($action)->data;
        };

        foreach (['icons-for-field', 'resources-for-field'] as $action) {
            $data = $run($action);
            expect($data['failedIconSets'])->toBe([['handle' => $failing->handle, 'name' => 'Provider']])
                ->and(array_column($data['fonts'], 'iconSetHandle'))->toContain($working->handle);
        }

        expect(array_unique(array_column($run('icons-for-field')['icons'], 'iconSetHandle')))->toBe([$working->handle]);

        // Saved icons from the set still show, without stopping the page or asking the set again for each one
        FailingIconSet::$calls = 0;

        for ($i = 0; $i < 5; $i++) {
            $icon = new Icon(['type' => Icon::TYPE_CSS, 'iconSetHandle' => $failing->handle, 'value' => 'star']);
            expect($field->getPreviewHtml($icon, new Entry()))->toContain('<span class="star"></span>');
        }

        expect(FailingIconSet::$calls)->toBeLessThanOrEqual(2);

        // The failure isn't cached, so the set is back on the next request
        FailingIconSet::$fails = false;
        $data = $run('icons-for-field');
        expect($data['failedIconSets'])->toBe([])
            ->and(array_column($data['icons'], 'iconSetHandle'))->toContain($failing->handle);
    } finally {
        FailingIconSet::$fails = false;
        Craft::$app->set('cache', $previousCache);
        $config->saveModifiedConfigData();
        $config->reset();
        Craft::$app->getFields()->deleteField($field);
        $service->deleteIconSet($failing);
        $service->deleteIconSet($working);
    }
});
