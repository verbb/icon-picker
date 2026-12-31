<?php
namespace verbb\iconpicker\services;

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\helpers\IconFilesystem;
use verbb\iconpicker\queue\jobs\GenerateIconSetCache;

use Craft;
use craft\base\Component;
use craft\base\Field;
use craft\helpers\App;

use Throwable;

class Service extends Component
{
    // Properties
    // =========================================================================

    public array $renderedPreviewResources = [];
    public array $renderedThumbResources = [];


    // Public Methods
    // =========================================================================

    public function getIconsForField(Field $field)
    {
        $iconSets = IconPicker::$plugin->getIconSets()->getIconSetsForField($field);

        // Populate the icons for the icon set (either from the cache or 'live')
        foreach ($iconSets as $iconSet) {
            $iconSet->populateIcons();
        }

        return $iconSets;
    }

    public function clearAndRegenerateCache(array $iconSets = []): void
    {
        $settings = IconPicker::$plugin->getSettings();

        // Inline SVGs read from a filesystem are cached separately from the icon set catalogs
        IconFilesystem::invalidateCaches();

        // Clear and regenerate caches
        if (!$iconSets) {
            $iconSets = IconPicker::$plugin->getIconSets()->getAllIconSets();
        }

        if (!$iconSets) {
            return;
        }

        foreach ($iconSets as $iconSet) {
            if ($settings->enableCache) {
                Craft::$app->getQueue()->push(new GenerateIconSetCache([
                    'iconSetUid' => $iconSet->uid,
                    'iconSetHandle' => $iconSet->handle,
                ]));
            } else {
                // Without the queue this runs inside the request, so one set that can't load mustn't fail it. A queued
                // job fails on its own instead.
                try {
                    $iconSet->populateIcons(false);
                } catch (Throwable $e) {
                    IconPicker::error('Unable to regenerate the cache for the “' . $iconSet->handle . '” icon set: ' . $e->getMessage());
                }
            }
        }
    }

    public function checkToInvalidateCache(): void
    {
        // This only needs to be done on a dev-environment. Any other environment should rely on the cache-clear utility.
        if (!App::devMode()) {
            return;
        }

        // Craft also loads Icon Picker to install it, before its table exists, and while an update waits for its migrations. The folder's
        // remembered time is left alone, so a change is picked up on the first control panel request afterwards.
        if (!IconPicker::$plugin->isInstalled || Craft::$app->getPlugins()->isPluginUpdatePending(IconPicker::$plugin)) {
            return;
        }

        // Checking a remote filesystem on every control panel request would be slow, so changes there need a cache clear
        if (IconFilesystem::isEnabled()) {
            return;
        }

        $iconSetsPath = IconPicker::$plugin->getSettings()->getIconSetsPath();

        // Prevent failure when installing
        if (!is_dir($iconSetsPath)) {
            return;
        }

        // A pretty basic check on whether the root folder has been modified
        $modifiedTime = filemtime($iconSetsPath);

        $cacheKey = 'icon-picker:modified-time';

        // Has this been cached already?
        // If it has, check to see if the cache time is different to now
        if (($cache = Craft::$app->getCache()->get($cacheKey)) && $cache != $modifiedTime) {
            $this->clearAndRegenerateCache();
        }

        // Update the cache
        Craft::$app->getCache()->set($cacheKey, $modifiedTime);
    }
}
