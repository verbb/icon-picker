<?php

declare(strict_types=1);

use craft\helpers\Html;
use verbb\iconpicker\helpers\RedactorSvgFilter;

it('keeps XML declarations out of the text when a rich text icon is saved again', function() {
    // Redactor isn't installed here. It purifies a value, then puts the cleaned SVGs back, as this does.
    $save = function(string $html, array $filters = []): string {
        $svgs = [];
        $html = preg_replace_callback('/<svg\b.*?<\/svg>/is', function(array $match) use (&$svgs): string {
            $token = 'svgtoken' . count($svgs) . 'x';
            $svgs[$token] = Html::sanitizeSvg($match[0]);
            return $token;
        }, $html);
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null);
        $config->set('Filter.Custom', $filters);

        return strtr((new HTMLPurifier($config))->purify($html), $svgs);
    };
    $icon = '<p>Call us<span class="icon-picker-redactor-icon"><svg class="ip-sprite-sheet-a ip-sprite-symbol-bell"><use href="#bell"></use></svg></span> now</p>';

    // What Craft does by itself. If this stops failing, the filter isn't needed.
    $damaged = $save($save($save($icon)));
    expect(substr_count($damaged, '&lt;?xml'))->toBe(2);

    $filters = [new RedactorSvgFilter()];
    $saved = $save($save($save($icon, $filters), $filters), $filters);
    expect($saved)->not->toContain('&lt;?xml')->toContain('href="#bell"')->toContain('Call us<span');

    // Text that was already saved with declarations is cleaned, and other content is left alone.
    expect($save($damaged, $filters))->not->toContain('&lt;?xml')->toContain('href="#bell"');
    $code = '<p>Start with &lt;?xml version="1.0"?&gt;</p>';
    expect($save($code, $filters))->toBe($code);
});
