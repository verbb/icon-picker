<?php

declare(strict_types=1);

use craft\elements\Entry;
use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\models\Icon;

class CssAttributePreviewIconSet extends IconSet
{
    public string $cssAttribute = 'data-icon';

    public function fetchIcons(): void
    {
        $this->icons[] = new Icon(['type' => Icon::TYPE_CSS, 'iconSetHandle' => $this->handle, 'value' => 'star']);
    }
}

it('renders previews with the icon set’s CSS attribute', function() {
    $sets = IconPicker::$plugin->getIconSets();
    $set = new CssAttributePreviewIconSet(['name' => 'Data icons', 'handle' => 'dataIcons' . bin2hex(random_bytes(4))]);
    expect($sets->saveIconSet($set))->toBeTrue();

    try {
        $field = new IconPickerField(['handle' => 'dataIconPreview']);
        $icon = new Icon(['type' => Icon::TYPE_CSS, 'iconSetHandle' => $set->handle, 'value' => 'star']);

        expect($field->getPreviewHtml($icon, new Entry()))->toContain('<span data-icon="star"></span>')
            ->and($field->getThumbHtml($icon, new Entry(), 32))->toContain('<span data-icon="star"></span>')
            ->and($field->getStaticHtml($icon, new Entry()))->toContain('<span data-icon="star"></span>');
    } finally {
        if ($saved = $sets->getIconSetByHandle($set->handle)) {
            $sets->deleteIconSet($saved);
        }
    }
});

it('keeps using the class attribute for icons without a custom attribute', function() {
    $field = new IconPickerField(['handle' => 'classIconPreview']);
    $icon = new Icon(['type' => Icon::TYPE_CSS, 'value' => 'fas fa-heart']);

    expect($field->getPreviewHtml($icon, new Entry()))->toContain('<span class="fas fa-heart"></span>');
});
