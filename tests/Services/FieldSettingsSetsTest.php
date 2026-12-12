<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\iconsets\SvgFolder;

it('keeps disabled icon sets selected when a field is edited', function() {
    $sets = IconPicker::$plugin->getIconSets();
    $suffix = bin2hex(random_bytes(4));
    $enabled = new SvgFolder(['name' => 'Enabled ' . $suffix, 'handle' => 'enabledSet' . $suffix, 'folder' => '[root]']);
    $disabled = new SvgFolder(['name' => 'Paused ' . $suffix, 'handle' => 'pausedSet' . $suffix, 'folder' => '[root]']);
    $unrelated = new SvgFolder(['name' => 'Unrelated ' . $suffix, 'handle' => 'unrelatedSet' . $suffix, 'folder' => '[root]']);
    expect($sets->saveIconSet($enabled))->toBeTrue()
        ->and($sets->saveIconSet($disabled))->toBeTrue()
        ->and($sets->saveIconSet($unrelated))->toBeTrue();
    Craft::$app->getView()->setTemplateMode(\craft\web\View::TEMPLATE_MODE_CP);

    try {
        foreach ([$disabled, $unrelated] as $set) {
            $set = $sets->getIconSetByHandle($set->handle);
            $set->setEnabled(false);
            expect($sets->saveIconSet($set))->toBeTrue();
        }

        $field = new IconPickerField(['iconSets' => [$enabled->uid, $disabled->uid]]);
        $html = $field->getSettingsHtml();

        // The disabled set stays a checked option, so it's posted back when the field is saved
        expect($html)->toMatch('/<input[^>]*value="' . preg_quote($disabled->uid, '/') . '"[^>]*checked/')
            ->and($html)->toContain('Paused ' . $suffix . ' (Disabled)')
            ->and($html)->not->toContain($unrelated->uid);
    } finally {
        foreach ([$enabled, $disabled, $unrelated] as $set) {
            if ($saved = $sets->getIconSetByHandle($set->handle)) {
                $sets->deleteIconSet($saved);
            }
        }
    }
});

it('keeps "All" when every icon set is disabled', function() {
    $sets = IconPicker::$plugin->getIconSets();
    $previous = [];
    Craft::$app->getView()->setTemplateMode(\craft\web\View::TEMPLATE_MODE_CP);

    try {
        foreach ($sets->getAllIconSets() as $set) {
            $previous[$set->handle] = $set->getEnabled(false);
            $set->setEnabled(false);
            expect($sets->saveIconSet($set))->toBeTrue();
        }

        $html = (new IconPickerField(['iconSets' => '*']))->getSettingsHtml();

        expect($html)->toMatch('/<input[^>]*name="iconSets"[^>]*value="\*"/');
    } finally {
        foreach ($previous as $handle => $enabled) {
            $set = $sets->getIconSetByHandle($handle);
            $set->setEnabled($enabled);
            $sets->saveIconSet($set);
        }
    }
});
