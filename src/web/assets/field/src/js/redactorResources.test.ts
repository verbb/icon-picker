// @vitest-environment happy-dom
import { expect, it, vi } from 'vitest';
vi.mock('@lit-labs/virtualizer', () => ({}));
vi.mock('@verbb/plugin-kit-web/plugin-kit', () => ({ allDefined: async () => {} }));

it('loads the fonts of icons saved in Redactor, and still returns the sprite sheets when one fails', async () => {
    const spriteSheets = [{ name: 'regular', url: '/regular.svg', namespace: 'ns' }];
    const fonts = [
        { type: 'broken', name: 'missing', get url() { throw new Error('No font'); } },
        { type: 'local', name: 'font-face-project', url: '/project.ttf' },
    ];
    const sendActionRequest = vi.fn(async () => ({ data: { spriteSheets, fonts } }));
    vi.stubGlobal('Craft', { randomString: () => 'test', t: (_: string, text: string) => text, sendActionRequest });
    vi.stubGlobal('fetch', async () => new Response('<svg><symbol id="bell"></symbol></svg>'));
    vi.spyOn(console, 'error').mockImplementation(() => {});
    await import('./icon-picker.js');

    const load = (Craft.IconPicker as any).loadRedactorSpriteSheets;
    expect(await Promise.all([load(), load()])).toEqual([{ regular: 'ns' }, { regular: 'ns' }]);
    expect(sendActionRequest).toHaveBeenCalledTimes(1);
    expect(document.head.innerHTML).toContain('/project.ttf');
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
});
