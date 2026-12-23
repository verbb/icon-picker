<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\iconsets\SvgSprite;
use verbb\iconpicker\iconsets\WebFont;

it('indexes fonts and sprite sheets whose names contain brackets, with their metadata', function() {
    // Variable fonts are often named like `MaterialSymbolsOutlined[FILL,GRAD,opsz,wght].ttf`. The CP saves the bare name.
    $root = sys_get_temp_dir() . '/icon-brackets-' . bin2hex(random_bytes(4));
    mkdir($root);
    copy(Craft::getAlias('@app/web/assets/cp/dist/fonts/Craft.ttf'), $root . '/Glyphs[opsz,wght].ttf');
    file_put_contents($root . '/icons[v2]-sprites.svg', '<svg xmlns="http://www.w3.org/2000/svg"><symbol id="one"/><symbol id="two"/></svg>');
    file_put_contents($root . '/icons[v2]-sprites-metadata.json', '{"one": ["first"]}');
    $settings = IconPicker::$plugin->getSettings();
    $previousPath = $settings->iconSetsPath;
    $settings->iconSetsPath = $root;
    $font = new WebFont(['handle' => basename($root) . 'Font', 'fontFile' => 'Glyphs[opsz,wght].ttf']);
    $sprite = new SvgSprite(['handle' => basename($root) . 'Sprite', 'spriteFile' => 'icons[v2]-sprites.svg']);

    try {
        $font->populateIcons(false);
        $sprite->populateIcons(false);

        expect($font->icons)->not->toBeEmpty()
            ->and($font->fonts)->toHaveCount(1)
            ->and(array_column($sprite->icons, 'value'))->toBe(['one', 'two'])
            ->and($sprite->icons[0]->keywords)->toBe('first');
    } finally {
        // The cache key includes the icons path, so clear it before restoring the setting
        Craft::$app->getCache()->delete(WebFont::getCacheKey($font->handle));
        Craft::$app->getCache()->delete(SvgSprite::getCacheKey($sprite->handle));
        $settings->iconSetsPath = $previousPath;
        foreach (glob($root . '/*') as $file) {
            unlink($file);
        }
        rmdir($root);
    }
});
