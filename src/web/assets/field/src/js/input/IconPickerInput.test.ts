// @vitest-environment happy-dom
import { afterEach, beforeEach, expect, it, vi } from 'vitest';

vi.mock('@lit-labs/virtualizer', () => ({}));
vi.mock('../icon/loadResources.js', async (importActual) => ({
    ...await importActual<typeof import('../icon/loadResources.js')>(),
    loadFonts: vi.fn(), loadSpriteSheets: vi.fn(), loadScripts: vi.fn().mockResolvedValue(undefined),
}));

import { loadFonts, loadScripts, loadSpriteSheets } from '../icon/loadResources.js';
import { render, type TemplateResult } from 'lit';
import { IconPickerInput } from './IconPickerInput.js';

const mount = (value = {}, displaySettings = {}, extraSettings = {}) => {
    const root = document.createElement('div');
    root.dataset.value = JSON.stringify(value);
    root.dataset.settings = JSON.stringify({
        name: 'icon',
        settings: displaySettings,
        fieldId: 1,
        context: 'signed-context',
        elementType: 'verbb\\vizy\\elements\\Block',
        elementId: 2,
        siteId: 3,
        ...extraSettings,
    });
    document.body.append(root);
    const picker = new IconPickerInput(root);
    picker.init();
    return { root, picker };
};

beforeEach(() => {
    vi.stubGlobal('Craft', {
        randomString: () => 'test',
        t: (_category: string, text: string, params: Record<string, string> = {}) => (
            text.replace(/\{(\w+)\}/g, (_match, key: string) => params[key] ?? '')
        ),
        sendActionRequest: vi.fn(),
    });
});
afterEach(() => {
    document.body.replaceChildren();
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
    [loadFonts, loadSpriteSheets, loadScripts].forEach((loader) => vi.mocked(loader).mockReset().mockResolvedValue(undefined));
});

it('sends the signed element type with the nested input identity', async () => {
    const { picker } = mount();
    vi.mocked(Craft.sendActionRequest).mockResolvedValue({ data: { icons: [] } });

    await (picker as unknown as { fetchIcons(): Promise<void> }).fetchIcons();

    expect(Craft.sendActionRequest).toHaveBeenCalledWith('POST', 'icon-picker/icons/icons-for-field', {
        data: {
            fieldId: 1,
            context: 'signed-context',
            elementType: 'verbb\\vizy\\elements\\Block',
            elementId: 2,
            siteId: 3,
        },
    });
    picker.destroy();
});

it('keeps an actionable error visible after a failed catalog request', async () => {
    const { root, picker } = mount();
    vi.mocked(Craft.sendActionRequest).mockRejectedValue(new Error('Offline'));
    vi.spyOn(console, 'error').mockImplementation(() => {});
    // Exercise the request outcome directly, without a custom-element animation clock.
    await (picker as unknown as { fetchIcons(): Promise<void> }).fetchIcons();
    expect(root.querySelector('.ipui-icons-status')?.textContent).toContain('Request failed.');
    expect(root.querySelector('.ipui-icons-status button')?.textContent).toBe('Retry');
    picker.destroy();
});

it('keeps catalog results when an earlier resource preload finishes afterwards', async () => {
    const { picker } = mount();
    let finishPreload!: (value: { data: unknown }) => void;
    const request = vi.mocked(Craft.sendActionRequest);
    request.mockImplementationOnce(() => new Promise((resolve) => { finishPreload = resolve; }));
    request.mockResolvedValueOnce({ data: {
        icons: [{ type: 'css', value: 'known', iconSetHandle: 'custom', browsePath: 'brands' }],
        iconSets: { custom: { id: 'custom-uid', label: 'Custom' } },
        showSetHeadings: true,
    } });
    const state = picker as unknown as {
        fetchIcons(options?: { preload: boolean }): Promise<void>;
        icons: unknown[];
        refreshPane(): void;
    };
    // Layout is independently verified in the real Craft browser.
    vi.spyOn(state, 'refreshPane').mockImplementation(() => {});
    const pending = state.fetchIcons({ preload: true });
    await vi.waitFor(() => expect(request).toHaveBeenCalledTimes(1));
    await state.fetchIcons();
    finishPreload({ data: { inputs: [{ icons: [], fonts: [], iconSets: {}, showSetHeadings: false }] } });
    await pending;
    expect(state.icons).toEqual([{
        type: 'css', value: 'known', iconSetHandle: 'custom', browsePath: 'brands',
        browseGroup: { id: 'custom-uid', label: 'Custom', path: 'brands' },
    }]);
    picker.destroy();
});

it('asks for the resources of inputs that mount together in one request', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => {});
    const fonts = [{ type: 'remote', name: 'Brand', url: '/brand.css', iconSetHandle: 'brand', iconSetName: 'Brand' }];
    vi.mocked(Craft.sendActionRequest).mockResolvedValue({ data: { inputs: [{ fonts, cssAttribute: 'data-icon' }, null] } });

    const value = { type: 'css', value: 'bell' };
    const mounted = [mount(value, {}, { loadResources: true }), mount(value, {}, { loadResources: true, elementId: 4 })];
    await vi.waitFor(() => expect(loadFonts).toHaveBeenCalledTimes(1));

    expect(Craft.sendActionRequest).toHaveBeenCalledTimes(1);
    expect(Craft.sendActionRequest).toHaveBeenCalledWith('POST', 'icon-picker/icons/resources-for-inputs', {
        data: { inputs: [expect.objectContaining({ fieldId: 1, elementId: 2 }), expect.objectContaining({ fieldId: 1, elementId: 4 })] },
    });

    // An input the server refuses still shows its label, and doesn't hold up the other one
    await vi.waitFor(() => mounted.forEach(({ picker }) => {
        expect((picker as unknown as { isPreloadFetching: boolean }).isPreloadFetching).toBe(false);
    }));
    mounted.forEach(({ picker }) => picker.destroy());
});

it('searches an icon name as well as its additional metadata keywords', () => {
    const { picker } = mount();
    const state = picker as unknown as { icons: unknown[]; search: string; readonly iconsFiltered: unknown[] };
    const icon = { type: 'svg', value: '/alarm-clock.svg', label: 'alarm-clock', keywords: 'time wake' };
    state.icons = [icon];
    state.search = 'ALARM CLOCK';
    expect(state.iconsFiltered).toEqual([icon]);
    state.search = 'alarm-clock';
    expect(state.iconsFiltered).toEqual([icon]);
    state.search = 'wake';
    expect(state.iconsFiltered).toEqual([icon]);
    picker.destroy();
});

it.each([
    ['signal-5g', 'signal 5g'],
    ['3d_cube', '3d cube'],
    ['signal-5g', 'signal 5 g'],
    ['signal-5g', 'signal-5g'],
    ['way-down', '  way down '],
    ['año', 'año'],
    ['año', 'ano'],
    ['über-uns', 'über uns'],
    ['über-uns', 'uber uns'],
    ['größe', 'grosse'],
])('finds %s when searching for "%s"', (label, search) => {
    const { picker } = mount();
    const state = picker as unknown as { icons: unknown[]; search: string; readonly iconsFiltered: unknown[] };
    const icon = { type: 'svg', value: `/${label}.svg`, label };
    state.icons = [icon, { type: 'svg', value: '/star.svg', label: 'star' }];
    state.search = search;
    expect(state.iconsFiltered).toEqual([icon]);
    picker.destroy();
});

it('doesn’t match a search across the two forms of an icon’s name', () => {
    const { picker } = mount();
    const state = picker as unknown as { icons: unknown[]; search: string; readonly iconsFiltered: unknown[] };
    state.icons = [{ type: 'svg', value: '/database-heart.svg', label: 'database-heart' }];
    state.search = 'heart d';
    expect(state.iconsFiltered).toEqual([]);
    picker.destroy();
});

const threeSets = {
    icons: [
        { type: 'svg', value: '/star.svg', label: 'star', iconSetHandle: 'local' },
        { type: 'css', value: 'bi bi-alarm', label: 'alarm', iconSetHandle: 'bootstrap' },
        { type: 'css', value: 'ph ph-acorn', label: 'acorn', iconSetHandle: 'phosphor' },
    ],
    iconSets: {
        local: { id: 'local', label: 'Local' },
        bootstrap: { id: 'bootstrap', label: 'Bootstrap Icons' },
        phosphor: { id: 'phosphor', label: 'Phosphor' },
    },
    fonts: [
        { name: 'bootstrap', type: 'remote', url: 'https://cdn.test/bootstrap.css', iconSetHandle: 'bootstrap', iconSetName: 'Bootstrap Icons' },
        { name: 'phosphor', type: 'remote', url: 'https://cdn.test/phosphor.css', iconSetHandle: 'phosphor', iconSetName: 'Phosphor' },
    ],
};
const failFor = (loader: unknown, name: string) => vi.mocked(loader as typeof loadFonts).mockImplementation((resources) => (
    resources?.some((resource) => resource.name === name) ? Promise.reject(new Error('Resource unavailable')) : Promise.resolve()
));
type LoadState = { fetchIcons(): Promise<void>; iconsFiltered: { value: string }[]; search: string; refreshPane(): void; syncVirtualizerLayout(): void };

it('keeps the icons of other sets when one set’s stylesheet can’t load', async () => {
    const { root, picker } = mount();
    vi.mocked(Craft.sendActionRequest).mockResolvedValue({ data: threeSets });
    failFor(loadFonts, 'bootstrap');
    vi.spyOn(console, 'error').mockImplementation(() => {});
    const state = picker as unknown as LoadState;
    await state.fetchIcons();

    const notice = root.querySelector<HTMLElement>('.ipui-icons-notice')!;
    expect(state.iconsFiltered.map((icon) => icon.value)).toEqual(['/star.svg', 'ph ph-acorn']);
    expect(root.querySelector<HTMLElement>('.ipui-icons-status')!.hidden).toBe(true);
    expect(notice.hidden).toBe(false);
    expect(notice.textContent).toContain('Couldn’t load icons from Bootstrap Icons.');

    // Searching for one of the missing icons still says why it isn't there.
    state.search = 'alarm';
    state.refreshPane();
    expect(root.querySelector('.ipui-icons-status')?.textContent).toBe('No icons match your query.');
    expect(notice.hidden).toBe(false);

    state.search = '';
    vi.mocked(loadFonts).mockResolvedValue(undefined);
    notice.querySelector('button')!.click();
    await vi.waitFor(() => expect(state.iconsFiltered).toHaveLength(3));
    expect(notice.hidden).toBe(true);
    picker.destroy();
});

it('keeps the icons of other sets when the server couldn’t load one', async () => {
    const { root, picker } = mount();
    const { bootstrap, ...iconSets } = threeSets.iconSets;
    vi.mocked(Craft.sendActionRequest).mockResolvedValue({ data: {
        icons: threeSets.icons.filter((icon) => icon.iconSetHandle !== 'bootstrap'),
        iconSets,
        failedIconSets: [{ handle: 'bootstrap', name: bootstrap.label }],
    } });
    const state = picker as unknown as LoadState;
    await state.fetchIcons();

    const notice = root.querySelector<HTMLElement>('.ipui-icons-notice')!;
    expect(state.iconsFiltered.map((icon) => icon.value)).toEqual(['/star.svg', 'ph ph-acorn']);
    expect(notice.textContent).toContain('Couldn’t load icons from Bootstrap Icons.');

    vi.mocked(Craft.sendActionRequest).mockResolvedValue({ data: { ...threeSets, fonts: [], failedIconSets: [] } });
    notice.querySelector('button')!.click();
    await vi.waitFor(() => expect(state.iconsFiltered).toHaveLength(3));
    expect(notice.hidden).toBe(true);
    picker.destroy();
});

it.each([['stylesheet', 'fonts', loadFonts], ['spritesheet', 'spriteSheets', loadSpriteSheets], ['script', 'scripts', loadScripts]] as const)('names the only set and shows Retry when its %s fails, and recovers on the next request', async (_name, key, loader) => {
    const { root, picker } = mount();
    vi.mocked(Craft.sendActionRequest).mockResolvedValue({ data: {
        icons: [{ type: 'css', value: 'bi bi-alarm', iconSetHandle: 'bootstrap' }],
        iconSets: { bootstrap: { id: 'bootstrap', label: 'Bootstrap Icons' } },
        [key]: [{ name: 'bootstrap', type: 'remote', url: 'https://cdn.test/icons', iconSetHandle: 'bootstrap', iconSetName: 'Bootstrap Icons' }],
    } });
    failFor(loader, 'bootstrap');
    vi.spyOn(console, 'error').mockImplementation(() => {});
    const state = picker as unknown as LoadState;
    await state.fetchIcons();
    expect(root.querySelector('.ipui-icons-status')?.textContent).toContain('Couldn’t load icons from Bootstrap Icons.');
    expect(root.querySelector('.ipui-icons-status button')?.textContent).toBe('Retry');
    expect(root.querySelector<HTMLElement>('.ipui-icons-notice')!.hidden).toBe(true);
    vi.mocked(loader as typeof loadFonts).mockResolvedValue(undefined);
    await state.fetchIcons();
    expect(root.querySelector<HTMLElement>('.ipui-icons-status')!.hidden).toBe(true);
    expect(state.iconsFiltered).toHaveLength(1);
    picker.destroy();
});

it.each(['Enter', ' '])('preserves native Clear activation for %s without opening the picker', (key) => {
    const { root, picker } = mount({ type: 'css', value: 'bi bi-alarm', displayValue: 'bi bi-alarm', label: 'Alarm' });
    const clear = root.querySelector<HTMLButtonElement>('.ipui-icon-input-clear')!;
    const keydown = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true });
    clear.dispatchEvent(keydown);
    expect(keydown.defaultPrevented).toBe(false);
    expect(root.querySelector('.ipui-icon-input')?.classList.contains('is-open')).toBe(false);
    // happy-dom does not synthesize keyboard clicks; the real browser covers activation.
    clear.click();
    expect(root.querySelector<HTMLInputElement>('input[data-icon-picker-key="value"]')?.value).toBe('');
    expect(clear.isConnected).toBe(false);
    picker.destroy();
});

it('removes cleared icon markup consumed by the Redactor insertion dialog', () => {
    const { root, picker } = mount({ type: 'css', value: 'bi bi-alarm', displayValue: 'bi bi-alarm', label: 'Alarm' });
    const preview = root.querySelector('.ipui-icon-input-svg')!;
    expect(preview.innerHTML).toContain('bi-alarm');
    root.querySelector<HTMLButtonElement>('.ipui-icon-input-clear')!.click();
    expect(preview.innerHTML).toBe('');
    picker.destroy();
});

it('submits stable source identity and clears it with the selection', () => {
    const uid = 'a8887078-8df1-442a-909c-43ed16d293f5';
    const { root, picker } = mount({ type: 'css', value: 'bi bi-alarm', iconSetHandle: 'icons', iconSetUid: uid });
    const input = root.querySelector<HTMLInputElement>('input[data-icon-picker-key="iconSetUid"]')!;
    expect(input.value).toBe(uid);
    root.querySelector<HTMLButtonElement>('.ipui-icon-input-clear')!.click();
    expect(input.value).toBe('');
    picker.destroy();
});

it('keeps browsing groups out of submitted values', () => {
    const { root, picker } = mount();
    const state = picker as unknown as { select(icon: unknown): void };
    state.select({ value: '/social/star.svg', type: 'svg', iconSetUid: 'set-uid', browsePath: 'social', browseGroup: { id: 'set-uid', label: 'Custom', path: 'social' } });
    expect(root.querySelector<HTMLInputElement>('input[data-icon-picker-key="value"]')?.value).toBe('/social/star.svg');
    expect(root.querySelector<HTMLInputElement>('input[data-icon-picker-key="iconSetUid"]')?.value).toBe('set-uid');
    expect([...root.querySelectorAll('input[type="hidden"]')].some((input) => input.getAttribute('name')?.includes('browse'))).toBe(false);
    picker.destroy();
});

it.each(['hidden', 'tooltip', 'below'] as const)('renders accessible names in %s label mode', (labelDisplay) => {
    const { picker } = mount({}, { labelDisplay });
    const state = picker as unknown as { renderGridItem(item: unknown, index: number): TemplateResult };
    const host = document.createElement('div');
    document.body.append(host);
    render(state.renderGridItem({ type: 'css', value: 'heart', label: 'heart' }, 0), host);
    const button = host.querySelector('button')!;
    expect(button.getAttribute('aria-label')).toBe('Heart');
    expect(host.querySelector('pk-tooltip') !== null).toBe(labelDisplay === 'tooltip');
    expect(host.querySelector('.ipui-icon-label') !== null).toBe(labelDisplay === 'below');
    expect(button.hasAttribute('title')).toBe(labelDisplay === 'below');
    picker.destroy();
});

it('ignores nested tooltip lifecycle events without clearing the picker search', () => {
    const { root, picker } = mount();
    const state = picker as unknown as { open: boolean; search: string };
    state.open = true;
    state.search = 'heart';
    const tooltip = document.createElement('pk-tooltip');
    root.querySelector('pk-popover')!.append(tooltip);
    for (const type of ['pk-hide', 'pk-after-hide', 'pk-after-show']) {
        tooltip.dispatchEvent(new CustomEvent(type, { bubbles: true }));
        expect(state.open).toBe(true);
        expect(state.search).toBe('heart');
    }
    picker.destroy();
});

it('explains an empty catalog and links admins to Icon Sets', async () => {
    const { root, picker } = mount({}, {}, { iconSetsUrl: 'https://example.test/admin/icon-picker/settings/icon-sets' });
    vi.mocked(Craft.sendActionRequest).mockResolvedValue({ data: { icons: [], iconSets: { root: { id: 'root-uid', label: 'Root' } } } });
    await (picker as unknown as { fetchIcons(): Promise<void> }).fetchIcons();
    const panel = root.querySelector('.ipui-icons-status pk-state-panel')!;
    expect(panel.getAttribute('heading')).toBe('No icons available');
    expect(panel.textContent).toContain('This field’s icon sets don’t have any icons yet.');
    expect(panel.textContent).not.toContain('Ask an admin');
    const link = panel.querySelector<HTMLAnchorElement>('a[slot="actions"]')!;
    expect(link.textContent).toBe('Manage icon sets');
    expect(link.getAttribute('href')).toBe('https://example.test/admin/icon-picker/settings/icon-sets');
    picker.destroy();
});

it('asks people who can’t manage icon sets to contact an admin', async () => {
    const { root, picker } = mount();
    vi.mocked(Craft.sendActionRequest).mockResolvedValue({ data: { icons: [], iconSets: [] } });
    const state = picker as unknown as { fetchIcons(): Promise<void>; search: string; refreshPane(): void };
    await state.fetchIcons();
    // Typing can't help an empty catalog, so the panel stays.
    state.search = 'star';
    state.refreshPane();
    const panel = root.querySelector('.ipui-icons-status pk-state-panel')!;
    expect(panel.textContent).toBe('This field doesn’t have any icon sets yet. Ask an admin to add some.');
    expect(panel.querySelector('a')).toBeNull();
    picker.destroy();
});

it('keeps the no-match message for searches of a populated catalog', () => {
    const { root, picker } = mount();
    const state = picker as unknown as { icons: unknown[]; search: string; refreshPane(): void };
    state.icons = [{ type: 'css', value: 'bi bi-alarm', label: 'Alarm' }];
    state.search = 'zzz';
    state.refreshPane();
    expect(root.querySelector('.ipui-icons-status')?.textContent).toBe('No icons match your query.');
    expect(root.querySelector('.ipui-icons-status pk-state-panel')).toBeNull();
    picker.destroy();
});

type GridState = {
    icons: unknown[];
    catalogLoaded: boolean;
    open: boolean;
    search: string;
    activeGridIndex: number;
    virtualizer: HTMLElement & { scrollToIndex: ReturnType<typeof vi.fn> };
    refreshPane(): void;
    focusGridIndex(index: number): void;
};

it('shows new results from the top, and keeps its place when only the size changes', async () => {
    const { picker } = mount();
    const state = picker as unknown as GridState;
    state.icons = Array.from({ length: 40 }, (_item, index) => ({ type: 'svg', value: `/arrow-${index}.svg`, label: `arrow ${index}` }));
    state.catalogLoaded = true;
    state.open = true;
    state.refreshPane();
    const grid = state.virtualizer;
    grid.scrollToIndex = vi.fn();

    grid.scrollTop = 500;
    state.refreshPane();
    expect(grid.scrollTop).toBe(500);

    state.search = 'arrow';
    state.refreshPane();
    expect(grid.scrollTop).toBe(0);

    // Safari needs the position set directly to get back to the first row
    grid.scrollTop = 500;
    state.focusGridIndex(0);
    expect(grid.scrollTop).toBe(0);

    // The browser restores a hidden grid's position, so a search cleared by closing goes to the top on the next open
    const popover = grid.closest('pk-popover')!;
    for (const [search, position] of [['arrow', 0], ['', 500]] as const) {
        state.search = search;
        popover.dispatchEvent(new Event('pk-after-hide'));
        await new Promise((resolve) => setTimeout(resolve, 100));
        grid.scrollTop = 500;
        popover.dispatchEvent(new Event('pk-show'));
        await new Promise((resolve) => requestAnimationFrame(resolve));
        expect(grid.scrollTop).toBe(position);
    }
    picker.destroy();
});

it('keeps data-value in step with the selection, so a picker mounted from copied HTML starts from it', () => {
    const { root, picker } = mount({ type: 'svg', value: '/brand/a.svg', url: '/icons/brand/a.svg' });
    const state = picker as unknown as { select(icon: unknown): void; clear(): void };
    state.select({ value: '/brand/b.svg', type: 'svg', url: '/icons/brand/b.svg', browsePath: 'brand', browseGroup: { id: 'set', label: 'Brand', path: 'brand' } });

    // Vizy and Hyper rebuild a moved field from its HTML, which creates a new root and a new picker
    const copy = document.createElement('div');
    copy.innerHTML = root.outerHTML;
    const copiedRoot = copy.firstElementChild as HTMLElement;
    document.body.append(copiedRoot);
    const remounted = new IconPickerInput(copiedRoot);
    remounted.init();

    expect(copiedRoot.querySelector<HTMLInputElement>('input[data-icon-picker-key="value"]')?.value).toBe('/brand/b.svg');
    expect(JSON.parse(copiedRoot.getAttribute('data-value')!)).toEqual({ value: '/brand/b.svg', type: 'svg', url: '/icons/brand/b.svg' });

    state.clear();
    expect(JSON.parse(root.getAttribute('data-value')!)).toEqual({});
    picker.destroy();
    remounted.destroy();
});

it('keeps the arrow keys working when the focused icon scrolls away', () => {
    const { picker } = mount();
    const state = picker as unknown as GridState;
    state.icons = Array.from({ length: 40 }, (_item, index) => ({ type: 'svg', value: `/arrow-${index}.svg`, label: `arrow ${index}` }));
    state.catalogLoaded = true;
    state.open = true;
    state.refreshPane();
    const grid = state.virtualizer;
    grid.scrollToIndex = vi.fn();
    const icon = document.createElement('button');
    icon.className = 'ipui-icon-wrap';
    icon.dataset.gridIndex = '0';
    grid.append(icon);
    icon.focus();

    // The virtualizer sends this just before it removes the rows outside the range
    grid.dispatchEvent(Object.assign(new Event('rangeChanged'), { first: 0, last: 5 }));
    expect(document.activeElement).toBe(icon);
    grid.dispatchEvent(Object.assign(new Event('rangeChanged'), { first: 3, last: 8 }));
    icon.remove();
    expect(document.activeElement).toBe(grid);

    grid.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
    expect(state.activeGridIndex).toBe(1);
    picker.destroy();
});

it('follows the reading direction with the left and right arrow keys', () => {
    const { picker } = mount();
    const state = picker as unknown as GridState;
    state.icons = Array.from({ length: 40 }, (_item, index) => ({ type: 'svg', value: `/arrow-${index}.svg`, label: `arrow ${index}` }));
    state.catalogLoaded = true;
    state.open = true;
    state.refreshPane();
    const grid = state.virtualizer;
    grid.scrollToIndex = vi.fn();
    const press = (key: string) => {
        grid.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true }));
        return state.activeGridIndex;
    };

    expect([press('ArrowRight'), press('ArrowRight'), press('ArrowLeft')]).toEqual([1, 2, 1]);

    grid.style.direction = 'rtl';
    expect([press('ArrowLeft'), press('ArrowRight'), press('ArrowRight'), press('ArrowRight')]).toEqual([2, 1, 0, 0]);
    picker.destroy();
});

it('draws the saved icon with its own set’s attribute once its resources have loaded', async () => {
    const { root, picker } = mount();
    const state = picker as unknown as { selected: unknown; fetchIcons(options: { preload: boolean }): Promise<void> };
    state.selected = { type: 'css', value: 'logo', label: 'logo', displayValue: 'logo', iconSetHandle: 'brand', cssAttribute: 'class' };
    vi.mocked(Craft.sendActionRequest).mockResolvedValue({ data: { inputs: [{ cssAttribute: 'class', cssAttributes: { brand: 'data-brand', other: 'class' } }] } });
    await state.fetchIcons({ preload: true });
    expect(root.querySelector('.ipui-icon-input-svg')?.innerHTML).toBe('<span data-brand="logo"></span>');
    picker.destroy();
});
