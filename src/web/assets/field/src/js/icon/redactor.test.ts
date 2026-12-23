// @vitest-environment happy-dom
/// <reference types="vite/client" />
import source from '../../../../redactor/dist/icon-picker.js?raw';
import { afterEach, expect, it, vi } from 'vitest';
import { renderIconInto } from './renderIcon.js';

class RedactorDom {
    constructor(public nodes: HTMLElement[]) {}
    get length() { return this.nodes.length; }
    get() { return this.nodes[0]; }
    find(selector: string) { return new RedactorDom(this.nodes.flatMap((node) => Array.from(node.querySelectorAll<HTMLElement>(selector)))); }
    html(value?: string) {
        if (value === undefined) return this.get()?.innerHTML;
        this.nodes.forEach((node) => { node.innerHTML = value; });
        return this;
    }
}
const wrap = (html: string) => {
    const template = document.createElement('template');
    template.innerHTML = html;
    return new RedactorDom(Array.from(template.content.children) as HTMLElement[]);
};
afterEach(() => document.body.replaceChildren());

it('keeps original public sprite IDs through Redactor output and restores current CP namespaces on reload', async () => {
    let plugin: any;
    let convert: (wrapper: RedactorDom) => void;
    let unconvert: (wrapper: RedactorDom) => void;
    let saved = '';
    const editor = document.createElement('div');
    const context = {
        Redactor: { add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; } },
        $: wrap, document, console,
        Craft: { t: (_category: string, value: string) => value, IconPicker: { loadRedactorSpriteSheets: async () => ({ 'outline-sprites': 'current-namespace' }) } },
    };
    new Function('Redactor', '$', 'Craft', 'document', source)(context.Redactor, context.$, context.Craft, document);
    const app = {
        cleaner: { addConvertRules: (_name: string, handler: typeof convert) => { convert = handler; }, addUnconvertRules: (_name: string, handler: typeof unconvert) => { unconvert = handler; } },
        toolbar: { addButton: () => null }, editor: { getElement: () => new RedactorDom([editor]) }, block: { format() {} },
        api() {}, selection: { restore() {} },
        insertion: { insertNode: (node: RedactorDom) => { editor.appendChild(node.get()); } },
        broadcast: (event: string) => {
            if (event === 'hardsync') {
                const output = wrap(`<div>${editor.innerHTML}</div>`);
                unconvert(output);
                saved = output.html() as string;
            }
        },
    };
    plugin.init(app);
    plugin.start();
    const modal = document.createElement('div');
    modal.innerHTML = '<div class="ipui-icon-input-item"><div class="ipui-icon-input-svg"></div></div>';
    renderIconInto(modal.querySelector('.ipui-icon-input-svg')!, { type:'sprite',value:'heart',displayValue:'heart',spriteId:'old-namespace-heart',spriteSheet:'outline-sprites' });
    plugin.onmodal.iconPickerModal.insert.call(plugin, { $modalBody:new RedactorDom([modal]) }, null);
    expect(saved).toContain('href="#heart"');
    expect(saved).not.toContain('old-namespace');
    expect(saved).not.toContain('xlink:href');
    expect(saved).toContain('ip-sprite-sheet-outline-sprites');
    await Promise.resolve();
    expect(editor.querySelector('use')!.getAttribute('href')).toBe('#current-namespace-heart');
    editor.innerHTML = saved;
    convert!(new RedactorDom([editor]));
    expect(editor.querySelector('use')!.getAttribute('href')).toBe('#current-namespace-heart');
    app.broadcast('hardsync');
    expect(saved).toContain('href="#heart"');
    plugin.stop();
});

const startPlugin = () => {
    let plugin: any;
    const context = {
        Redactor: { add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; } },
        Craft: { t: (_category: string, value: string) => value },
    };
    new Function('Redactor', '$', 'Craft', 'document', source)(context.Redactor, wrap, context.Craft, document);
    plugin.init({ cleaner: { addConvertRules() {}, addUnconvertRules() {} }, toolbar: { addButton: () => null }, block: { format() {} }, selection: {} });
    plugin.start();

    return plugin;
};

// Mirrors Redactor's modal: the picker's section in the body, and Insert and Cancel buttons in the footer
const redactorModal = (open: boolean) => {
    const box = document.createElement('div');
    box.className = 'redactor-modal';
    box.innerHTML = '<div class="redactor-modal-body"><section id="icon-picker-modal"></section></div><footer class="redactor-modal-footer"><button>Insert</button></footer>';
    const popover = Object.assign(document.createElement('div'), { open });
    popover.className = 'ipui-icons-popover';
    const input = document.createElement('input');
    box.querySelector('section')!.append(popover, input);
    document.body.append(box);

    return { popover, input, insert: box.querySelector('button')! };
};

// Redactor closes its modal on a document keyup for Escape
const countModalEscapes = () => {
    const counter = { count: 0, stop: () => document.removeEventListener('keyup', handler) };
    const handler = (event: KeyboardEvent) => { if (event.key === 'Escape') counter.count++; };
    document.addEventListener('keyup', handler);

    return counter;
};

const pressEscape = (target: HTMLElement, popover: { open: boolean }, repeats = 0) => {
    target.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    popover.open = false;

    for (let i = 0; i < repeats; i++) {
        target.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, repeat: true }));
    }

    target.dispatchEvent(new KeyboardEvent('keyup', { key: 'Escape', bubbles: true }));
};

it('keeps the Escape that closes the picker from also closing the Redactor modal', () => {
    const plugin = startPlugin();
    const escapes = countModalEscapes();
    const modal = redactorModal(true);

    // With the picker open, Escape only closes the picker
    pressEscape(modal.input, modal.popover);
    expect(escapes.count).toBe(0);

    // With the picker already closed, Escape closes the modal as usual
    pressEscape(modal.input, modal.popover);
    expect(escapes.count).toBe(1);

    escapes.stop();
    plugin.stop();
});

it('keeps Escape from closing the modal in a second Redactor field on the page', () => {
    const plugin = startPlugin();
    const escapes = countModalEscapes();

    // Redactor keeps a closed modal in the page, so the first field's modal is still there
    redactorModal(false);
    const active = redactorModal(true);

    pressEscape(active.input, active.popover);
    expect(escapes.count).toBe(0);

    escapes.stop();
    plugin.stop();
});

it('keeps Escape from closing the modal when its Insert button has focus and the picker is open', () => {
    const plugin = startPlugin();
    const escapes = countModalEscapes();
    const modal = redactorModal(true);

    pressEscape(modal.insert, modal.popover);
    expect(escapes.count).toBe(0);

    escapes.stop();
    plugin.stop();
});

it('keeps a held Escape from closing the modal after it closes the picker', () => {
    const plugin = startPlugin();
    const escapes = countModalEscapes();
    const modal = redactorModal(true);

    pressEscape(modal.input, modal.popover, 3);
    expect(escapes.count).toBe(0);

    escapes.stop();
    plugin.stop();
});

it('marks existing inline image icons before Redactor prepares its image figures', () => {
    let plugin: any;
    new Function('Redactor', 'document', 'Craft', source)({
        add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; },
    }, document, { t: (_category: string, value: string) => value });
    let html = '<p>Left <span class="icon-picker-redactor-icon"><img src="/badge.svg"></span> right</p><img src="/ordinary.jpg">';
    let rebuilds = 0;
    const app = {
        block: { format() {} }, selection: {}, source: {
            getStartedContent: () => html,
            getElement: () => ({ val: (value: string) => { html = value; } }),
            rebuildStartedContent: () => { rebuilds++; },
        },
        cleaner: { addConvertRules() {}, addUnconvertRules() {} },
        toolbar: { addButton() {} },
    };
    plugin.init(app);
    plugin.onstart();
    plugin.onstart();
    const template = document.createElement('template');
    template.innerHTML = html;
    expect(rebuilds).toBe(1);
    expect(template.content.querySelector('p > span.non-editable > img')?.getAttribute('src')).toBe('/badge.svg');
    expect(template.content.querySelector('img[src="/ordinary.jpg"]')?.closest('.non-editable')).toBeNull();
});

it('protects the spans of icons from Redactor’s heading cleanup', () => {
    let plugin: any;
    const editor = document.createElement('div');
    const Redactor = { add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; } };
    const Craft = { t: (_category: string, value: string) => value };
    new Function('Redactor', '$', 'Craft', 'document', source)(Redactor, wrap, Craft, document);
    // Redactor keeps `non-editable` spans when it changes a block to a heading
    const format = vi.fn(() => Array.from(editor.querySelectorAll('span'), (span) => span.classList.contains('non-editable')));
    const app = {
        cleaner: { addConvertRules() {}, addUnconvertRules() {} }, toolbar: { addButton: () => null },
        editor: { getElement: () => new RedactorDom([editor]) }, block: { format }, api() {}, selection: { restore() {} },
        insertion: { insertNode: (node: RedactorDom) => { editor.appendChild(node.get()); } }, broadcast() {},
    };
    plugin.init(app);
    // Redactor can stop a plugin before it has started, when a field that's set to click to edit is made read-only
    plugin.stop();
    plugin.start();
    const modal = document.createElement('div');
    modal.innerHTML = '<div class="ipui-icon-input-item"><div class="ipui-icon-input-svg"><span class="bi bi-alarm"></span></div></div>';
    plugin.onmodal.iconPickerModal.insert.call(plugin, { $modalBody: new RedactorDom([modal]) }, null);

    // The wrapper and the icon's own span are marked the way Redactor marks the spans it loads
    expect(editor.querySelectorAll('span[data-redactor-span="true"]')).toHaveLength(2);

    expect(app.block.format()).toEqual([true, true]);
    expect(editor.querySelector('.non-editable')).toBeNull();
});

it('lets selected text that includes an icon be deleted, but not other non-editable content', () => {
    let plugin: any;
    const Redactor = { add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; } };
    new Function('Redactor', '$', 'Craft', 'document', source)(Redactor, wrap, {}, document);
    let html = 'Some <span class="icon-picker-redactor-icon non-editable"><img src="star.svg"></span> text';
    // Redactor asks this before Backspace, Delete, Enter and typing, and ignores the key when it's true
    const selection = { hasNonEditable: () => true, isCollapsed: () => false, getHtml: () => html };
    plugin.init({ selection, block: {} });

    expect(selection.hasNonEditable()).toBe(false);

    html += '<span class="non-editable">Fixed</span>';
    expect(selection.hasNonEditable()).toBe(true);
});

it('keeps an SVG icon on one line when a field is loaded, and puts back the symbol of a sprite that lost it', () => {
    let plugin: any;
    new Function('Redactor', '$', 'Craft', 'document', source)({ add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; } }, wrap, { t: (_category: string, value: string) => value }, document);
    const load = (html: string) => {
        let value = html;
        plugin.app = { source: { getStartedContent: () => value, getElement: () => ({ val: (next: string) => { value = next; } }), rebuildStartedContent() {} } };
        plugin.onstart();
        return value;
    };
    const icon = (svg: string) => `<table><tbody><tr><td>yes<span class="icon-picker-redactor-icon">${svg}</span></td></tr></tbody></table>`;
    expect(load(icon('<!--?xml version="1.0"?-->\n<svg class="ip-sprite-sheet-a ip-sprite-symbol-bell">\n  <use href="#bell"></use>\n</svg>\n'))).toBe(icon('<svg class="ip-sprite-sheet-a ip-sprite-symbol-bell"><use href="#bell"></use></svg>'));
    expect(load(icon('<svg class="ip-sprite-sheet-a ip-sprite-symbol-bell"></svg>'))).toBe(icon('<svg class="ip-sprite-sheet-a ip-sprite-symbol-bell"><use href="#bell"></use></svg>'));
    expect(load(icon('<svg><text>x<tspan>a</tspan>\n<tspan>b</tspan></text></svg>'))).toBe(icon('<svg><text>x<tspan>a</tspan> <tspan>b</tspan></text></svg>'));
    expect(load('<table><tbody><tr><td>one\ntwo</td></tr></tbody></table>')).toContain('one\ntwo');
});
