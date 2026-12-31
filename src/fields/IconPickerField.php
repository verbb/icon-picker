<?php
namespace verbb\iconpicker\fields;

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\helpers\CpInputContext;
use verbb\iconpicker\helpers\IconFilesystem;
use verbb\iconpicker\helpers\IconPickerHelper;
use verbb\iconpicker\helpers\Plugin;
use verbb\iconpicker\models\Icon;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\base\PreviewableFieldInterface;
use craft\base\ThumbableFieldInterface;
use craft\gql\GqlEntityRegistry;
use craft\gql\TypeLoader;
use craft\helpers\ArrayHelper;
use craft\helpers\Cp;
use craft\helpers\Html;
use craft\helpers\Json;
use craft\helpers\UrlHelper;
use craft\services\Gql as GqlService;
use craft\web\View;

use yii\db\Schema;

use GraphQL\Type\Definition\InterfaceType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;

class IconPickerField extends Field implements ThumbableFieldInterface, PreviewableFieldInterface
{
    // Static Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('icon-picker', 'Icon Picker');
    }

    public static function icon(): string
    {
        return '@verbb/iconpicker/icon-mask.svg';
    }

    private static function _gqlIconFields(): array
    {
        return [
            'value' => [
                'name' => 'value',
                'type' => Type::string(),
                'description' => 'The value of the icon. This will vary depending on the type of icon.',
            ],
            'iconSet' => [
                'name' => 'iconSet',
                'type' => Type::string(),
                'description' => 'The icon set this icon belongs to.',
            ],
            'label' => [
                'name' => 'label',
                'type' => Type::string(),
                'description' => 'The named representation of the icon.',
            ],
            'keywords' => [
                'name' => 'keywords',
                'type' => Type::string(),
                'description' => 'The keywords used to search for the icon by. Defaults to the `label`.',
            ],
            'type' => [
                'name' => 'type',
                'type' => Type::string(),
                'description' => 'What type of icon this is: `svg`, `sprite`, `glyph` or `css`.',
            ],
            'isEmpty' => [
                'name' => 'isEmpty',
                'type' => Type::boolean(),
                'description' => 'Returns whether or not there‘s an icon selected for this field.',
                'resolve' => function($model) {
                    return $model->isEmpty();
                },
            ],
            'url' => [
                'name' => 'url',
                'type' => Type::string(),
                'description' => 'Return the full URL to the icon.',
            ],
            'inline' => [
                'name' => 'inline',
                'type' => Type::string(),
                'description' => 'Returns the raw contents of a local SVG icon.',
                'resolve' => static function(Icon $icon): ?string {
                    // GraphQL field selection must never trigger an outbound request. Reading the site's own icon
                    // sets filesystem is allowed, and is limited to SVG files inside the icon root.
                    if ($icon->type === Icon::TYPE_SVG && IconFilesystem::isEnabled()) {
                        $contents = IconFilesystem::readSvg((string)$icon->value);

                        return $contents !== '' ? $contents : null;
                    }

                    $path = $icon->getPath();

                    if ($path === '') {
                        return null;
                    }

                    $contents = @file_get_contents($path);

                    return $contents !== false ? $contents : null;
                },
                'complexity' => static fn($childrenComplexity) => $childrenComplexity + GqlService::GRAPHQL_COMPLEXITY_CPU_HEAVY,
            ],
            'glyph' => [
                'name' => 'glyph',
                'type' => Type::string(),
                'description' => 'Returns the character representation of a font glyph.',
            ],
            'glyphName' => [
                'name' => 'glyphName',
                'type' => Type::string(),
                'description' => 'Returns the named representation of a font glyph.',
            ],
        ];
    }

    private static function _gqlIconInterface(): InterfaceType
    {
        $name = self::GQL_ICON_INTERFACE_NAME;

        $interface = GqlEntityRegistry::getEntity($name);

        if ($interface instanceof InterfaceType) {
            return $interface;
        }

        $interface = GqlEntityRegistry::createEntity($name, new InterfaceType([
            'name' => $name,
            'description' => 'Fields shared by every Icon Picker field GraphQL type so a single fragment can target `IconInterface` across field handles.',
            'fields' => static::_gqlIconFields(),
        ]));

        TypeLoader::registerType($name, static function() use ($interface) {
            return $interface;
        });

        return $interface;
    }


    // Constants
    // =========================================================================

    private const GQL_ICON_INTERFACE_NAME = 'IconInterface';


    // Properties
    // =========================================================================

    public bool $showLabels = false;
    public ?string $labelDisplay = null;
    public string $iconSize = 'default';
    /** Shown in the empty search control (e.g. “Choose an icon…”). */
    public ?string $placeholder = null;
    public mixed $iconSets = null;
    public ?string $renderId = null;

    private string $_requestController = 'icons';


    // Public Methods
    // =========================================================================

    public function __construct(array $config = [])
    {
        // Remove unused settings
        unset($config['remoteSets'], $config['columnType']);

        parent::__construct($config);
    }

    public function getPreviewHtml(mixed $value, ElementInterface $element): string
    {
        return $value ? $this->_renderIcon($value, 'renderedPreviewResources') : '';
    }

    public function getThumbHtml(mixed $value, ElementInterface $element, int $size): ?string
    {
        return $value ? $this->_renderIcon($value, 'renderedThumbResources') : '';
    }

    public function getStaticHtml(mixed $value, ElementInterface $element): string
    {
        $value = $this->normalizeValue($value, $element);

        if ($value->isEmpty()) {
            return '';
        }

        return Html::tag('div', $this->_renderIcon($value, 'renderedPreviewResources') .
            Html::tag('span', Html::encode((string)$value->getLabel())), ['class' => 'flex']);
    }

    public function getSettingsHtml(): ?string
    {
        // Keep listing the field's disabled sets, so saving the field doesn't remove them from it
        $selected = is_array($this->iconSets) ? $this->iconSets : [];
        $iconSets = array_values(array_filter(IconPicker::$plugin->getIconSets()->getAllIconSets(), function($iconSet) use ($selected) {
            return $iconSet->getEnabled() || in_array($iconSet->uid, $selected, true);
        }));

        return Craft::$app->getView()->renderTemplate('icon-picker/_field/settings', [
            'field' => $this,
            'iconSets' => $iconSets,
        ]);
    }

    /** Existing fields retain below-icon labels or hover names until explicitly changed. */
    public function getResolvedLabelDisplay(): string
    {
        return $this->labelDisplay ?? ($this->showLabels ? 'below' : 'tooltip');
    }

    public function getRedactorInputHtml(): string
    {
        $this->_requestController = 'redactor';

        try {
            return $this->getInputHtml(new Icon(), null);
        } finally {
            $this->_requestController = 'icons';
        }
    }

    public function normalizeValue(mixed $value, ?ElementInterface $element = null): Icon
    {
        if ($value instanceof Icon) {
            return $value;
        }

        if (is_string($value) && !empty($value)) {
            $value = Json::decodeIfJson($value);
        }

        if (!is_array($value)) {
            $value = [];
        }

        // Only keep the stored icon properties. Presentation markup is hydrated from the catalog after load, and any
        // other key would be applied to the model as configuration, including behaviours and event handlers.
        $value = array_intersect_key($value, array_flip(['value', 'iconSet', 'iconSetHandle', 'iconSetUid', 'type', 'label', 'keywords']));

        // Feed Me merges the icons when a Matrix block in a feed has more than one for the same field. Use the last one.
        $value = array_map(fn($property) => is_array($property) ? end($property) : $property, $value);

        // Reject path traversal / absolute escapes in the stored relative value.
        if (isset($value['value']) && is_string($value['value']) && !$this->_isSafeIconValue($value['value'], $value['type'] ?? null)) {
            $value['value'] = '';
        }

        $icon = new Icon($value);

        // Front-end output only uses the stored value, so spare site requests the cost of loading catalogs
        if ($icon->value && $icon->type !== Icon::TYPE_SVG && !$icon->iconSetUid && !Craft::$app->getRequest()->getIsSiteRequest()) {
            $this->_linkLegacyIcon($icon);
        }

        return $icon;
    }

    public function serializeValue(mixed $value, ?ElementInterface $element = null): mixed
    {
        if ($value instanceof Icon) {
            $value = $value->serializeValueForDb();
        }

        return $value;
    }

    public function isValueEmpty(mixed $value, ElementInterface $element): bool
    {
        return $value->isEmpty();
    }

    public function afterSave(bool $isNew): void
    {
        // When saving the field, fire off queue jobs to prime the icon cache
        $iconSets = IconPicker::$plugin->getIconSets()->getIconSetsForField($this);

        IconPicker::$plugin->getService()->clearAndRegenerateCache($iconSets);

        parent::afterSave($isNew);
    }

    public function getContentGqlType(): array|Type
    {
        $typeName = $this->handle . '_Icon';

        $iconType = GqlEntityRegistry::getEntity($typeName) ?: GqlEntityRegistry::createEntity($typeName, new ObjectType([
            'name' => $typeName,
            'interfaces' => [
                static::_gqlIconInterface(),
            ],
            'fields' => static::_gqlIconFields(),
        ]));

        TypeLoader::registerType($typeName, static function() use ($iconType) {
            return $iconType;
        });

        return $iconType;
    }

    // Protected Methods
    // =========================================================================

    protected function defineRules(): array
    {
        $rules = parent::defineRules();
        $rules[] = [['iconSize'], 'in', 'range' => ['small', 'default', 'large'], 'skipOnEmpty' => false];
        $rules[] = [['labelDisplay'], 'in', 'range' => ['hidden', 'tooltip', 'below']];

        return $rules;
    }

    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        if (!$value) {
            $value = new Icon();
        }

        $view = Craft::$app->getView();
        $iconPickerService = IconPicker::$plugin->getService();

        $id = $this->renderId ?? Html::id($this->handle);
        $nameSpacedId = $view->namespaceInputId($id);
        $pluginSettings = IconPicker::$plugin->getSettings();

        // Check if this is a non-SVG icon. We will need to trigger a lazy-load of any
        // spritesheets, fonts, or remote CSS, but we don't want to fire that here before load.
        // Feather-style CSS icons may already carry inline SVG in displayValue (hydrated
        // from the set cache) and need no remote resources.
        $this->_hydrateIconDisplay($value);

        $loadResources = false;

        if (
            $value->value
            && $value->type !== Icon::TYPE_SVG
            && !str_starts_with(ltrim((string)$value->getDisplayValue()), '<svg')
        ) {
            $loadResources = true;
        }

        $componentSettings = [
            'id' => $id,
            'inputId' => $nameSpacedId,
            'label' => Craft::t('site', $this->name),
            'name' => $this->handle,
            'loadResources' => $loadResources,
            'settings' => array_merge($this->settings, ['labelDisplay' => $this->getResolvedLabelDisplay()]),
            'fieldId' => $this->id,
            'requestController' => $this->_requestController,
            'context' => CpInputContext::create($this, $element),
            'elementType' => $element ? $element::class : null,
            'elementId' => $element?->id,
            'siteId' => $element?->siteId,
            // Icon Sets need admin changes, so only link people who can manage them.
            'iconSetsUrl' => $this->_canManageIconSets() ? UrlHelper::cpUrl('icon-picker/settings/icon-sets') : null,
            'itemSize' => $pluginSettings->iconItemSize,
            'itemSizeLarge' => $pluginSettings->iconItemSizeLarge,
            'itemWrapperSize' => $pluginSettings->iconItemWrapperSize,
            'itemWrapperSizeLarge' => $pluginSettings->iconItemWrapperSizeLarge,
        ];

        // Register Plugin Kit web components + Icon Picker field assets; roots are
        // mounted automatically by icon-picker.ts.
        Plugin::registerFieldAssets();

        return $view->renderTemplate('icon-picker/_field/input', [
            'id' => $id,
            'name' => $this->handle,
            'namespaceId' => $nameSpacedId,
            'value' => $value,
            'componentSettings' => Json::encode($componentSettings, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
    }


    // Private Methods
    // =========================================================================

    private function _canManageIconSets(): bool
    {
        return Craft::$app->getConfig()->getGeneral()->allowAdminChanges
            && (bool)Craft::$app->getUser()->getIsAdmin();
    }

    /**
     * Stored SVG values are either contained local paths or catalog identifiers.
     * Remote set URLs are always derived from the configured set, never submitted.
     */
    private function _isSafeIconValue(string $raw, mixed $type): bool
    {
        $raw = trim($raw);

        if ($raw === '') {
            return true;
        }

        // CSS selections are identifiers; SVG presentation comes from the catalog.
        if ($type === Icon::TYPE_CSS && (str_contains($raw, '<') || str_contains($raw, '>'))) {
            return false;
        }

        if ($type !== Icon::TYPE_SVG) {
            return !str_contains($raw, "\0");
        }

        if (preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//#i', $raw) || preg_match('#^[a-z][a-z0-9+.-]*:#i', $raw)) {
            return false;
        }

        // Reject path segments that start with `..`, so names such as `more...svg` stay selectable. URL normalising also
        // treats a segment like `..icon.svg` as a parent folder, so those are rejected too.
        if (str_contains($raw, "\0") || preg_match('#(?:^|[/\\\\])\.\.#', $raw)) {
            return false;
        }

        return true;
    }

    /**
     * Selections saved before 3.0.1 don't record their icon set, which sprite, font and CSS previews need. Until 3.1.0,
     * changing an icon set's handle also left its selections with the old one. Link one to the field's icon set whose
     * catalog has it, when exactly one does. Saving the element then stores the link.
     */
    private function _linkLegacyIcon(Icon $icon): void
    {
        $iconSetsService = IconPicker::$plugin->getIconSets();

        // A deleted icon set's selections must not move to another set that happens to have the same icon
        if ($icon->iconSetHandle && $iconSetsService->isDeletedHandle($icon->iconSetHandle)) {
            return;
        }

        // "All" means the enabled sets, as in getIconSetsForField(). Selected sets count even when disabled, since saved
        // values can predate disabling.
        if ($this->iconSets === '*') {
            $iconSets = $iconSetsService->getAllEnabledIconSets();
        } else {
            $selected = is_array($this->iconSets) ? $this->iconSets : [];
            $iconSets = array_filter($iconSetsService->getAllIconSets(), fn($iconSet) => in_array($iconSet->uid, $selected, true));
        }

        $key = $icon->type . "\0" . $icon->value;
        $matches = [];

        foreach ($iconSets as $iconSet) {
            $index = $iconSetsService->getCatalogIndex($iconSet);

            // A match can't be known to be the only one while a catalog is unavailable
            if ($index === null) {
                return;
            }

            // A stored variant or sprite sheet name must still agree with the catalog's
            $variants = $index[$key] ?? null;

            if ($variants !== null && (!$icon->iconSet || in_array($icon->iconSet, $variants, true))) {
                $matches[] = $iconSet;
            }
        }

        if (count($matches) === 1) {
            $icon->iconSetUid = $matches[0]->uid;
            $icon->iconSetHandle = $matches[0]->handle;
        }
    }

    private function _renderIcon(mixed $value, string $cacheCategory): string
    {
        $view = Craft::$app->getView();
        $settings = IconPicker::$plugin->getSettings();

        if ($value instanceof Icon) {
            $this->_hydrateIconDisplay($value);
        }

        // Check if any of the icons have additional resources to include
        // Adding the `iconSetHandle` was a recent addition, so best to check
        if ($value->iconSetHandle) {
            if (($iconSet = $value->getSourceIconSet()) && ($resources = IconPicker::$plugin->getIconSets()->loadForPreview($iconSet, 'resources', fn() => $iconSet->getResourcesForIcon($value)))) {
                $resourceKey = hash('sha256', Json::encode($resources));

                if (!in_array($resourceKey, IconPicker::$plugin->getService()->$cacheCategory, true)) {
                    IconPicker::$plugin->getService()->$cacheCategory[] = $resourceKey;

                    // Add all spritesheets to the DOM
                    foreach ($resources['spriteSheets'] as $spriteSheet) {
                        // Read the sheet from the icon sets folder, rather than over HTTP from a URL that can be derived
                        // from the request host. Neither loader throws, so an unavailable sheet can't abort an element index.
                        $spriteSheetData = IconPickerHelper::getSvgContents((string)($spriteSheet['path'] ?? ($spriteSheet['name'] ?? '') . '.svg'));

                        // Sheets that aren't in the icon sets folder are still loaded when the URL is fixed. A
                        // filesystem's URL serves the same files that were just read, so it isn't tried again.
                        if ($spriteSheetData === '' && !IconFilesystem::isEnabled()) {
                            $spriteSheetData = IconPickerHelper::getSpriteSheetFromUrl((string)($spriteSheet['url'] ?? ''));
                        }

                        if ($spriteSheetData === '') {
                            continue;
                        }

                        $sheetKey = $spriteSheet['namespace'] ?? $spriteSheet['name'];

                        if (isset($spriteSheet['namespace'])) {
                            $spriteSheetData = IconPickerHelper::namespaceSpriteSheet($spriteSheetData, $spriteSheet['namespace']);
                        }

                        $spriteSheetHtml = '<div id="icon-picker-spritesheet-' . Html::encode($sheetKey) . '" aria-hidden="true" style="position: absolute; width: 0; height: 0; overflow: hidden;">' . $spriteSheetData . '</div>';

                        $view->registerHtml($spriteSheetHtml, View::POS_BEGIN);
                    }

                    foreach ($resources['scripts'] as $script) {
                        if ($script['type'] === 'remote' && !empty($script['url'])) {
                            $view->registerJsFile($script['url'], [
                                'id' => $script['name'],
                                'onload' => $script['onload'] ?? null,
                            ], $script['name']);
                        } elseif ($script['type'] === 'local' && !empty($script['content'])) {
                            $view->registerJs($script['content'], View::POS_END, $script['name']);
                        }
                    }

                    foreach ($resources['fonts'] as $font) {
                        if ($font['type'] === 'local') {
                            $view->registerCss(<<<CSS
                                @font-face {
                                    font-family: "{$font['name']}";
                                    src: url("{$font['url']}");
                                    font-weight: normal;
                                    font-style: normal;
                                }

                                .{$font['name']} {
                                    font-family: "{$font['name']}" !important;
                                }
                            CSS);
                        } elseif ($font['type'] === 'proxy') {
                            $view->registerCss(<<<CSS
                                .{$font['id']} {
                                    font-family: "{$font['name']}" !important;
                                }
                            CSS);
                        } elseif ($font['type'] === 'remote') {
                            // Support multiple remote stylesheets
                            if (!is_array($font['url'])) {
                                $font['url'] = [$font['url']];
                            }

                            foreach ($font['url'] as $url) {
                                $view->registerCssFile($url);
                            }
                        }
                    }
                }
            }
        }

        if ($value->type === Icon::TYPE_SVG) {
            $url = $value->getUrl();

            if ($url && str_starts_with($url, 'http')) {
                $iconHtml = Html::img($url, ['alt' => '', 'loading' => 'lazy']);

                return Html::tag('div', $iconHtml, ['class' => 'cp-icon']);
            }

            // Older Craft 5 releases don't accept null here, which an icon whose file or set is gone returns
            $svg = (string)$value->displayValue;
            $iconHtml = $svg !== '' ? Cp::iconSvg($svg) : '';

            return Html::tag('div', $iconHtml, ['class' => 'cp-icon']);
        }

        if ($value->type === Icon::TYPE_SPRITE) {
            $spriteId = Html::encode($value->getCpSpriteId());

            // The sheet is added to the page outside the field, so its IDs aren't namespaced. Craft namespaces every local
            // `href` in a field's HTML, but only the `xlink:href`s whose target is in that HTML, so `href` can't be used here.
            $iconHtml = '<svg viewBox="0 0 1000 1000"><use xlink:href="#' . $spriteId . '" /></svg>';

            return Html::tag('div', $iconHtml, ['class' => 'cp-icon']);
        }

        if ($value->type === Icon::TYPE_GLYPH) {
            // Catalog glyphs are numeric HTML entities (`&#xf16c;`) — encode the class,
            // but never Html::encode the entity or the browser shows the raw `&#x…` text.
            $entity = trim((string)$value->getDisplayValue());

            if (!preg_match('/^&#(?:x[0-9a-f]+|\d+);$/i', $entity)) {
                $entity = '';
            }

            $iconHtml = '<span class="ipui-font ' . IconPickerHelper::getFontClass((string)$value->iconSet) . '">' . $entity . '</span>';

            return Html::tag('div', $iconHtml, ['class' => 'cp-icon']);
        }

        if ($value->type === Icon::TYPE_CSS) {
            $display = (string)$value->getDisplayValue();

            // Feather (and similar) may cache a full <svg> as displayValue so the CP
            // does not depend on remote feather.replace(). Only after catalog hydrate.
            if (str_starts_with(ltrim($display), '<svg') && $value->iconSetHandle) {
                $iconHtml = $display;
            } else {
                // Icon sets can keep the value in another attribute, as the field input does
                $attribute = $value->getSourceIconSet()?->cssAttribute ?? 'class';
                $attributes = [$attribute => $display];

                // css.gg icons are boxes with a fixed size, designed at 22px. Scale them to Craft's 16px icon instead of
                // letting its flexbox squash them.
                if ($attribute === 'class' && str_starts_with($display, 'gg-')) {
                    $attributes['style'] = 'flex-shrink: 0; --ggs: calc(16 / 22);';
                }

                $iconHtml = Html::tag('span', '', $attributes);
            }

            return Html::tag('div', $iconHtml, ['class' => 'cp-icon']);
        }

        return '';
    }

    /**
     * Fill `displayValue` from the icon-set cache when the element only stored the
     * compact field value (e.g. Feather name → inline SVG for the chip / thumbs).
     */
    private function _hydrateIconDisplay(Icon $value): void
    {
        if (!$value->value || !$value->iconSetHandle || $value->type !== Icon::TYPE_CSS) {
            return;
        }

        $current = ltrim((string)$value->getDisplayValue());

        // Already rich (inline SVG) or empty.
        if ($current === '' || str_starts_with($current, '<svg')) {
            return;
        }

        $iconSet = $value->getSourceIconSet();

        // Loading a set's icons rebuilds every icon model, which is slow for large sets, so skip sets whose icons only
        // show their class.
        if (!$iconSet || !$iconSet->hasIconDisplayValues()) {
            return;
        }

        IconPicker::$plugin->getIconSets()->loadForPreview($iconSet, 'icons', fn() => $iconSet->populateIcons());

        foreach ($iconSet->icons as $icon) {
            if ($icon->value !== $value->value) {
                continue;
            }

            $fromSet = (string)$icon->getDisplayValue();

            if ($fromSet !== '' && $fromSet !== (string)$value->value) {
                $value->setDisplayValue($fromSet);
            }

            return;
        }
    }
}
