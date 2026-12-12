<?php

declare(strict_types=1);

use craft\elements\Entry;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\models\Icon;

it('renders an empty preview for an SVG icon whose file and icon set are gone', function() {
    $field = new IconPickerField(['handle' => 'missingSvgPreview']);

    // A set UID that no longer exists, and no local file, so there's no URL or inline SVG
    $icon = new Icon(['type' => Icon::TYPE_SVG, 'value' => 'activity', 'iconSet' => 'outline', 'iconSetUid' => 'deleted-set-' . bin2hex(random_bytes(4))]);

    expect($icon->getUrl())->toBeNull()
        ->and($field->getPreviewHtml($icon, new Entry()))->toBe('<div class="cp-icon"></div>')
        ->and($field->getThumbHtml($icon, new Entry(), 32))->toBe('<div class="cp-icon"></div>');
});
