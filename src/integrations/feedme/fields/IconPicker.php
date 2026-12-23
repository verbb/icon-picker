<?php
namespace verbb\iconpicker\integrations\feedme\fields;

use verbb\iconpicker\IconPicker as IconPickerPlugin;
use verbb\iconpicker\fields\IconPickerField;
use verbb\iconpicker\iconsets\Ionicons;
use verbb\iconpicker\models\Icon;

use craft\feedme\base\Field;
use craft\feedme\base\FieldInterface;

class IconPicker extends Field implements FieldInterface
{
    // Properties
    // =========================================================================

    public static $name = 'IconPicker';
    public static $class = IconPickerField::class;


    // Templates
    // =========================================================================

    public function getMappingTemplate(): string
    {
        return 'feed-me/_includes/fields/default';
    }


    // Public Methods
    // =========================================================================

    public function parseField(): array|string|null
    {
        $value = $this->fetchValue();

        // Leave the saved icon alone when the item doesn't have this field's node, even if the feed sets empty values
        if ($value === null) {
            return null;
        }

        // Use the same enabled collections as the field, including its All option.
        $iconSets = IconPickerPlugin::$plugin->getIconSets()->getIconSetsForField($this->field);

        foreach ($iconSets as $iconSet) {
            $iconSet->populateIcons();

            // Feeds can still have a class that the stylesheet has under another name
            $iconValue = ($iconSet instanceof Ionicons && is_string($value)) ? (Ionicons::RENAMED_CLASSES[$value] ?? $value) : $value;

            foreach ($iconSet->icons as $icon) {
                if ($icon->value === $iconValue) {
                    // Feed Me compares this with the field's stored value to skip unchanged elements, so it has to be the same array
                    return $icon->serializeValueForDb();
                }
            }
        }

        // An element without an icon stores an array of empty values, so return the same when the feed is to clear it
        return !empty($this->feed['setEmptyValues']) ? (new Icon())->serializeValueForDb() : '';
    }
}
