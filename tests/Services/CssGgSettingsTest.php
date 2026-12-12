<?php

declare(strict_types=1);

use verbb\iconpicker\iconsets\BootstrapIcons;
use verbb\iconpicker\iconsets\CssGg;

it('doesn’t offer a package version for css.gg, whose stylesheet has a fixed URL', function() {
    Craft::$app->getView()->setTemplateMode(\craft\web\View::TEMPLATE_MODE_CP);

    expect((string)(new CssGg())->getSettingsHtml())->not->toContain('cdnVersion')
        ->and((string)(new BootstrapIcons())->getSettingsHtml())->toContain('cdnVersion');
});
