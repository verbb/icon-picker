<?php

declare(strict_types=1);

use craft\feedme\base\Field;
use verbb\iconpicker\IconPicker;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\iconsets\BootstrapIcons;
use verbb\iconpicker\integrations\feedme\fields\IconPicker as FeedMeIconPicker;

beforeAll(function() {
    if (!class_exists(Field::class)) {
        require_once dirname(__DIR__) . '/Support/FeedMeStubs.php';
    }
});

// What Feed Me compares the parsed value with
$stored = fn(IconPickerField $field, mixed $value) => $field->serializeValue($field->normalizeValue($value));

it('gives Feed Me the same value as the field stores, so unchanged elements are skipped', function() use ($stored) {
    $service = IconPicker::$plugin->getIconSets();
    $set = new BootstrapIcons(['name' => 'Feed Me', 'handle' => 'feedMe' . bin2hex(random_bytes(4))]);
    expect($service->saveIconSet($set))->toBeTrue();

    try {
        $field = new IconPickerField(['handle' => 'feedIcon', 'iconSets' => [$set->uid]]);
        $integration = new FeedMeIconPicker();
        $integration->field = $field;
        $integration->feedData = 'bi bi-alarm';

        $parsed = $integration->parseField();

        expect($parsed)->toBeArray()
            ->and($parsed['value'])->toBe('bi bi-alarm')
            ->and($parsed)->toEqual($stored($field, json_encode($parsed)));

        // An unknown icon only clears the field when the feed sets empty values
        $integration->feedData = 'unknown-icon';
        $integration->feed = ['setEmptyValues' => false];
        expect($integration->parseField())->toBe('');

        $integration->feed = ['setEmptyValues' => true];
        expect($integration->parseField())->toEqual($stored($field, null));
    } finally {
        Craft::$app->getProjectConfig()->saveModifiedConfigData();
        Craft::$app->getProjectConfig()->reset();
        $service->deleteIconSet($set);
    }
});

it('uses the last icon when Feed Me merges several into one value', function() {
    $first = ['value' => 'bi bi-alarm', 'iconSet' => null, 'iconSetHandle' => 'bootstrap', 'type' => 'css', 'label' => 'alarm'];
    $last = ['value' => 'bi bi-bell', 'iconSet' => null, 'iconSetHandle' => 'bootstrap', 'type' => 'css', 'label' => 'bell'];

    $icon = (new IconPickerField(['handle' => 'feedIcon']))->normalizeValue(array_merge_recursive($first, $last));

    expect($icon->value)->toBe('bi bi-bell')
        ->and($icon->label)->toBe('bell');
});
