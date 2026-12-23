<?php

declare(strict_types=1);

use craft\elements\Entry;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\iconsets\BootstrapIcons;
use verbb\iconpicker\iconsets\CssGg;
use verbb\iconpicker\models\Icon;

it('doesn’t offer a package version for css.gg, whose stylesheet has a fixed URL', function() {
    Craft::$app->getView()->setTemplateMode(\craft\web\View::TEMPLATE_MODE_CP);

    expect((string)(new CssGg())->getSettingsHtml())->not->toContain('cdnVersion')
        ->and((string)(new BootstrapIcons())->getSettingsHtml())->toContain('cdnVersion');
});

it('keeps the shape of css.gg icons in previews', function() {
    $field = new IconPickerField(['handle' => 'cssGgPreview']);
    $icon = new Icon(['type' => Icon::TYPE_CSS, 'value' => 'gg-add']);

    foreach ([$field->getPreviewHtml($icon, new Entry()), $field->getThumbHtml($icon, new Entry(), 32), $field->getStaticHtml($icon, new Entry())] as $html) {
        expect($html)->toContain('<span class="gg-add" style="flex-shrink: 0; --ggs: calc(16 / 22);"></span>');
    }

    // Other icons aren't resized
    expect($field->getPreviewHtml(new Icon(['type' => Icon::TYPE_CSS, 'value' => 'fas fa-heart']), new Entry()))->not->toContain('style=');
});
