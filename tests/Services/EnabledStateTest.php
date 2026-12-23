<?php

declare(strict_types=1);

use craft\web\View;
use Tests\Support\AdminUser;
use Tests\Support\CpRequestContext;
use verbb\iconpicker\IconPicker;
use verbb\iconpicker\controllers\IconSetsController;
use verbb\iconpicker\iconsets\BootstrapIcons;
use verbb\iconpicker\services\IconSets;

it('preserves a disabled boolean through project config and database storage', function() {
    $service = IconPicker::$plugin->getIconSets();
    $set = new BootstrapIcons(['name' => 'Disabled source', 'handle' => 'disabled' . bin2hex(random_bytes(4)), 'enabled' => false]);
    expect($service->saveIconSet($set))->toBeTrue();
    try {
        expect($service->getIconSetById($set->id)->getEnabled())->toBeFalse();
        expect(array_column($service->getAllEnabledIconSets(), 'uid'))->not->toContain($set->uid);
        $set->enabled = true;
        expect($service->saveIconSet($set))->toBeTrue();
        expect($service->getIconSetById($set->id)->getEnabled())->toBeTrue();
    } finally {
        Craft::$app->getProjectConfig()->saveModifiedConfigData();
        Craft::$app->getProjectConfig()->reset();
        $service->deleteIconSet($set);
    }
});

it('keeps a new icon set switched off when it couldn’t be saved', function(bool $enabled) {
    AdminUser::login();
    CpRequestContext::activate('icon-picker/settings/icon-sets/new', 'GET');
    $set = new BootstrapIcons(['name' => '', 'handle' => 'draftSet', 'enabled' => $enabled]);
    expect(IconPicker::$plugin->getIconSets()->saveIconSet($set))->toBeFalse();

    $response = (new IconSetsController('icon-sets', IconPicker::$plugin))->actionEdit(null, $set);
    // The whole page needs a signed-in web request, so render only the sidebar, with the import from the top of the template
    $source = file_get_contents(Craft::getAlias('@verbb/iconpicker/templates/settings/icon-sets/_edit.html'));
    preg_match('/{% block details %}(.*?){% endblock %}/s', $source, $block);
    $html = Craft::$app->getView()->renderString("{% import '_includes/forms' as forms %}" . $block[1], $response->variables, View::TEMPLATE_MODE_CP);

    expect($html)->toContain('aria-checked="' . ($enabled ? 'true' : 'false') . '"');
})->with(['on' => [true], 'off' => [false]]);

it('keeps a disabled icon set switched off when its class is missing', function() {
    $service = IconPicker::$plugin->getIconSets();
    $set = new BootstrapIcons(['name' => 'Missing provider', 'handle' => 'missing' . bin2hex(random_bytes(4)), 'enabled' => false]);
    expect($service->saveIconSet($set))->toBeTrue();

    try {
        AdminUser::login();
        CpRequestContext::activate('icon-picker/settings/icon-sets/edit', 'GET');
        Craft::$app->getDb()->createCommand()->update('{{%iconpicker_iconsets}}', ['type' => 'modules\\icons\\UnavailableIconSet'], ['id' => $set->id])->execute();
        IconPicker::$plugin->set('iconSets', new IconSets());

        $response = (new IconSetsController('icon-sets', IconPicker::$plugin))->actionEdit($set->id);

        expect($response->variables['missingIconSetPlaceholder'])->not->toBeNull()
            ->and($response->variables['iconSet']->getEnabled())->toBeFalse();
    } finally {
        IconPicker::$plugin->set('iconSets', $service);
        Craft::$app->getProjectConfig()->saveModifiedConfigData();
        Craft::$app->getProjectConfig()->reset();
        $service->deleteIconSet($set);
    }
});
