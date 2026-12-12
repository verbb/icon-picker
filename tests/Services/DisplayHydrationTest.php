<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\iconsets\Feather;
use verbb\iconpicker\iconsets\MaterialDesignIcons;
use verbb\iconpicker\models\Icon;

class DisplayHydrationCountingMdi extends MaterialDesignIcons
{
    public static int $populateCalls = 0;

    public function populateIcons(bool $fromCache = true): void
    {
        self::$populateCalls++;

        parent::populateIcons($fromCache);
    }
}

class DisplayHydrationSvgIconSet extends IconSet
{
    public function fetchIcons(): void
    {
        $icon = new Icon(['type' => Icon::TYPE_CSS, 'iconSetHandle' => $this->handle, 'value' => 'star']);
        $icon->setDisplayValue('<svg viewBox="0 0 24 24"><path d="M12 2l3 7h7l-6 5 2 8-6-4-6 4 2-8-6-5h7z"/></svg>');
        $this->icons[] = $icon;
    }
}

function hydrateIconDisplay(Icon $icon): void
{
    (new ReflectionMethod(IconPickerField::class, '_hydrateIconDisplay'))->invoke(new IconPickerField(['handle' => 'displayHydration']), $icon);
}

function withSavedIconSet(IconSet $set, Closure $test): void
{
    $sets = IconPicker::$plugin->getIconSets();
    expect($sets->saveIconSet($set))->toBeTrue();

    try {
        $test($set);
    } finally {
        if ($saved = $sets->getIconSetByHandle($set->handle)) {
            $sets->deleteIconSet($saved);
        }
    }
}

it('doesn’t load a CSS icon set whose icons only show their class', function() {
    withSavedIconSet(new DisplayHydrationCountingMdi(['name' => 'MDI', 'handle' => 'mdi' . bin2hex(random_bytes(4))]), function(IconSet $set) {
        DisplayHydrationCountingMdi::$populateCalls = 0;
        $icon = new Icon(['type' => Icon::TYPE_CSS, 'iconSetHandle' => $set->handle, 'value' => 'mdi mdi-heart']);

        hydrateIconDisplay($icon);

        expect(DisplayHydrationCountingMdi::$populateCalls)->toBe(0)
            ->and((string)$icon->getDisplayValue())->toBe('mdi mdi-heart');
    });
});

it('still fills Feather icons with their inline SVG', function() {
    withSavedIconSet(new Feather(['name' => 'Feather', 'handle' => 'feather' . bin2hex(random_bytes(4))]), function(IconSet $set) {
        $icon = new Icon(['type' => Icon::TYPE_CSS, 'iconSetHandle' => $set->handle, 'value' => 'activity']);

        hydrateIconDisplay($icon);

        expect((string)$icon->getDisplayValue())->toStartWith('<svg');
    });
});

it('still fills icons from custom sets whose icons carry their own display value', function() {
    withSavedIconSet(new DisplayHydrationSvgIconSet(['name' => 'SVG icons', 'handle' => 'svgIcons' . bin2hex(random_bytes(4))]), function(IconSet $set) {
        $icon = new Icon(['type' => Icon::TYPE_CSS, 'iconSetHandle' => $set->handle, 'value' => 'star']);

        hydrateIconDisplay($icon);

        expect((string)$icon->getDisplayValue())->toStartWith('<svg');
    });
});
