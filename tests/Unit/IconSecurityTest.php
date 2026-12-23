<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\RemoteSvgIconSet;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\helpers\IconPickerHelper;
use verbb\iconpicker\models\Icon;
use verbb\iconpicker\variables\IconPickerVariable;

describe('Icon normalize security', function() {
    it('strips forged displayValue from field POST', function() {
        $field = (new ReflectionClass(IconPickerField::class))->newInstanceWithoutConstructor();
        $icon = $field->normalizeValue([
            'type' => 'css',
            'value' => 'heart',
            'displayValue' => '<svg><title>forged</title></svg>',
        ]);

        expect($icon->getDisplayValue())->not->toBe('<svg><title>forged</title></svg>');
    });

    it('keeps only stored icon properties from field POST', function() {
        $field = (new ReflectionClass(IconPickerField::class))->newInstanceWithoutConstructor();
        $stored = [
            'value' => 'heart',
            'iconSet' => 'demo-css',
            'iconSetHandle' => 'demoCss',
            'iconSetUid' => 'uid-1',
            'type' => Icon::TYPE_CSS,
            'label' => 'Heart',
            'keywords' => 'love',
        ];

        $icon = $field->normalizeValue($stored + [
            'as extra' => yii\base\Behavior::class,
            'on init' => static fn() => null,
            'scenario' => 'other',
            'unknown' => 'ignored',
        ]);

        expect($icon->value)->toBe('heart')
            ->and($icon->iconSetUid)->toBe('uid-1')
            ->and($icon->label)->toBe('Heart')
            ->and($icon->getBehavior('extra'))->toBeNull()
            ->and($icon->hasEventHandlers(Icon::EVENT_INIT))->toBeFalse()
            ->and($icon->getScenario())->toBe(Icon::SCENARIO_DEFAULT);

        expect($field->normalizeValue(json_encode($stored))->iconSetHandle)->toBe('demoCss');
    });

    it('emits semicolon-terminated glyph entities without HTML-encoding them in CP preview', function() {
        $field = (new ReflectionClass(IconPickerField::class))->newInstanceWithoutConstructor();
        $icon = $field->normalizeValue([
            'type' => Icon::TYPE_GLYPH,
            'iconSet' => 'demo-font',
            'value' => 'stack-overflow:61804',
        ]);

        expect($icon->value)->toBe('stack-overflow:61804');
        expect($icon->getGlyph())->toBe('&#xf16c;');
        expect($icon->getDisplayValue())->toBe('&#xf16c;');

        $method = new ReflectionMethod($field, '_renderIcon');
        $method->setAccessible(true);
        $rendered = (string)$method->invoke($field, $icon, 'renderedPreviewResources');

        expect($rendered)->toContain('&#xf16c;');
        expect($rendered)->not->toContain('&amp;#xf16c');
        expect($rendered)->toContain('class="ipui-font ' . $icon->jsonSerialize()['fontClass'] . '"');
    });

    it('returns glyph output only for valid Unicode code points', function(string $value) {
        $icon = new Icon([
            'type' => Icon::TYPE_GLYPH,
            'value' => $value,
        ]);

        expect($icon->getGlyph('decimal'))->toBeNull()
            ->and($icon->getGlyph('hex'))->toBeNull()
            ->and($icon->getGlyph('char'))->toBeNull()
            ->and($icon->getGlyph())->toBeNull();
    })->with([
        'missing code point' => 'missing',
        'empty code point' => 'empty:',
        'negative code point' => 'negative:-1',
        'markup suffix' => 'markup:61804;<script>',
        'surrogate' => 'surrogate:55296',
        'above Unicode range' => 'large:1114112',
    ]);

    it('keeps CSS selections as identifiers while presentation comes from the catalog', function() {
        $field = new IconPickerField();
        $valid = $field->normalizeValue(['type' => Icon::TYPE_CSS, 'value' => 'fas fa-heart']);
        $invalid = $field->normalizeValue(['type' => Icon::TYPE_CSS, 'value' => '<svg><title>preview</title></svg>']);

        expect($valid->value)->toBe('fas fa-heart')
            ->and($invalid->isEmpty())->toBeTrue()
            ->and($invalid->getDisplayValue())->toBe('');
    });

    it('clears path-traversal values for local SVG icons', function() {
        $field = (new ReflectionClass(IconPickerField::class))->newInstanceWithoutConstructor();
        $icon = $field->normalizeValue([
            'type' => 'svg',
            'value' => '../synthetic.txt',
        ]);

        expect($icon->value)->toBeEmpty();
    });

    it('clears every parent-folder segment form for local SVG icons', function(string $value) {
        $field = (new ReflectionClass(IconPickerField::class))->newInstanceWithoutConstructor();
        $icon = $field->normalizeValue(['type' => Icon::TYPE_SVG, 'value' => $value]);

        expect($icon->value)->toBeEmpty();
    })->with([
        '..',
        '/..',
        'brand/..',
        'brand/../x.svg',
        '/brand/../../x.svg',
        'brand\\..\\x.svg',
        '..\\x.svg',
        '/..hidden.svg',
        '/brand/..x.svg',
    ]);

    it('keeps SVG names that only contain consecutive dots', function(string $value) {
        $field = (new ReflectionClass(IconPickerField::class))->newInstanceWithoutConstructor();
        $icon = $field->normalizeValue(['type' => Icon::TYPE_SVG, 'value' => $value]);

        expect($icon->value)->toBe($value);
    })->with([
        '/more...svg',
        '/chevron..svg',
        '/v1..2/star.svg',
    ]);

    it('rejects null-byte paths', function() {
        $field = (new ReflectionClass(IconPickerField::class))->newInstanceWithoutConstructor();
        $icon = $field->normalizeValue([
            'type' => 'svg',
            'value' => "icons/safe.svg\0../evil.txt",
        ]);

        expect($icon->value)->toBeEmpty();
    });

    it('rejects submitted absolute and scheme-relative SVG URLs', function(string $value) {
        $field = (new ReflectionClass(IconPickerField::class))->newInstanceWithoutConstructor();
        $icon = $field->normalizeValue([
            'type' => Icon::TYPE_SVG,
            'iconSetHandle' => 'trusted-set',
            'value' => $value,
        ]);

        expect($icon->value)->toBeEmpty()
            ->and($icon->getUrl())->toBeNull();
    })->with([
        'private HTTP URL' => 'http://127.0.0.1/internal.svg',
        'HTTPS URL' => 'https://example.com/icon.svg',
        'scheme-relative URL' => '//example.com/icon.svg',
        'data URL' => 'data:image/svg+xml,<svg/>',
        'file URL' => 'file:///etc/passwd',
    ]);

    it('does not render forged displayValue markup for CSS icons', function() {
        $field = (new ReflectionClass(IconPickerField::class))->newInstanceWithoutConstructor();
        $icon = $field->normalizeValue([
            'type' => 'css',
            'value' => 'x',
            'displayValue' => '<svg><title>synthetic</title></svg>',
        ]);

        $icon->setDisplayValue('<svg><title>synthetic</title></svg>');

        $method = new ReflectionMethod($field, '_renderIcon');
        $method->setAccessible(true);
        $rendered = (string)$method->invoke($field, $icon, 'renderedPreviewResources');

        expect($rendered)->not->toContain('<svg><title>synthetic</title></svg>');
    });
});

describe('Remote SVG catalog trust', function() {
    it('derives URLs only for an exact configured catalog entry', function() {
        $iconSet = new class () extends RemoteSvgIconSet {
            public function fetchIcons(): void
            {
                $this->icons = [new Icon([
                    'type' => Icon::TYPE_SVG,
                    'iconSetHandle' => 'trusted-set',
                    'iconSet' => 'outline',
                    'value' => 'known-icon',
                ])];
            }

            protected function catalogMap(): array
            {
                return [];
            }

            protected function defaultVariant(): string
            {
                return 'outline';
            }

            protected function defaultVersion(): string
            {
                return '1.0.0';
            }

            protected function buildSvgUrl(string $iconName, string $variant): string
            {
                return "https://cdn.example.test/{$variant}/{$iconName}.svg";
            }
        };
        $iconSet->handle = 'trusted-set';

        $known = new Icon(['type' => Icon::TYPE_SVG, 'iconSet' => 'outline', 'value' => 'known-icon']);
        $unknown = new Icon(['type' => Icon::TYPE_SVG, 'iconSet' => 'outline', 'value' => '../private']);
        $wrongVariant = new Icon(['type' => Icon::TYPE_SVG, 'iconSet' => 'solid', 'value' => 'known-icon']);

        expect($iconSet->resolveSvgUrl($known))->toBe('https://cdn.example.test/outline/known-icon.svg')
            ->and($iconSet->resolveSvgUrl($unknown))->toBeNull()
            ->and($iconSet->resolveSvgUrl($wrongVariant))->toBeNull();
    });
});

describe('Sprite sheet URL fallback', function() {
    it('only treats absolute URLs that are not built on a request-derived @web as fixed', function(bool $dynamic, ?string $web, string $url, bool $expected) {
        $settings = IconPicker::$plugin->getSettings();
        $request = Craft::$app->getRequest();
        $previousUrl = $settings->iconSetsUrl;
        $previousDynamic = $request->isWebAliasSetDynamically;
        $previousWeb = Craft::getAlias('@web', false);

        try {
            $settings->iconSetsUrl = $url;
            $request->isWebAliasSetDynamically = $dynamic;
            Craft::setAlias('@web', $web);

            expect(IconPickerHelper::hasFixedIconSetsUrl())->toBe($expected);
        } finally {
            $settings->iconSetsUrl = $previousUrl;
            $request->isWebAliasSetDynamically = $previousDynamic;
            Craft::setAlias('@web', $previousWeb ?: null);
        }
    })->with([
        'configured @web' => [false, 'https://site.test', 'https://site.test/icon-picker/', true],
        'request-derived @web' => [true, 'https://other.test', 'https://other.test/icon-picker/', false],
        'separate CDN URL' => [true, 'https://other.test', 'https://cdn.example.com/icons/', true],
        'relative URL' => [false, 'https://site.test', '/icon-picker/', false],
        'non-HTTP URL' => [false, 'https://site.test', 'file:///icons/', false],
    ]);

    it('reads sheets on the site’s own host from the web root instead of requesting them', function() {
        $tmp = sys_get_temp_dir() . '/icon-picker-test-' . bin2hex(random_bytes(4));
        mkdir($tmp);
        mkdir($tmp . '/icons');
        mkdir($tmp . '/web');
        mkdir($tmp . '/web/assets');
        file_put_contents($tmp . '/web/assets/web-sprites.svg', '<svg><symbol id="web"></symbol></svg>');
        file_put_contents($tmp . '/outside.svg', '<svg><title>OUTSIDE_MARKER</title></svg>');

        $settings = IconPicker::$plugin->getSettings();
        $request = Craft::$app->getRequest();
        $previousPath = $settings->iconSetsPath;
        $previousUrl = $settings->iconSetsUrl;
        $previousDynamic = $request->isWebAliasSetDynamically;
        $previousWeb = Craft::getAlias('@web', false);
        $previousWebroot = Craft::getAlias('@webroot', false);

        // The Icons URL is this site's own fixed URL, but points at a folder other than the Icons Path. Port 9 refuses
        // connections, so a sheet can only come from disk.
        $settings->iconSetsPath = $tmp . '/icons';
        $settings->iconSetsUrl = 'http://127.0.0.1:9/assets/';
        $request->isWebAliasSetDynamically = false;
        Craft::setAlias('@web', 'http://127.0.0.1:9');
        Craft::setAlias('@webroot', $tmp . '/web');

        try {
            $variable = new IconPickerVariable();

            expect((string)$variable->spritesheet('web-sprites.svg'))->toContain('<symbol id="web">')
                ->and((string)$variable->spritesheet('web-sprites.svg?v=2'))->toContain('<symbol id="web">')
                ->and((string)$variable->spritesheet('missing-sprites.svg'))->toBe('')
                ->and(IconPickerHelper::getSpriteSheetFromUrl('http://127.0.0.1:9/../outside.svg'))->toBe('')
                ->and(IconPickerHelper::getWebrootPathForUrl('http://127.0.0.1:9/assets/a%20b.svg?v=2'))->toBe('assets/a b.svg')
                ->and(IconPickerHelper::getWebrootPathForUrl('http://127.0.0.1:8080/assets/a.svg'))->toBeNull()
                ->and(IconPickerHelper::getWebrootPathForUrl('https://cdn.example.com/assets/a.svg'))->toBeNull();

            // Files are served relative to a subfolder `@web`
            Craft::setAlias('@web', 'http://127.0.0.1:9/sub');
            expect(IconPickerHelper::getWebrootPathForUrl('http://127.0.0.1:9/sub/assets/a.svg'))->toBe('assets/a.svg');
        } finally {
            $settings->iconSetsPath = $previousPath;
            $settings->iconSetsUrl = $previousUrl;
            $request->isWebAliasSetDynamically = $previousDynamic;
            Craft::setAlias('@web', $previousWeb ?: null);
            Craft::setAlias('@webroot', $previousWebroot ?: null);
            @unlink($tmp . '/web/assets/web-sprites.svg');
            @unlink($tmp . '/outside.svg');
            @rmdir($tmp . '/web/assets');
            @rmdir($tmp . '/web');
            @rmdir($tmp . '/icons');
            @rmdir($tmp);
        }
    });
});

describe('Icon path containment', function() {
    it('refuses to read files outside the configured icon sets path', function() {
        expect(IconPicker::$plugin)->not->toBeNull();

        $tmp = sys_get_temp_dir() . '/icon-picker-test-' . bin2hex(random_bytes(4));
        mkdir($tmp);
        mkdir($tmp . '/icons');
        file_put_contents($tmp . '/synthetic.txt', 'SYNTHETIC_MARKER');
        file_put_contents($tmp . '/synthetic.svg', '<svg><title>OUTSIDE_MARKER</title></svg>');
        file_put_contents($tmp . '/icons/ok.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        mkdir($tmp . '/shared');
        file_put_contents($tmp . '/shared/linked.svg', '<svg><title>LINKED_MARKER</title></svg>');
        symlink($tmp . '/shared', $tmp . '/icons/linked');

        $settings = IconPicker::$plugin->getSettings();
        $previous = $settings->iconSetsPath;
        $settings->iconSetsPath = $tmp . '/icons';

        try {
            $field = (new ReflectionClass(IconPickerField::class))->newInstanceWithoutConstructor();
            $escaped = $field->normalizeValue(['type' => 'svg', 'value' => '../synthetic.txt']);
            expect((string)($escaped->getInline() ?? ''))->not->toContain('SYNTHETIC_MARKER');

            $ok = new Icon(['type' => 'svg', 'value' => 'ok.svg']);
            expect($ok->getPath())->toContain('ok.svg');
            expect((string)$ok->getInline())->toContain('<svg');

            $outside = new Icon(['type' => 'svg', 'value' => 'linked/../../synthetic.svg']);
            expect($outside->getPath())->toBe('')
                ->and((string)($outside->getInline() ?? ''))->not->toContain('OUTSIDE_MARKER');

            // A folder the site has symlinked into the icon root is part of it.
            $linked = new Icon(['type' => 'svg', 'value' => 'linked/linked.svg']);
            expect($linked->getPath())->toContain('linked.svg')
                ->and((string)$linked->getInline())->toContain('LINKED_MARKER');
        } finally {
            $settings->iconSetsPath = $previous;
            @unlink($tmp . '/synthetic.txt');
            @unlink($tmp . '/synthetic.svg');
            @unlink($tmp . '/icons/linked');
            @unlink($tmp . '/shared/linked.svg');
            @rmdir($tmp . '/shared');
            @unlink($tmp . '/icons/ok.svg');
            @rmdir($tmp . '/icons');
            @rmdir($tmp);
        }
    });

    it('reads sprite sheets from the icon sets path instead of over HTTP', function() {
        $tmp = sys_get_temp_dir() . '/icon-picker-test-' . bin2hex(random_bytes(4));
        mkdir($tmp);
        mkdir($tmp . '/icons');
        mkdir($tmp . '/icons/nested');
        file_put_contents($tmp . '/outside.svg', '<svg><title>LINKED_MARKER</title></svg>');
        file_put_contents($tmp . '/icons/notes.txt', 'TEXT_MARKER');
        file_put_contents($tmp . '/icons/nested/demo-sprites.svg', '<svg><symbol id="demo"></symbol></svg>');
        symlink($tmp . '/outside.svg', $tmp . '/icons/linked-sprites.svg');

        $settings = IconPicker::$plugin->getSettings();
        $previousPath = $settings->iconSetsPath;
        $previousUrl = $settings->iconSetsUrl;
        $settings->iconSetsPath = $tmp . '/icons';

        // An unreachable URL proves the sheet doesn't come from an HTTP request.
        $settings->iconSetsUrl = 'http://127.0.0.1:9/icon-picker/';

        try {
            $variable = new IconPickerVariable();

            expect((string)$variable->spritesheet('nested/demo-sprites.svg'))->toContain('<symbol id="demo">')
                ->and((string)$variable->spritesheet('/nested/demo-sprites.svg'))->toContain('<symbol id="demo">')
                ->and((string)$variable->spritesheet('../outside.svg'))->toBe('')
                ->and((string)$variable->spritesheet('linked-sprites.svg'))->toContain('LINKED_MARKER')
                ->and((string)$variable->spritesheet('notes.txt'))->toBe('')
                ->and((string)$variable->spritesheet('missing-sprites.svg'))->toBe('')
                ->and((string)$variable->spritesheet('nested/demo-sprites.svg?v=3'))->toContain('<symbol id="demo">')
                ->and((string)$variable->spritesheet('nested/demo-sprites.svg#icons'))->toContain('<symbol id="demo">');

            // Sheets elsewhere in the web root are read from disk too, but nothing outside it.
            $previousWebroot = Craft::getAlias('@webroot', false);
            Craft::setAlias('@webroot', $tmp);

            try {
                expect((string)$variable->spritesheet('../outside.svg'))->toContain('LINKED_MARKER')
                    ->and((string)$variable->spritesheet('../../outside.svg'))->toBe('');
            } finally {
                Craft::setAlias('@webroot', $previousWebroot ?: null);
            }
        } finally {
            $settings->iconSetsPath = $previousPath;
            $settings->iconSetsUrl = $previousUrl;
            @unlink($tmp . '/icons/linked-sprites.svg');
            @unlink($tmp . '/icons/nested/demo-sprites.svg');
            @unlink($tmp . '/icons/notes.txt');
            @unlink($tmp . '/outside.svg');
            @rmdir($tmp . '/icons/nested');
            @rmdir($tmp . '/icons');
            @rmdir($tmp);
        }
    });
});
