<?php

declare(strict_types=1);

use verbb\iconpicker\base\RemoteSvgIconSet;
use verbb\iconpicker\iconsets\IoniconsSvg;
use verbb\iconpicker\iconsets\TablerIcons;
use verbb\iconpicker\models\Icon;

function remoteSvgLookupSet(): TablerIcons
{
    return new class extends TablerIcons {
        public int $populateCalls = 0;

        public function populateIcons(bool $fromCache = true): void
        {
            $this->populateCalls++;

            // Stands in for a custom set whose fetchIcons() adds an icon the bundled catalog doesn't list
            $this->icons = [
                new Icon(['type' => Icon::TYPE_SVG, 'iconSet' => 'outline', 'value' => 'custom-extra']),
            ];
        }
    };
}

it('resolves bundled catalog icons without loading the whole icon set', function() {
    $set = remoteSvgLookupSet();
    $set->handle = 'tabler';

    $url = $set->resolveSvgUrl(new Icon(['type' => Icon::TYPE_SVG, 'iconSet' => 'outline', 'value' => 'arrow-left']));

    expect($url)->toEndWith('/outline/arrow-left.svg')
        ->and($set->populateCalls)->toBe(0);
});

it('still resolves icons only the set itself lists, and rejects unknown icons', function() {
    $set = remoteSvgLookupSet();
    $set->handle = 'tabler';

    $extra = new Icon(['type' => Icon::TYPE_SVG, 'iconSet' => 'outline', 'value' => 'custom-extra']);
    $unknown = new Icon(['type' => Icon::TYPE_SVG, 'iconSet' => 'outline', 'value' => 'not-an-icon']);
    $wrongVariant = new Icon(['type' => Icon::TYPE_SVG, 'iconSet' => 'filled', 'value' => 'custom-extra']);

    expect($set->resolveSvgUrl($extra))->toEndWith('/outline/custom-extra.svg')
        ->and($set->resolveSvgUrl($unknown))->toBeNull()
        ->and($set->resolveSvgUrl($wrongVariant))->toBeNull()
        ->and($set->populateCalls)->toBe(1);
});

it('picks up a rebuilt icon list for icons only the set itself lists', function() {
    $set = new class extends RemoteSvgIconSet {
        public array $names = ['first-icon'];

        public function fetchIcons(): void
        {
            parent::fetchIcons();

            foreach ($this->names as $name) {
                $this->icons[] = new Icon(['type' => Icon::TYPE_SVG, 'iconSet' => 'outline', 'value' => $name]);
            }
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
    $set->handle = 'lookupRebuild' . bin2hex(random_bytes(4));

    $first = new Icon(['type' => Icon::TYPE_SVG, 'iconSet' => 'outline', 'value' => 'first-icon']);
    $second = new Icon(['type' => Icon::TYPE_SVG, 'iconSet' => 'outline', 'value' => 'second-icon']);

    expect($set->resolveSvgUrl($first))->toBe('https://cdn.example.test/outline/first-icon.svg')
        ->and($set->resolveSvgUrl($second))->toBeNull();

    $set->names = ['second-icon'];
    $set->populateIcons(false);

    expect($set->resolveSvgUrl($first))->toBeNull()
        ->and($set->resolveSvgUrl($second))->toBe('https://cdn.example.test/outline/second-icon.svg');
});

it('loads the standalone Ionicons files, which draw without the ion-icon component', function() {
    $set = new IoniconsSvg(['handle' => 'ionicons']);
    $icon = new Icon(['type' => Icon::TYPE_SVG, 'iconSet' => 'outline', 'value' => 'alarm-outline']);

    expect($set->resolveSvgUrl($icon))->toBe('https://cdn.jsdelivr.net/npm/ionicons@8.1.0/dist/svg/alarm-outline.svg');
});
