<?php
namespace verbb\iconpicker\integrations\feedme\fields;

use verbb\iconpicker\IconPicker as IconPickerPlugin;
use verbb\iconpicker\fields\IconPickerField;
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

    /**
     * @inheritDoc
     */
    public function getMappingTemplate(): string
    {
        return 'feed-me/_includes/fields/default';
    }


    // Public Methods
    // =========================================================================

    /**
     * @inheritDoc
     */
    public function parseField(): array|string|null
    {
        $value = $this->fetchValue();

        // Leave the saved icon alone when the item doesn't have this field's node, even if the feed sets empty values
        if ($value === null) {
            return null;
        }

        foreach ($this->_getIconSets() as $iconSet) {
            $iconSet->populateIcons();

            foreach ($iconSet->icons as $icon) {
                if ($icon->value === $value) {
                    // Feed Me compares this with the field's stored value to skip unchanged elements, so it has to be the same array
                    return $icon->serializeValueForDb();
                }
            }
        }

        // An element without an icon stores an array of empty values, so return the same when the feed is to clear it
        return !empty($this->feed['setEmptyValues']) ? (new Icon())->serializeValueForDb() : '';
    }


    // Private Methods
    // =========================================================================

    private function _getIconSets(): array
    {
        $iconSetsService = IconPickerPlugin::$plugin->getIconSets();

        if ($this->field->iconSets === '*') {
            return $iconSetsService->getAllEnabledIconSets();
        }

        // Feeds can use any icon set chosen for the field, including disabled ones
        $iconSets = array_map(fn($uid) => $iconSetsService->getIconSetByUid($uid), $this->field->iconSets ?: []);

        return array_filter($iconSets);
    }
}
