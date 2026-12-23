<?php
namespace verbb\iconpicker\models;

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSetInterface;
use verbb\iconpicker\helpers\IconFilesystem;
use verbb\iconpicker\helpers\IconPickerHelper;
use verbb\iconpicker\iconsets\SvgSprite;

use Craft;
use craft\base\Model;
use craft\helpers\Template;

use Twig\Markup;

class Icon extends Model implements \JsonSerializable, \Countable
{
    // Constants
    // =========================================================================

    public const TYPE_SVG = 'svg';
    public const TYPE_SPRITE = 'sprite';
    public const TYPE_GLYPH = 'glyph';
    public const TYPE_CSS = 'css';


    // Properties
    // =========================================================================

    public ?string $value = null;
    public ?string $iconSet = null;
    public ?string $iconSetHandle = null;
    public ?string $iconSetUid = null;
    public ?string $type = null;
    public ?string $label = null;
    public ?string $keywords = null;

    private ?string $_displayValue = null;


    // Public Methods
    // =========================================================================

    public function __construct(array $config = [])
    {
        // Config normalization
        $attributes = ['icon', 'glyphId', 'glyphName', 'css', 'sprite', 'width', 'height'];

        foreach ($attributes as $attribute) {
            if (array_key_exists($attribute, $config)) {
                unset($config[$attribute]);
            }
        }

        parent::__construct($config);
    }

    public function __toString(): string
    {
        if ($this->type === self::TYPE_GLYPH) {
            return (string)$this->getGlyph();
        }

        if ($this->type === self::TYPE_SVG) {
            return (string)$this->getUrl();
        }

        return (string)$this->value;
    }

    public function init(): void
    {
        parent::init();

        $this->getSourceIconSet();

        // Keep selections from the css.gg catalog compatible with its legacy stylesheet.
        if ($this->type === self::TYPE_CSS && $this->value === 'gg-vercel' && $this->iconSetHandle &&
            $this->getSourceIconSet() instanceof \verbb\iconpicker\iconsets\CssGg) {
            $this->value = 'gg-zeit';
        }

        // Do the same for icons that the Ionicons (Legacy) stylesheet has under another name.
        if ($this->type === self::TYPE_CSS && $this->value && isset(\verbb\iconpicker\iconsets\Ionicons::RENAMED_CLASSES[$this->value]) &&
            $this->getSourceIconSet() instanceof \verbb\iconpicker\iconsets\Ionicons) {
            $this->value = \verbb\iconpicker\iconsets\Ionicons::RENAMED_CLASSES[$this->value];
        }

        // Setup defaults
        $this->label = $this->getLabel();
        $this->keywords = $this->getKeywords();
    }

    public function serializeValueForDb(): ?array
    {
        // Preserve source identity even when an existing model is saved after a rename.
        $this->getSourceIconSet();

        return $this->toArray();
    }

    public function serializeValueForCache(): ?array
    {
        // Catalog cache is an index only. SVG markup used to be embedded as
        // `displayValue` to avoid disk IO, but that blew cache/AJAX payloads to
        // multi-MB for large folders (Carbon ~2.6k icons → ~3.6MB). CP paints
        // SVG cells via `url` + <img>; Twig/thumbs still call getInline() once.
        $array = $this->toArray();

        // Non-SVG display strings are tiny (glyph entity, sprite id, CSS class)
        // and still required to paint without extra work — keep those in cache.
        if ($this->type !== self::TYPE_SVG) {
            $array['displayValue'] = $this->getDisplayValue();
        }

        return $array;
    }

    public function jsonSerialize(): mixed
    {
        // CP field catalog / selected-value JSON (not a public API).
        $this->getSourceIconSet();
        $array = $this->toArray();
        $array['label'] = $this->getLabel();
        $array['keywords'] = $this->getKeywords();

        if ($this->type === self::TYPE_GLYPH) {
            $array['fontClass'] = IconPickerHelper::getFontClass((string)$this->iconSet);
        }

        if ($this->type === self::TYPE_SPRITE) {
            $array['spriteId'] = $this->getCpSpriteId();
            $source = $this->getSourceIconSet();

            if ($source instanceof SvgSprite) {
                $array['spriteSheet'] = pathinfo((string)$source->spriteFile, PATHINFO_FILENAME);
            }
        }

        if ($this->type === self::TYPE_SVG) {
            // Catalog + chip paint from URL (isolated <img>), not inlined markup.
            $array['url'] = $this->getUrl();
        } else {
            $array['displayValue'] = $this->getDisplayValue();
        }

        if ($this->type === self::TYPE_CSS && $this->iconSetHandle) {
            $iconSet = $this->getSourceIconSet();
            $array['cssAttribute'] = $iconSet?->cssAttribute ?? 'class';
        }

        // Stable id for lit-virtualizer reuse (was a random suffix every response).
        $array['id'] = implode(':', array_filter([
            $this->type,
            $this->iconSetHandle,
            $this->iconSet,
            $this->value,
        ])) ?: (string)random_int(1, PHP_INT_MAX);

        return $array;
    }

    public function count(): int
    {
        return mb_strlen((string)$this, Craft::$app->charset);
    }

    public function isEmpty(): bool
    {
        return !(bool)$this->count();
    }

    public function getLabel(): ?string
    {
        if ($this->label) {
            return $this->label;
        }

        if ($this->type === self::TYPE_CSS) {
            return $this->value;
        }

        if ($this->type === self::TYPE_GLYPH) {
            return $this->getGlyphName();
        }

        if ($this->type === self::TYPE_SPRITE) {
            return $this->value;
        }

        if ($this->value && $this->type === self::TYPE_SVG) {
            return pathinfo($this->value, PATHINFO_FILENAME);
        }

        return null;
    }

    public function getKeywords(): ?string
    {
        if ($this->keywords) {
            return $this->keywords;
        }

        return $this->getLabel();
    }

    public function setDisplayValue(string $value): void
    {
        $this->_displayValue = $value;
    }

    public function getDisplayValue(): ?string
    {
        // Glyphs are always numeric HTML entities from the catalog. Prefer regenerating
        // from `value` so legacy cached entities missing a trailing `;` still paint.
        if ($this->type === self::TYPE_GLYPH) {
            return $this->getGlyph();
        }

        // Use the in-memory cache if available
        if ($this->_displayValue) {
            return $this->_displayValue;
        }

        // An inline SVG is used for the display value, not the URL
        if ($this->type === self::TYPE_SVG) {
            return $this->getInline();
        }

        return (string)$this;
    }

    public function getSourceIconSet(): ?IconSetInterface
    {
        $sets = IconPicker::$plugin->getIconSets();
        // A deleted UID must never bind to another set that later reuses its handle.
        $source = $this->iconSetUid
            ? $sets->getIconSetByUid($this->iconSetUid)
            : ($this->iconSetHandle ? $sets->getIconSetByHandle($this->iconSetHandle) : null);

        if ($source) {
            $this->iconSetUid = $source->uid;
            $this->iconSetHandle = $source->handle;
        }

        return $source;
    }

    public function getCpSpriteId(): string
    {
        $source = $this->getSourceIconSet();

        // Isolate CP presentation without changing stored IDs or public template output.
        if ($source instanceof SvgSprite) {
            return $source->getSpriteNamespace() . '-' . $this->value;
        }

        return (string)$this->getDisplayValue();
    }

    public function getUrl(): ?string
    {
        if ($this->type !== self::TYPE_SVG || $this->value === null || $this->value === '') {
            return null;
        }

        if ($this->iconSetHandle) {
            $iconSet = $this->getSourceIconSet();

            if ($iconSet instanceof \verbb\iconpicker\base\RemoteSvgIconSet) {
                return $iconSet->resolveSvgUrl($this);
            }
        }

        if ($this->iconSetUid && !$this->getSourceIconSet() && !$this->getPath()) {
            return null;
        }

        // The value is a file path, so its file name can't carry a query string or fragment
        return IconPickerHelper::getIconUrl(IconPickerHelper::encodeFilePath($this->value));
    }

    public function getPath(): string
    {
        if ($this->type === self::TYPE_SVG) {
            // Remote absolute URLs are resolved via getUrl()/HTTP, not the local root.
            if ($this->_isAbsoluteUrl($this->value)) {
                return '';
            }

            // Icons on a filesystem have no local path. `getInline()` reads them from the filesystem instead.
            if (IconFilesystem::isEnabled()) {
                return '';
            }

            // Containment: the path must be an SVG inside the configured icon root.
            return IconPickerHelper::getLocalSvgPath((string)$this->value);
        }

        return '';
    }

    public function getInline(): ?Markup
    {
        if ($this->type === self::TYPE_SVG) {
            // Only trust displayValue when it was hydrated from a local/catalog path —
            // never from forged field POST (stripped in normalizeValue).
            if ($this->_displayValue && !$this->_isAbsoluteUrl((string)$this->value)) {
                // Prefer re-reading from a contained path when available.
                if ($path = $this->getPath()) {
                    return Template::raw(@file_get_contents($path) ?: '');
                }
            }

            if ($path = $this->getPath()) {
                return Template::raw(@file_get_contents($path) ?: '');
            }

            if ($this->value === '' || $this->value === null) {
                return null;
            }

            // Reads are limited to SVG files inside the icon root, like the local folder
            if (IconFilesystem::isEnabled() && !$this->_isAbsoluteUrl($this->value)) {
                $contents = IconFilesystem::readSvg($this->value);

                if ($contents !== '') {
                    return Template::raw($contents);
                }
            }

            // Remote SVG sets: URL must come from resolveSvgUrl / getUrl, not a bare value.
            $url = $this->getUrl();

            if ($url && $this->_isAbsoluteUrl($url) && $this->iconSetHandle) {
                $iconSet = $this->getSourceIconSet();

                if ($iconSet instanceof \verbb\iconpicker\base\RemoteSvgIconSet) {
                    $contents = IconPickerHelper::getFileContents($url);

                    if ($contents) {
                        return Template::raw($contents);
                    }
                }
            }
        }

        return null;
    }

    public function getGlyph($format = 'charHex'): ?string
    {
        if ($this->type === self::TYPE_GLYPH) {
            $glyphId = explode(':', (string)$this->value, 2)[1] ?? null;

            if ($glyphId === null || !ctype_digit($glyphId)) {
                return null;
            }

            $codePoint = (int)$glyphId;

            if ($codePoint > 0x10FFFF || ($codePoint >= 0xD800 && $codePoint <= 0xDFFF)) {
                return null;
            }

            if ($format === 'decimal') {
                return (string)$codePoint;
            }

            if ($format === 'hex') {
                return dechex($codePoint);
            }

            if ($format === 'char') {
                return '&#' . $codePoint . ';';
            }

            return '&#x' . dechex($codePoint) . ';';
        }

        return null;
    }

    public function getGlyphName(): ?string
    {
        if ($this->type === self::TYPE_GLYPH) {
            return (explode(':', $this->value)[0]) ?? null;
        }

        return null;
    }


    // Private Methods
    // =========================================================================

    private function _isAbsoluteUrl(?string $value): bool
    {
        return $value !== null && (str_starts_with($value, 'http://') || str_starts_with($value, 'https://'));
    }
}
