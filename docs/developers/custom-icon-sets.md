# Custom Icon Sets

An icon set supplies the icons editors can choose in an Icon Picker field. Create a custom icon set when your project needs a collection that the built-in sets can’t provide, such as brand icons styled by your own stylesheet. These examples use a bootstrapped [Craft module](https://craftcms.com/docs/5.x/extend/module-guide.html) with the namespace `modules\sitemodule`.

## Create the Icon Set Class

An icon set class extends `verbb\iconpicker\base\IconSet` and adds its icons in `fetchIcons()`. This example creates `modules/sitemodule/BrandCssIconSet.php` with three CSS icons. Replace the example stylesheet URL with a stylesheet you host that defines `brand-icon` and the three `brand-icon--…` classes. Your site must load the same stylesheet to render these icons publicly.

```php
<?php
namespace modules\sitemodule;

use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\models\Icon;

use Craft;

class BrandCssIconSet extends IconSet
{
    public static function displayName(): string
    {
        return Craft::t('site', 'Brand Icons');
    }

    public function fetchIcons(): void
    {
        $icons = [
            'logo',
            'mark',
            'spark',
        ];

        foreach ($icons as $icon) {
            $this->icons[] = new Icon([
                'type' => Icon::TYPE_CSS,
                'iconSetHandle' => $this->handle,
                'value' => 'brand-icon brand-icon--' . $icon,
            ]);
        }

        // Optional: tell the CP which remote stylesheet to preview with
        $this->fonts[] = [
            'type' => 'remote',
            'name' => 'Brand Icons',
            'url' => 'https://cdn.example.com/brand-icons.css',
        ];
    }
}
```

Each icon’s `iconSetHandle` identifies the set it came from, so Icon Picker can load the set’s styles for element previews and show it alongside other sets.

## Register the Icon Set

Icon Picker finds icon sets through the `registerIconSets` event. Register your class from your module or plugin’s `init()` method.

```php
use modules\sitemodule\BrandCssIconSet;
use verbb\iconpicker\events\RegisterIconSetsEvent;
use verbb\iconpicker\services\IconSets;
use yii\base\Event;

Event::on(IconSets::class, IconSets::EVENT_REGISTER_ICON_SETS, function(RegisterIconSetsEvent $event) {
    $event->iconSets[] = BrandCssIconSet::class;
});
```

## Icons and Resources

`fetchIcons()` fills these properties, and Icon Picker caches the result unless the [`enableCache`](docs:get-started/configuration#enablecache) setting is off.

| Property | What to Add |
| --- | --- |
| `icons` | One `verbb\iconpicker\models\Icon` per selectable icon, with its `type` (`Icon::TYPE_SVG`, `TYPE_SPRITE`, `TYPE_GLYPH` or `TYPE_CSS`), `value` and `iconSetHandle`. |
| `fonts` | Stylesheets or font files the control panel loads to preview the icons, each an array with a `type` of `local` or `remote`, a `name` and a `url`. `TYPE_GLYPH` icons need [extra details](#fonts-for-glyph-icons). |
| `spriteSheets` | Spritesheets the control panel loads to preview `TYPE_SPRITE` icons. Use each sheet’s full path inside the [Icons Path](docs:get-started/configuration#iconsetspath) folder as the key and an empty array as the value. When your icons are on a [filesystem](docs:feature-tour/icon-sets#storing-icons-on-a-filesystem), use the sheet’s path relative to the icon folder as the key. |
| `scripts` | Scripts the control panel loads to preview the icons, such as a Font Awesome kit. |
| `cssAttribute` | The HTML attribute that holds a CSS icon’s value, which is `class` unless you change it. |

### Fonts for Glyph Icons

The control panel draws each `TYPE_GLYPH` icon in an element with a class made from the icon’s `iconSet`. Set `iconSet` to a name for the font, then pass the same name to `IconPickerHelper::getFontClass()` to get the class the font needs to use. The icon’s `value` is the glyph’s name and its decimal code point, separated by a colon.

For a font file, use the class as the `name` of the `local` font. This example goes inside `fetchIcons()`.

```php
use verbb\iconpicker\helpers\IconPickerHelper;
use verbb\iconpicker\models\Icon;

$this->icons[] = new Icon([
    'type' => Icon::TYPE_GLYPH,
    'iconSet' => 'brand-glyphs',
    'iconSetHandle' => $this->handle,
    'value' => 'logo:61569',
]);

$this->fonts[] = [
    'type' => 'local',
    'name' => IconPickerHelper::getFontClass('brand-glyphs'),
    'url' => 'https://cdn.example.com/brand-glyphs.woff',
];
```

When a remote stylesheet loads the font instead, add a second entry with a `type` of `proxy`. Its `id` is the class, and its `name` is the font family the stylesheet defines.

```php
$this->fonts[] = [
    'type' => 'remote',
    'name' => 'brand-glyphs',
    'url' => 'https://cdn.example.com/brand-glyphs.css',
];

$this->fonts[] = [
    'type' => 'proxy',
    'id' => IconPickerHelper::getFontClass('brand-glyphs'),
    'name' => 'Brand Glyphs',
];
```

## Test the Icon Set

Create an icon set of type **Brand Icons** under **Settings → Icon Picker → Icon Sets**, then enable it on a test Icon Picker field. Select each icon and confirm the control-panel preview appears. Save the entry and [render its CSS classes](docs:template-guides/rendering-icons#remote-css-icons) on a page that loads your brand stylesheet.

## Methods

::: reference
### `displayName()`

**Returns:** `string`

Returns the name shown when choosing the icon set type in the control panel. This is a static method.
:::

::: reference
### `fetchIcons()`

**Returns:** `void`

Adds the icon set’s icons to `icons`, and any preview resources to `fonts`, `spriteSheets` and `scripts`. Icon Picker calls it when the icons aren’t already cached.
:::

::: reference
### `hasIconDisplayValues()`

**Returns:** `bool`

Returns whether the icon set gives its icons a display value that differs from their stored value, such as inline SVG for a CSS icon. The default is `true`, which loads all the set’s icons to find a saved icon’s display value. Return `false` for a large set whose icons are shown by their CSS class alone, so previews load faster.
:::

::: reference
### `getSettingsHtml()`

**Returns:** `string|null`

Returns the settings form shown when editing an icon set of this type, or `null` when it has no settings. Add a public property for each setting so Icon Picker saves it with the icon set.
:::
