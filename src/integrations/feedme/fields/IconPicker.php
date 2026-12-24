<?php
namespace verbb\iconpicker\integrations\feedme\fields;

use verbb\iconpicker\IconPicker as IconPickerPlugin;
use verbb\iconpicker\fields\IconPickerField;

use craft\helpers\Json;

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
    public function parseField(): ?string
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
                    return Json::encode($icon->serializeValueForDb());
                }
            }
        }

        return '';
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
