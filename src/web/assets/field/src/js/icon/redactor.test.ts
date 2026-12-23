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
// The Redactor classes that the plugin changes
const classes: Record<string, any> = { 'input.delete': class {}, 'link.component': class {} };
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
        Redactor: { classes, add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; } },
        $: wrap, document, console,
        Craft: { t: (_category: string, value: string) => value, IconPicker: { loadRedactorSpriteSheets: async () => ({ 'outline-sprites': 'current-namespace' }) } },
    };
    new Function('Redactor', '$', 'Craft', 'document', source)(context.Redactor, context.$, context.Craft, document);
    const app = {
        cleaner: { addConvertRules: (_name: string, handler: typeof convert) => { convert = handler; }, addUnconvertRules: (_name: string, handler: typeof unconvert) => { unconvert = handler; } },
        toolbar: { addButton: () => null }, editor: { getElement: () => new RedactorDom([editor]) }, block: { format() {} },
        api() {}, selection: { restore() {} },
        insertion: { insertNode: (node: RedactorDom) => [editor.appendChild(node.get())] },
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
        Redactor: { classes, add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; } },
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
        classes, add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; },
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
    const Redactor = { classes, add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; } };
    const Craft = { t: (_category: string, value: string) => value };
    new Function('Redactor', '$', 'Craft', 'document', source)(Redactor, wrap, Craft, document);
    // Redactor keeps `non-editable` spans when it changes a block to a heading
    const format = vi.fn(() => Array.from(editor.querySelectorAll('span'), (span) => span.classList.contains('non-editable')));
    const app = {
        cleaner: { addConvertRules() {}, addUnconvertRules() {} }, toolbar: { addButton: () => null },
        editor: { getElement: () => new RedactorDom([editor]) }, block: { format }, api() {}, selection: { restore() {} },
        insertion: { insertNode: (node: RedactorDom) => [editor.appendChild(node.get())] }, broadcast() {},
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
    const Redactor = { classes, add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; } };
    new Function('Redactor', '$', 'Craft', 'document', source)(Redactor, wrap, {}, document);
    let html = 'Some <span class="icon-picker-redactor-icon non-editable"><img src="star.svg"></span> text';
    // Redactor asks this before Backspace, Delete, Enter and typing, and ignores the key when it's true
    const selection = { hasNonEditable: () => true, isCollapsed: () => false, getHtml: () => html };
    plugin.init({ selection, block: { format() {} }, cleaner: { addConvertRules() {}, addUnconvertRules() {} } });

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

it('keeps icons as single objects in the editor, and saves nothing extra', () => {
    let plugin: any;
    const rules: Record<string, (wrapper: RedactorDom) => void> = {};
    const setText = vi.fn();
    classes['link.component'] = class { constructor(private node: HTMLElement) {} get() { return this.node; } text() { return this.node.textContent; } };
    classes['link.component'].prototype._set_text = setText;
    const Redactor = { classes, dom: (node: HTMLElement) => ({ closest: (selector: string) => ({ get: () => node.closest(selector) }) }), add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; } };
    new Function('Redactor', '$', 'Craft', 'document', source)(Redactor, wrap, {}, document);
    plugin.init({
        selection: {}, block: { format() {} },
        cleaner: { addConvertRules: (_name: string, rule: typeof rules.convert) => { rules.convert = rule; }, addUnconvertRules: (_name: string, rule: typeof rules.unconvert) => { rules.unconvert = rule; } },
    });
    const editor = document.createElement('div');
    const icon = '<span class="icon-picker-redactor-icon"><span class="bi bi-alarm"></span></span>';
    const withText = icon.replace('</span></span>', ' on weekdays</span></span>');
    editor.innerHTML = `<p>${icon}</p><p><a href="#">${icon}</a></p><p>${withText}</p>`;
    const saved = editor.innerHTML;
    rules.convert!(new RedactorDom([editor]));

    const [alone, linked, text] = editor.querySelectorAll('.icon-picker-redactor-icon');
    // It isn't empty, so Redactor doesn't remove it, and the caret has somewhere to go on both sides
    expect(alone!.getAttribute('contenteditable')).toBe('false');
    expect(alone!.textContent).toBe('\u2060');
    expect([alone!.previousSibling?.textContent, alone!.nextSibling?.textContent]).toEqual(['\uFEFF', '\uFEFF']);
    expect(linked!.nextSibling).toBeNull();
    expect(linked!.parentElement!.nextSibling?.textContent).toBe('\uFEFF');
    expect(text!.hasAttribute('contenteditable')).toBe(false);

    // Changing only a link's address keeps the icon in it
    const link = new classes['link.component'](editor.querySelector('a'));
    link._set_text('\u2060');
    expect(setText).not.toHaveBeenCalled();
    link._set_text('Call us');
    expect(setText).toHaveBeenCalledWith('Call us');

    // The caret goes to the end of an icon that's clicked, but can stay in text that was saved inside one
    document.body.append(editor);
    editor.className = 'redactor-in';
    const click = (node: Node) => {
        window.getSelection()!.setBaseAndExtent(node, 0, node, 0);
        plugin.onclick();
        return window.getSelection()!.focusNode;
    };
    expect(alone!.contains(click(alone!.firstChild!))).toBe(false);
    expect(text!.contains(click(text!.firstChild!.firstChild!))).toBe(true);
    editor.remove();

    // Backspace works beside an SVG icon, but not beside other content that can't be edited
    const input = new classes['input.delete']();
    expect(input._isNonEditable(wrap('<span class="icon-picker-redactor-icon non-editable"></span>').get())).toBe(false);
    expect(input._isNonEditable(wrap('<span class="non-editable"></span>').get())).toBe(true);

    // Redactor takes out U+FEFF itself. Some edits leave the other character behind without its icon.
    editor.className = '';
    editor.append('\u2060');
    rules.unconvert!(new RedactorDom([editor]));
    expect(editor.innerHTML.replace(/\uFEFF/g, '').replace(' class=""', '')).toBe(saved);
});

it('loads previews for saved icons that need their set’s files', () => {
    let plugin: any;
    let loads = 0;
    const Craft = { IconPicker: { loadRedactorSpriteSheets: () => { loads++; return new Promise(() => {}); } } };
    new Function('Redactor', '$', 'Craft', 'document', source)({ add: (_kind: string, _name: string, definition: unknown) => { plugin = definition; } }, wrap, Craft, document);
    const open = (icon: string) => {
        plugin.app = { editor: { getElement: () => wrap(`<div><span class="icon-picker-redactor-icon">${icon}</span></div>`) } };
        plugin.onstarted();
    };
    open('<img src="/badge.svg">');
    expect(loads).toBe(0);
    open('<span class="bi bi-alarm"></span>');
    expect(loads).toBe(1);
});
