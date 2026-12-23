import '../css/icon-picker.css';

import { allDefined } from '@verbb/plugin-kit-web/plugin-kit';

import { ICON_PICKER_PK_COMPONENTS } from './iconPickerPkComponents.js';
import { loadEach, loadFonts, loadSpriteSheets } from './icon/loadResources.js';
import { IconPickerInput } from './input/IconPickerInput';

const INPUT_SELECTOR = '[data-icon-picker-auto-mount="input"], .ipui-input-component';

const mountedInputs = new WeakMap<Element, IconPickerInput>();
/** Roots seen before Plugin Kit tags are defined (slideout HTML often lands first). */
const queuedInputs = new Set<HTMLElement>();
let pkReady = false;

const mountInput = (root: Element): void => {
    if (!(root instanceof HTMLElement) || mountedInputs.has(root)) {
        return;
    }

    // Craft slideouts append field HTML, then head/body module scripts. Those modules
    // are deferred — MutationObserver can see roots before `allDefined` finishes.
    if (!pkReady) {
        queuedInputs.add(root);
        return;
    }

    try {
        const input = new IconPickerInput(root);
        input.init();
        mountedInputs.set(root, input);
        queuedInputs.delete(root);
    } catch (error) {
        console.error('[icon-picker] Failed to mount field input', error);
    }
};

const mountAll = (scope: ParentNode = document): void => {
    if (scope instanceof HTMLElement && scope.matches(INPUT_SELECTOR)) {
        mountInput(scope);
    }

    scope.querySelectorAll(INPUT_SELECTOR).forEach(mountInput);
};

const flushQueue = (): void => {
    for (const root of [...queuedInputs]) {
        if (!root.isConnected) {
            queuedInputs.delete(root);
            continue;
        }

        mountInput(root);
    }
};

const startObserver = (): void => {
    const observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            mutation.addedNodes.forEach((node) => {
                if (node.nodeType === Node.ELEMENT_NODE) {
                    mountAll(node as HTMLElement);
                }
            });
            mutation.removedNodes.forEach((node) => {
                if (!(node instanceof HTMLElement) || node.isConnected) {
                    return;
                }

                // Slideouts and nested field layouts remove whole subtrees. Release
                // window listeners and ignore pending requests owned by those inputs.
                // Some editors, such as Vizy, move a block's field DOM out and back in a
                // later microtask, so only destroy inputs still detached a task later.
                // Keeping the instance keeps a choice made since the page loaded.
                const roots = [node, ...node.querySelectorAll<HTMLElement>(INPUT_SELECTOR)];
                setTimeout(() => {
                    for (const root of roots) {
                        if (root.isConnected) {
                            continue;
                        }

                        mountedInputs.get(root)?.destroy();
                        mountedInputs.delete(root);
                        queuedInputs.delete(root);
                    }
                }, 0);
            });
        });
    });

    observer.observe(document.body, { childList: true, subtree: true });
};

/**
 * Craft CpScreenSlideout: set content HTML → appendHead/BodyHtml (modules) →
 * initUiElements → trigger('load'). Modules often run *after* that, so wrap
 * initUiElements for a second-chance mount once our bundle is alive.
 */
const hookCraftSlideoutMount = (): void => {
    if (typeof Craft === 'undefined') {
        return;
    }

    if (typeof Craft.initUiElements === 'function' && !Craft.__iconPickerInitUiWrapped) {
        Craft.__iconPickerInitUiWrapped = true;
        const original = Craft.initUiElements.bind(Craft);
        Craft.initUiElements = (element?: unknown) => {
            original(element);
            // WeakSet makes repeat scans cheap; covers slideouts + nested UI refreshes.
            mountAll();
        };
    }

    const Slideout = Craft.CpScreenSlideout;
    if (Slideout && typeof Garnish !== 'undefined' && !Craft.__iconPickerSlideoutLoadHooked) {
        Craft.__iconPickerSlideoutLoadHooked = true;
        Garnish.on?.(Slideout, 'load', () => {
            mountAll();
        });
    }
};

Craft.IconPicker = Craft.IconPicker || {};
Craft.IconPicker.mountAll = mountAll;
// Every Redactor field needs the same resources, so fields that load together share one request
let redactorResources: Promise<any> | undefined;
Craft.IconPicker.loadRedactorSpriteSheets = async (): Promise<Record<string, string>> => {
    redactorResources ??= Craft.sendActionRequest('POST', 'icon-picker/redactor/resources-for-field').finally(() => { redactorResources = undefined; });
    const response = await redactorResources;
    const sheets = response.data.spriteSheets ?? [];
    // Web font and CSS class icons need their set's files to be drawn. Sprites don't wait for those, or fail with them.
    void loadEach(response.data.fonts, loadFonts);
    await loadSpriteSheets(sheets);
    return Object.fromEntries(sheets.filter((sheet: { namespace?: string }) => sheet.namespace)
        .map((sheet: { name: string; namespace: string }) => [sheet.name, sheet.namespace]));
};
document.dispatchEvent(new CustomEvent('icon-picker-ready'));
Craft.IconPicker.startAutoMountObserver = (): void => {
    const iconPicker = Craft.IconPicker;
    if (!iconPicker || iconPicker.__autoMountObserverStarted) {
        return;
    }

    iconPicker.__autoMountObserverStarted = true;
    startObserver();
};

// Observe immediately so slideout roots arriving during `allDefined` are queued,
// not missed (observer started only after await used to drop those mutations).
Craft.IconPicker.startAutoMountObserver();
hookCraftSlideoutMount();

const bootstrap = async (): Promise<void> => {
    // Wait only for *our* tags. Default `match: pk-*` scans the whole CP for any
    // undefined pk-* (other plugins / FOUCE) and can stall mount until DevTools
    // slows the page enough for them to register — classic intermittent slideout blank.
    await allDefined({
        match: () => false,
        additionalElements: [...ICON_PICKER_PK_COMPONENTS],
    });

    pkReady = true;
    hookCraftSlideoutMount();
    flushQueue();
    mountAll();
};

void bootstrap();
