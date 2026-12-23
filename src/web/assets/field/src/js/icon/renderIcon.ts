// Renders a single Icon Picker icon into a host element (chip + grid cells).
// Four types match the PHP Icon model: svg | sprite | glyph | css.
//
// SVG catalog/chip paint via <img src={url}> so large sets don't ship markup in
// the AJAX payload, and so Carbon-style shared .cls-* / id="icon" can't bleed
// across cells (inline SVG in the light DOM).

import { startCase, toLower, upperFirst, words } from 'lodash-es';

export interface IconItem {
    /** Server-resolved relative folder; set metadata is sent once per catalog. */
    browsePath?: string;
    /** Catalog-only organization; never submitted as part of a selection. */
    browseGroup?: { id: string; label: string; path: string };
    value?: string | null;
    iconSet?: string | null;
    iconSetHandle?: string | null;
    iconSetUid?: string | null;
    type?: string | null;
    label?: string | null;
    keywords?: string | null;
    /** Public URL for SVG files — preferred paint path for type=svg. */
    url?: string | null;
    /** Glyph entity / sprite id / CSS class. Not used for SVG catalog rows. */
    displayValue?: string | null;
    id?: string | null;
    cssAttribute?: string | null;
    fontClass?: string | null;
    spriteId?: string | null;
    spriteSheet?: string | null;
}

/**
 * The name shown for an icon (e.g. `icon-home2` → `Icon Home 2`). This is lodash `startCase(toLower(label))`, as in the
 * Vue field, without its step that swaps accented letters for plain ones (`año` → `Año`, not `Ano`).
 * A name with no letters or digits, such as `+`, is shown as it is.
 */
export const humanizeLabel = (label?: string | null): string => {
    if (!label) {
        return '';
    }

    return words(toLower(label.normalize('NFC')).replace(/['\u2019]/g, '')).map(upperFirst).join(' ') || label;
};

/** The same name with plain letters, so that a search for `ano` or `uber uns` finds `año` and `über-uns`. */
export const unaccentedLabel = (label?: string | null): string => startCase(toLower(label || ''));

/**
 * Paint `item` into `host`, replacing previous children.
 * `cssAttribute` comes from the AJAX payload (usually `class`) for CSS icon sets.
 */
export const renderIconInto = (
    host: HTMLElement,
    item: IconItem | null | undefined,
    cssAttribute = 'class',
): void => {
    host.replaceChildren();

    if (!item?.type) {
        return;
    }

    const display = item.displayValue ?? '';

    if (item.type === 'svg') {
        // Prefer URL <img> (catalog + chip). Never paint forged displayValue markup.
        if (item.url) {
            const img = document.createElement('img');
            img.src = item.url;
            img.alt = '';
            img.decoding = 'async';
            img.loading = 'lazy';
            host.appendChild(img);
        }

        return;
    }

    if (item.type === 'sprite') {
        const spriteId = item.spriteId ?? display;
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 1000 1000');
        if (item.spriteSheet) {
            svg.classList.add(`ip-sprite-sheet-${encodeURIComponent(item.spriteSheet)}`, `ip-sprite-symbol-${encodeURIComponent(display)}`);
        }
        const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
        use.setAttributeNS('http://www.w3.org/1999/xlink', 'href', `#${spriteId}`);
        use.setAttribute('href', `#${spriteId}`);
        svg.appendChild(use);
        host.appendChild(svg);
        return;
    }

    if (item.type === 'glyph') {
        const span = document.createElement('span');
        span.className = `ipui-font ${item.fontClass || `font-face-${item.iconSet ?? ''}`}`;
        // Catalog glyphs are HTML entities (`&#xE90A;`). Accept a missing trailing
        // semicolon from legacy payloads, then normalize before paint.
        const raw = display.trim();
        if (/^&#(?:x[0-9a-f]+|\d+);?$/i.test(raw)) {
            span.innerHTML = raw.endsWith(';') ? raw : `${raw};`;
        } else {
            span.textContent = display;
        }
        host.appendChild(span);
        return;
    }

    if (item.type === 'css') {
        // Feather catalog rows may include trusted inline SVG from server cache.
        if (display.trimStart().startsWith('<svg') && item.iconSetHandle) {
            const wrap = document.createElement('div');
            wrap.innerHTML = display;
            host.appendChild(wrap);
            return;
        }

        const span = document.createElement('span');
        span.setAttribute(item.cssAttribute || cssAttribute, display);
        host.appendChild(span);
    }
};
