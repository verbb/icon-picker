<?php

declare(strict_types=1);

use craft\feedme\base\Field;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\integrations\feedme\fields\IconPicker;

beforeAll(function() {
    if (!class_exists(Field::class)) {
        require_once dirname(__DIR__) . '/Support/FeedMeStubs.php';
    }
});

it('keeps the saved icon when a feed item doesn’t have the icon’s node', function(bool $setEmptyValues) {
    $integration = new IconPicker();
    $integration->field = new IconPickerField(['handle' => 'feedIcon', 'iconSets' => []]);
    $integration->feed = ['setEmptyValues' => $setEmptyValues];

    // Feed Me's value for a missing node, which it leaves out of the import
    $integration->feedData = null;
    expect($integration->parseField())->toBeNull();

    // A blank node still clears the icon when the feed sets empty values
    if ($setEmptyValues) {
        $integration->feedData = '';
        expect($integration->parseField())->not->toBeNull();
    }
})->with([true, false]);
