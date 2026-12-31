<?php
namespace verbb\iconpicker\queue\jobs;

use verbb\iconpicker\IconPicker;

use Craft;
use craft\queue\BaseJob;

class GenerateIconSetCache extends BaseJob
{
    // Properties
    // =========================================================================

    public ?string $iconSetUid = null;
    public ?string $iconSetHandle = null;


    // Public Methods
    // =========================================================================

    public function execute($queue): void
    {
        $this->setProgress($queue, 0);

        // The runner may have loaded the icon sets before this one was changed
        IconPicker::$plugin->getIconSets()->reset();

        $iconSet = IconPicker::$plugin->getIconSets()->getIconSetByUid($this->iconSetUid);

        if ($iconSet) {
            $iconSet->populateIcons(false);
        }

        $this->setProgress($queue, 1);
    }

    protected function defaultDescription(): ?string
    {
        // Craft also asks for this just before running the job, where an error would stop the rest of the queue. Icon Picker’s
        // translations aren’t available while it’s disabled.
        return IconPicker::$plugin ? Craft::t('icon-picker', 'Generating icon cache for "{iconSetHandle}"', ['iconSetHandle' => $this->iconSetHandle]) : "Generating icon cache for \"$this->iconSetHandle\"";
    }
}
