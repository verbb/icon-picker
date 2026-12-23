<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\RemoteCssIconSet;
use verbb\iconpicker\base\RemoteSvgIconSet;

it('persists inherited remote provider package versions and variants', function() {
    $service = IconPicker::$plugin->getIconSets();
    foreach ($service->getRegisteredIconSets() as $type) {
        $set = new $type();
        if (!$set instanceof RemoteSvgIconSet && !$set instanceof RemoteCssIconSet) {
            continue;
        }
        $set->name = 'Provider settings';
        $set->handle = 'provider' . bin2hex(random_bytes(4));
        $set->cdnVersion = '1.2.3';
        if ($set instanceof RemoteSvgIconSet) {
            $set->variants = [];
        }
        expect($service->saveIconSet($set))->toBeTrue();
        try {
            $loaded = $service->getIconSetById($set->id);
            expect($loaded->cdnVersion)->toBe('1.2.3', $type);
            if ($set instanceof RemoteSvgIconSet) {
                expect($loaded->variants)->toBe([], $type);
            }
        } finally {
            $service->deleteIconSet($set);
        }
    }
});

it('keeps each CSS icon rendering attribute with its owning set', function() {
    $service = IconPicker::$plugin->getIconSets();
    $set = new verbb\iconpicker\iconsets\BootstrapIcons(['name' => 'Mixed CSS', 'handle' => 'mixed' . bin2hex(random_bytes(4))]);
    expect($service->saveIconSet($set))->toBeTrue();
    try {
        $set->populateIcons();
        $payload = $set->icons[0]->jsonSerialize();
        expect($payload)->toHaveKey('cssAttribute', 'class');
    } finally {
        $service->deleteIconSet($set);
    }
});

it('preserves an explicitly cleared Font Awesome style selection', function() {
    $service = IconPicker::$plugin->getIconSets();
    $set = new verbb\iconpicker\iconsets\FontAwesome([
        'name' => 'Empty styles', 'handle' => 'emptyStyles' . bin2hex(random_bytes(4)),
        'type' => 'kit', 'apiKey' => 'test-only', 'styles' => [],
    ]);
    expect($service->saveIconSet($set))->toBeTrue();
    try {
        $loaded = $service->getIconSetById($set->id);
        $includesStyle = new ReflectionMethod($loaded, '_shouldIncludeStyle');
        expect($includesStyle->invoke($loaded, ['family' => 'classic', 'style' => 'solid']))->toBeFalse()
            ->and($loaded->styles)->toBe('');
    } finally {
        $service->deleteIconSet($set);
    }
});

it('includes common Material Design Icons from the pinned font catalog', function() {
    $set = new \verbb\iconpicker\iconsets\MaterialDesignIcons(['handle' => 'mdiCatalog']);
    $set->populateIcons(false);
    $values = array_column($set->icons, 'value');
    foreach (['home', 'account', 'heart', 'star', 'check', 'magnify'] as $name) {
        expect($values)->toContain('mdi mdi-' . $name);
    }
});

it('lists every Feather icon it has artwork for', function() {
    $set = new \verbb\iconpicker\iconsets\Feather(['handle' => 'featherCatalog']);
    $set->populateIcons(false);
    $artwork = \craft\helpers\Json::decode(file_get_contents(dirname(__DIR__, 2) . '/src/json/feather-icons.json'));

    expect(array_column($set->icons, 'value'))->toEqualCanonicalizing(array_keys($artwork))
        ->toContain('check', 'download', 'arrow-left');
});

it('uses the legacy css.gg class for the renamed Vercel icon', function() {
    $set = new \verbb\iconpicker\iconsets\CssGg(['handle' => 'ggCatalog']);
    $set->populateIcons(false);
    $icons = array_values(array_filter($set->icons, fn($icon) => $icon->label === 'vercel'));
    expect($icons)->toHaveCount(1)->and($icons[0]->value)->toBe('gg-zeit');
});


it('normalizes existing css.gg Vercel selections for template output', function() {
    $service = \verbb\iconpicker\IconPicker::$plugin->getIconSets();
    $set = new \verbb\iconpicker\iconsets\CssGg(['name' => 'Legacy logo', 'handle' => 'legacyLogo' . bin2hex(random_bytes(4))]);
    expect($service->saveIconSet($set))->toBeTrue();
    try {
        $icon = new \verbb\iconpicker\models\Icon(['type' => 'css', 'value' => 'gg-vercel', 'iconSetHandle' => $set->handle]);
        expect((string)$icon)->toBe('gg-zeit')->and($icon->getDisplayValue())->toBe('gg-zeit');
    } finally {
        $service->deleteIconSet($set);
    }
});

it('uses the class names in the Ionicons (Legacy) stylesheet for new and saved icons', function() {
    $service = \verbb\iconpicker\IconPicker::$plugin->getIconSets();
    $set = new \verbb\iconpicker\iconsets\Ionicons(['name' => 'Legacy Ionicons', 'handle' => 'legacyIonicons' . bin2hex(random_bytes(4))]);
    $set->populateIcons(false);
    $values = array_column($set->icons, 'value', 'label');

    expect($values)->toMatchArray(['toggle' => 'icon-switch', 'radio-button-on-sharp' => 'icon-radio-on-sharp', 'add' => 'icon-add'])
        ->not->toHaveKey('logo-paypal')
        ->and(array_intersect($values, array_keys($set::RENAMED_CLASSES)))->toBe([]);

    $set->variants = ['filled'];
    $set->populateIcons(false);
    expect(array_column($set->icons, 'value', 'label'))->toHaveKey('checkmark-done', 'icon-checkmark-done-outline');
    $set->variants = ['*'];

    expect($service->saveIconSet($set))->toBeTrue();
    try {
        foreach (['icon-mail-unread-outline' => 'icon-mail-notification-outline', 'icon-checkmark-done' => 'icon-checkmark-done-outline', 'icon-toggle' => 'icon-switch', 'icon-add' => 'icon-add'] as $saved => $class) {
            $icon = new \verbb\iconpicker\models\Icon(['type' => 'css', 'value' => $saved, 'iconSetHandle' => $set->handle]);
            expect((string)$icon)->toBe($class)->and($icon->getDisplayValue())->toBe($class);
        }
    } finally {
        $service->deleteIconSet($set);
    }
});

it('keeps existing SVG selections renderable after narrowing the available variants', function() {
    $set = new \verbb\iconpicker\iconsets\Heroicons(['handle' => 'narrowVariants' . bin2hex(random_bytes(4)), 'variants' => ['solid']]);
    $set->populateIcons(false);
    $selected = new \verbb\iconpicker\models\Icon(['type' => 'svg', 'value' => 'academic-cap', 'iconSet' => 'outline']);
    expect(array_unique(array_column($set->icons, 'iconSet')))->toBe(['solid'])
        ->and($set->resolveSvgUrl($selected))->toBe('https://cdn.jsdelivr.net/npm/heroicons@2.2.0/24/outline/academic-cap.svg');
    $selected->value = 'not-a-catalog-icon';
    expect($set->resolveSvgUrl($selected))->toBeNull();
});
