<?php
namespace verbb\iconpicker\helpers;

use HTMLPurifier_Filter;

/**
 * Craft puts an XML declaration in front of every SVG it cleans in an HTML field. When the stored value is saved again,
 * HTML Purifier turns that declaration into visible text. This removes them from icons before the value is purified,
 * including the ones that are already text.
 */
class RedactorSvgFilter extends HTMLPurifier_Filter
{
    // Properties
    // =========================================================================

    public $name = 'IconPickerRedactorSvg';


    // Public Methods
    // =========================================================================

    public function preFilter($html, $config, $context): string
    {
        $space = '(?:\s|&nbsp;|<br\s*\/?>)*+';

        return preg_replace('/(<span\b[^>]*\bicon-picker-redactor-icon\b[^>]*>)' . $space . '(?:(?:<|&lt;)\?xml\b[^<>]*?\?(?:>|&gt;)' . $space . ')++/iu', '$1', $html) ?? $html;
    }
}
