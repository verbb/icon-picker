<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\iconsets\Feather;
use verbb\iconpicker\iconsets\SvgSprite;

it('links selections saved before icon set handles were stored to their icon set', function() {
    $root = sys_get_temp_dir() . '/legacy-selection-' . bin2hex(random_bytes(4));
    mkdir($root);
    file_put_contents($root . '/regular-sprites.svg', '<svg xmlns="http://www.w3.org/2000/svg"><symbol id="address-book" viewBox="0 0 24 24"><path d="M3 3h18v18H3z"/></symbol></svg>');
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsPath, $settings->iconSetsUrl];
    $settings->iconSetsPath = $root;
    $settings->iconSetsUrl = 'https://example.test/icons';
    $service = IconPicker::$plugin->getIconSets();
    $suffix = bin2hex(random_bytes(4));
    $sprite = new SvgSprite(['name' => 'Regular', 'handle' => 'legacySprite' . $suffix, 'spriteFile' => 'regular-sprites.svg']);
    $feather = new Feather(['name' => 'Feather', 'handle' => 'legacyFeather' . $suffix]);

    try {
        expect($service->saveIconSet($sprite))->toBeTrue()
            ->and($service->saveIconSet($feather))->toBeTrue();

        $field = new IconPickerField(['handle' => 'legacyIcon', 'iconSets' => [$sprite->uid, $feather->uid]]);

        // Craft 4 and 3.0.0 stored the sprite sheet name, or nothing for CSS sets, instead of the icon set
        $legacySprite = $field->normalizeValue(['type' => 'sprite', 'value' => 'address-book', 'iconSet' => 'regular', 'label' => 'address-book']);
        $legacyFeather = $field->normalizeValue(['type' => 'css', 'value' => 'activity', 'label' => 'activity']);

        expect($legacySprite->iconSetUid)->toBe($sprite->uid)
            ->and($legacySprite->getCpSpriteId())->toBe($sprite->getSpriteNamespace() . '-address-book')
            ->and($legacySprite->serializeValueForDb()['iconSetHandle'])->toBe($sprite->handle)
            ->and($legacyFeather->iconSetUid)->toBe($feather->uid);

        // Values the field's catalogs don't have stay unlinked
        expect($field->normalizeValue(['type' => 'sprite', 'value' => 'address-book', 'iconSet' => 'other'])->iconSetUid)->toBeNull()
            ->and($field->normalizeValue(['type' => 'css', 'value' => 'gg-heart'])->iconSetUid)->toBeNull();
    } finally {
        foreach ([$sprite, $feather] as $set) {
            if ($set->id) {
                $service->deleteIconSet($set);
            }
        }

        [$settings->iconSetsPath, $settings->iconSetsUrl] = $previous;
        unlink($root . '/regular-sprites.svg');
        rmdir($root);
    }
});

it('leaves a legacy selection unlinked when more than one of the field’s icon sets has it', function() {
    $root = sys_get_temp_dir() . '/legacy-selection-' . bin2hex(random_bytes(4));
    mkdir($root);
    file_put_contents($root . '/regular-sprites.svg', '<svg xmlns="http://www.w3.org/2000/svg"><symbol id="bell" viewBox="0 0 24 24"><path d="M3 3h18v18H3z"/></symbol></svg>');
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsPath, $settings->iconSetsUrl];
    $settings->iconSetsPath = $root;
    $settings->iconSetsUrl = 'https://example.test/icons';
    $service = IconPicker::$plugin->getIconSets();
    $suffix = bin2hex(random_bytes(4));
    $sets = [
        new SvgSprite(['name' => 'One', 'handle' => 'legacyOne' . $suffix, 'spriteFile' => 'regular-sprites.svg']),
        new SvgSprite(['name' => 'Two', 'handle' => 'legacyTwo' . $suffix, 'spriteFile' => 'regular-sprites.svg']),
    ];

    try {
        foreach ($sets as $set) {
            expect($service->saveIconSet($set))->toBeTrue();
        }

        $field = new IconPickerField(['handle' => 'legacyAmbiguous', 'iconSets' => [$sets[0]->uid, $sets[1]->uid]]);

        expect($field->normalizeValue(['type' => 'sprite', 'value' => 'bell', 'iconSet' => 'regular'])->iconSetUid)->toBeNull();
    } finally {
        foreach ($sets as $set) {
            if ($set->id) {
                $service->deleteIconSet($set);
            }
        }

        [$settings->iconSetsPath, $settings->iconSetsUrl] = $previous;
        unlink($root . '/regular-sprites.svg');
        rmdir($root);
    }
});

it('links legacy selections in fields using all icon sets to enabled sets only', function() {
    $root = sys_get_temp_dir() . '/legacy-selection-' . bin2hex(random_bytes(4));
    mkdir($root);
    file_put_contents($root . '/legacyall-sprites.svg', '<svg xmlns="http://www.w3.org/2000/svg"><symbol id="anchor" viewBox="0 0 24 24"><path d="M3 3h18v18H3z"/></symbol></svg>');
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsPath, $settings->iconSetsUrl];
    $settings->iconSetsPath = $root;
    $settings->iconSetsUrl = 'https://example.test/icons';
    $service = IconPicker::$plugin->getIconSets();
    $sprite = new SvgSprite(['name' => 'All sets', 'handle' => 'legacyAll' . bin2hex(random_bytes(4)), 'spriteFile' => 'legacyall-sprites.svg']);
    $legacy = ['type' => 'sprite', 'value' => 'anchor', 'iconSet' => 'legacyall'];

    try {
        expect($service->saveIconSet($sprite))->toBeTrue();

        expect((new IconPickerField(['handle' => 'legacyAllEnabled', 'iconSets' => '*']))->normalizeValue($legacy)->iconSetUid)->toBe($sprite->uid);

        $saved = $service->getIconSetByHandle($sprite->handle);
        $saved->setEnabled(false);
        expect($service->saveIconSet($saved))->toBeTrue();

        expect((new IconPickerField(['handle' => 'legacyAllDisabled', 'iconSets' => '*']))->normalizeValue($legacy)->iconSetUid)->toBeNull();
    } finally {
        if ($saved = $service->getIconSetByHandle($sprite->handle)) {
            $service->deleteIconSet($saved);
        }

        [$settings->iconSetsPath, $settings->iconSetsUrl] = $previous;
        unlink($root . '/legacyall-sprites.svg');
        rmdir($root);
    }
});

class LegacySelectionUnavailableIconSet extends \verbb\iconpicker\base\IconSet
{
    public function fetchIcons(): void
    {
        throw new RuntimeException('Unable to reach the provider.');
    }
}

it('leaves legacy selections unlinked, without failing, when a catalog the field uses can’t load', function() {
    $root = sys_get_temp_dir() . '/legacy-selection-' . bin2hex(random_bytes(4));
    mkdir($root);
    file_put_contents($root . '/unavail-sprites.svg', '<svg xmlns="http://www.w3.org/2000/svg"><symbol id="flag" viewBox="0 0 24 24"><path d="M3 3h18v18H3z"/></symbol></svg>');
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsPath, $settings->iconSetsUrl];
    $settings->iconSetsPath = $root;
    $settings->iconSetsUrl = 'https://example.test/icons';
    $service = IconPicker::$plugin->getIconSets();
    $suffix = bin2hex(random_bytes(4));
    $sprite = new SvgSprite(['name' => 'Sprite', 'handle' => 'legacyAvailable' . $suffix, 'spriteFile' => 'unavail-sprites.svg']);
    $failing = new LegacySelectionUnavailableIconSet(['name' => 'Unavailable', 'handle' => 'legacyUnavailable' . $suffix]);

    try {
        expect($service->saveIconSet($sprite))->toBeTrue()
            ->and($service->saveIconSet($failing))->toBeTrue();

        $field = new IconPickerField(['handle' => 'legacyUnavailable', 'iconSets' => [$sprite->uid, $failing->uid]]);

        expect($field->normalizeValue(['type' => 'sprite', 'value' => 'flag', 'iconSet' => 'unavail'])->iconSetUid)->toBeNull();
    } finally {
        foreach ([$sprite, $failing] as $set) {
            if ($saved = $service->getIconSetByHandle($set->handle)) {
                $service->deleteIconSet($saved);
            }
        }

        [$settings->iconSetsPath, $settings->iconSetsUrl] = $previous;
        unlink($root . '/unavail-sprites.svg');
        rmdir($root);
    }
});

it('links selections that kept the handle an icon set had before it was changed, but not a deleted set’s', function() {
    $root = sys_get_temp_dir() . '/legacy-selection-' . bin2hex(random_bytes(4));
    mkdir($root);
    file_put_contents($root . '/regular-sprites.svg', '<svg xmlns="http://www.w3.org/2000/svg"><symbol id="bell" viewBox="0 0 24 24"><path d="M3 3h18v18H3z"/></symbol></svg>');
    $settings = IconPicker::$plugin->getSettings();
    $previous = [$settings->iconSetsPath, $settings->iconSetsUrl];
    $settings->iconSetsPath = $root;
    $settings->iconSetsUrl = 'https://example.test/icons';
    $service = IconPicker::$plugin->getIconSets();
    $suffix = bin2hex(random_bytes(4));
    $renamed = new SvgSprite(['name' => 'Renamed', 'handle' => 'legacyNew' . $suffix, 'spriteFile' => 'regular-sprites.svg']);
    $deleted = new SvgSprite(['name' => 'Deleted', 'handle' => 'legacyGone' . $suffix, 'spriteFile' => 'regular-sprites.svg']);

    try {
        expect($service->saveIconSet($renamed))->toBeTrue()
            ->and($service->saveIconSet($deleted))->toBeTrue()
            ->and($service->deleteIconSet($deleted))->toBeTrue();

        $field = new IconPickerField(['handle' => 'legacyHandle', 'iconSets' => [$renamed->uid]]);
        $value = ['type' => 'sprite', 'value' => 'bell', 'iconSet' => 'regular'];

        // 3.0.1 to 3.0.16 stored the handle without a UID, and didn't update it when the set's handle changed
        $icon = $field->normalizeValue($value + ['iconSetHandle' => 'legacyOld' . $suffix]);

        expect($icon->iconSetUid)->toBe($renamed->uid)
            ->and($icon->serializeValueForDb()['iconSetHandle'])->toBe($renamed->handle)
            ->and($icon->getCpSpriteId())->toBe($renamed->getSpriteNamespace() . '-bell');

        expect($field->normalizeValue($value + ['iconSetHandle' => 'legacyGone' . $suffix])->iconSetUid)->toBeNull();
    } finally {
        if ($renamed->id) {
            $service->deleteIconSet($renamed);
        }

        [$settings->iconSetsPath, $settings->iconSetsUrl] = $previous;
        unlink($root . '/regular-sprites.svg');
        rmdir($root);
    }
});
