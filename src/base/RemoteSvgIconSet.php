<?php
namespace verbb\iconpicker\base;

use verbb\iconpicker\models\Icon;

use Craft;
use craft\helpers\Json;

/**
 * Icon set backed by a name catalog and CDN SVG URLs (no local icon files).
 */
abstract class RemoteSvgIconSet extends IconSet
{
    // Properties
    // =========================================================================

    public ?string $cdnVersion = null;

    /** @var string[]|null */
    public ?array $variants = ['*'];

    private ?array $_catalogLookup = null;
    private ?array $_iconLookup = null;


    // Public Methods
    // =========================================================================

    public function settingsAttributes(): array
    {
        // Craft excludes properties declared on abstract base classes by default.
        return array_values(array_unique(array_merge(parent::settingsAttributes(), ['cdnVersion', 'variants'])));
    }

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('icon-picker/icon-sets/_remote-package', [
            'iconSet' => $this,
            'defaultVersion' => $this->defaultVersion(),
            'variantSettingsHtml' => $this->getVariantSettingsHtml(),
        ]);
    }

    public function fetchIcons(): void
    {
        $this->_catalogLookup = null;
        $this->_iconLookup = null;
        $icons = [];
        $catalogMap = $this->catalogMap();
        $selected = [];

        foreach ($this->variants ?? ['*'] as $variant) {
            if ($variant === '*') {
                $selected = $catalogMap;

                break;
            }

            if (isset($catalogMap[$variant])) {
                $selected[$variant] = $catalogMap[$variant];
            }
        }

        foreach ($selected as $variant => $filename) {
            $path = __DIR__ . '/../json/' . $filename;

            if (!file_exists($path)) {
                continue;
            }

            $json = Json::decode(file_get_contents($path));

            foreach ($json as $row) {
                $row['variant'] = $variant;
                $icons[] = $row;
            }
        }

        usort($icons, fn($a, $b) => strcmp($a['label'] ?? '', $b['label'] ?? ''));

        foreach ($icons as $row) {
            $label = $row['label'] ?? null;

            if (!$label) {
                continue;
            }

            $variant = $row['variant'] ?? $this->defaultVariant();

            $this->icons[] = new Icon([
                'type' => Icon::TYPE_SVG,
                'iconSetHandle' => $this->handle,
                'iconSet' => $variant,
                'value' => $label,
                'label' => $label,
                'keywords' => $row['keywords'] ?? $label,
            ]);
        }
    }

    public function resolveSvgUrl(Icon $icon): ?string
    {
        $variant = $icon->iconSet ?: $this->defaultVariant();
        $key = $variant . "\0" . ($icon->value ?? '');

        // Loading the set's icons rebuilds every icon model, which is slow for large sets such as Tabler. The bundled
        // catalog covers the built-in sets, so only load them for icons it doesn't list, which custom sets may add.
        if (!isset($this->_getCatalogLookup()[$key]) && !isset($this->_getIconLookup()[$key])) {
            return null;
        }

        return $this->buildSvgUrl($icon->value ?? '', $variant);
    }


    // Protected Methods
    // =========================================================================

    protected function version(): string
    {
        return $this->cdnVersion ?: $this->defaultVersion();
    }

    /**
     * @return array<string, string> Variant key → JSON filename under src/json/.
     */
    abstract protected function catalogMap(): array;

    abstract protected function defaultVariant(): string;

    abstract protected function defaultVersion(): string;

    abstract protected function buildSvgUrl(string $iconName, string $variant): string;

    protected function getVariantSettingsHtml(): ?string
    {
        return null;
    }


    // Private Methods
    // =========================================================================

    /**
     * Remote values are posted by the browser, so only catalog entries may be
     * converted into fetchable URLs. Cache the index to keep grid rendering O(n).
     */
    private function _getCatalogLookup(): array
    {
        if ($this->_catalogLookup !== null) {
            return $this->_catalogLookup;
        }

        $this->_catalogLookup = [];

        // Variant settings limit new choices, not the validity of saved selections.
        foreach ($this->catalogMap() as $variant => $filename) {
            $path = __DIR__ . '/../json/' . $filename;

            if (!is_file($path)) {
                continue;
            }

            foreach (Json::decode(file_get_contents($path)) as $row) {
                if (!empty($row['label'])) {
                    $this->_catalogLookup[$variant . "\0" . $row['label']] = true;
                }
            }
        }

        return $this->_catalogLookup;
    }

    /**
     * Index of the set's own icons, for sets whose `fetchIcons()` adds icons the bundled catalog doesn't list.
     */
    private function _getIconLookup(): array
    {
        if ($this->_iconLookup !== null) {
            return $this->_iconLookup;
        }

        $this->populateIcons();
        $this->_iconLookup = [];

        foreach ($this->icons as $icon) {
            if (!$icon instanceof Icon || $icon->value === null) {
                continue;
            }

            $variant = $icon->iconSet ?: $this->defaultVariant();
            $this->_iconLookup[$variant . "\0" . $icon->value] = true;
        }

        return $this->_iconLookup;
    }

}
