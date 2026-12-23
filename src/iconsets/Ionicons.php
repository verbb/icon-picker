<?php
namespace verbb\iconpicker\iconsets;

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\models\Icon;

use Craft;
use craft\helpers\Json;

class Ionicons extends IconSet
{
    // Constants
    // =========================================================================

    /**
     * Classes that follow the names in Ionicons itself, and what the `ionicons-css` stylesheet calls them.
     */
    public const RENAMED_CLASSES = [
        'icon-checkmark-done' => 'icon-checkmark-done-outline',
        'icon-mail-unread' => 'icon-mail-notification',
        'icon-mail-unread-outline' => 'icon-mail-notification-outline',
        'icon-mail-unread-sharp' => 'icon-mail-notification-sharp',
        'icon-radio-button-off' => 'icon-radio-off',
        'icon-radio-button-off-outline' => 'icon-radio-off-outline',
        'icon-radio-button-off-sharp' => 'icon-radio-off-sharp',
        'icon-radio-button-on' => 'icon-radio-on',
        'icon-radio-button-on-outline' => 'icon-radio-on-outline',
        'icon-radio-button-on-sharp' => 'icon-radio-on-sharp',
        'icon-toggle' => 'icon-switch',
        'icon-toggle-outline' => 'icon-switch-outline',
        'icon-toggle-sharp' => 'icon-switch-sharp',
    ];


    // Static Methods
    // =========================================================================

    public static function displayName(): string
    {
        return Craft::t('icon-picker', 'Ionicons (Legacy)');
    }


    // Properties
    // =========================================================================

    /** @var string[]|null */
    public ?array $variants = ['*'];


    // Public Methods
    // =========================================================================

    public function hasIconDisplayValues(): bool
    {
        return false;
    }

    public function getSettingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('icon-picker/icon-sets/ionicons', [
            'iconSet' => $this,
        ]);
    }

    public function fetchIcons(): void
    {
        $icons = [];

        // Because we can pick individual collections of icons, we want to fetch them all first, order them
        // alphabetically, and then create the icons.
        foreach ($this->variants ?? ['*'] as $variant) {
            $variantName = ($variant === '*') ? 'all' : $variant;
            $iconPath = __DIR__ . "/../json/ionicons-{$variantName}.json";

            if (file_exists($iconPath)) {
                $json = Json::decode(file_get_contents($iconPath));

                foreach ($json as $definition) {
                    $icons[] = $definition;
                }
            }
        }

        // Order icons alphabetically, as we might've added them in order of collection
        usort($icons, fn($a, $b) => strcmp($a['label'], $b['label']));

        foreach ($icons as $icon) {
            $class = 'icon-' . $icon['label'];

            $this->icons[] = new Icon([
                'type' => Icon::TYPE_CSS,
                'iconSetHandle' => $this->handle,
                'value' => self::RENAMED_CLASSES[$class] ?? $class,
                'label' => $icon['label'],
                'keywords' => $icon['keywords'],
            ]);
        }

        $this->fonts[] = [
            'type' => 'remote',
            'name' => 'Ionicons',
            'url' => 'https://unpkg.com/ionicons-css@5.2.1/dist/icon.css',
        ];
    }
}
