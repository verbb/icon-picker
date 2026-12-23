<?php
namespace verbb\iconpicker\migrations;

use verbb\iconpicker\services\IconSets;

use Craft;
use craft\db\Migration;
use craft\db\Query;

/**
 * Icon Picker 2.x and 3.0 stored a disabled icon set's `enabled` as an empty string, which Craft 5.9.11+ reads as
 * enabled. Project config still holds `false`, so restore that for each affected set.
 */
class m261221_000000_disabled_icon_sets extends Migration
{
    // Public Methods
    // =========================================================================

    public function safeUp(): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();

        $uids = (new Query())
            ->select(['uid'])
            ->from('{{%iconpicker_iconsets}}')
            ->where(['enabled' => '', 'dateDeleted' => null])
            ->column();

        foreach ($uids as $uid) {
            // The loaded config, not the YAML files, which a site may not write or may not have deployed yet
            $enabled = $projectConfig->get(IconSets::CONFIG_ICON_SETS_KEY . '.' . $uid . '.enabled');

            if ($enabled === false) {
                $this->update('{{%iconpicker_iconsets}}', ['enabled' => '0'], ['uid' => $uid], [], false);
            }
        }

        return true;
    }

    public function safeDown(): bool
    {
        echo "m261221_000000_disabled_icon_sets cannot be reverted.\n";

        return false;
    }
}
