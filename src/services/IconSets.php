<?php
namespace verbb\iconpicker\services;

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\base\IconSet;
use verbb\iconpicker\base\IconSetInterface;
use verbb\iconpicker\events\IconSetEvent;
use verbb\iconpicker\events\RegisterIconSetsEvent;
use verbb\iconpicker\helpers\IconSetIdentity;
use verbb\iconpicker\iconsets as registerediconsets;
use verbb\iconpicker\models\MissingIconSet;
use verbb\iconpicker\records\IconSet as IconSetRecord;

use Craft;
use craft\base\Field;
use craft\base\MemoizableArray;
use craft\db\Query;
use craft\errors\MissingComponentException;
use craft\events\ConfigEvent;
use craft\helpers\ArrayHelper;
use craft\helpers\Component as ComponentHelper;
use craft\helpers\Db;
use craft\helpers\Json;
use craft\helpers\ProjectConfig as ProjectConfigHelper;
use craft\helpers\StringHelper;

use yii\base\Component;
use yii\base\InvalidConfigException;
use yii\base\UnknownPropertyException;
use yii\db\ActiveRecord;
use yii\db\Exception;

use Throwable;

class IconSets extends Component
{
    // Constants
    // =========================================================================

    public const EVENT_REGISTER_ICON_SETS = 'registerIconSets';
    public const EVENT_BEFORE_SAVE_ICON_SET = 'beforeSaveIconSet';
    public const EVENT_AFTER_SAVE_ICON_SET = 'afterSaveIconSet';
    public const EVENT_BEFORE_DELETE_ICON_SET = 'beforeDeleteIconSet';
    public const EVENT_BEFORE_APPLY_ICON_SET_DELETE = 'beforeApplyIconSetDelete';
    public const EVENT_AFTER_DELETE_ICON_SET = 'afterDeleteIconSet';
    public const CONFIG_ICON_SETS_KEY = 'icon-picker.icon-sets';


    // Properties
    // =========================================================================

    private ?MemoizableArray $_iconSets = null;
    private ?array $_iconSetsByType = null;
    private ?array $_preloadedIconSets = null;
    private array $_preloadedResources = [];
    private array $_catalogIndexes = [];
    private array $_failedPreviews = [];
    private ?array $_deletedHandles = null;


    // Public Methods
    // =========================================================================

    public function getRegisteredIconSets(): array
    {
        $iconSets = [
            registerediconsets\SvgFolder::class,
            registerediconsets\SvgSprite::class,
            registerediconsets\WebFont::class,
            registerediconsets\FontAwesome::class,
            registerediconsets\IoniconsSvg::class,
            registerediconsets\Ionicons::class,
            registerediconsets\Feather::class,
            registerediconsets\CssGg::class,
            registerediconsets\MaterialSymbols::class,
            registerediconsets\BootstrapIcons::class,
            registerediconsets\RemixIcon::class,
            registerediconsets\MaterialDesignIcons::class,
            registerediconsets\Phosphor::class,
            registerediconsets\Lucide::class,
            registerediconsets\TablerIcons::class,
            registerediconsets\Heroicons::class,
            registerediconsets\Octicons::class,
        ];

        $event = new RegisterIconSetsEvent([
            'iconSets' => $iconSets,
        ]);

        $this->trigger(self::EVENT_REGISTER_ICON_SETS, $event);

        return $event->iconSets;
    }

    /**
     * Forgets the loaded icon sets and their icons, so changes made by other processes are seen.
     */
    public function reset(): void
    {
        $this->_iconSets = null;
        $this->_preloadedIconSets = null;
        $this->_preloadedResources = [];
        $this->_catalogIndexes = [];
        $this->_failedPreviews = [];
        $this->_deletedHandles = null;
    }

    public function getAllIconSets(): array
    {
        return $this->_iconSets()->all();
    }

    public function getAllEnabledIconSets(): array
    {
        return ArrayHelper::where($this->getAllIconSets(), 'enabled', true);
    }

    public function getIconSetById(int $iconSetId): ?IconSetInterface
    {
        return ArrayHelper::firstWhere($this->getAllIconSets(), 'id', $iconSetId);
    }

    public function getIconSetByUid(string $iconSetUid): ?IconSetInterface
    {
        return ArrayHelper::firstWhere($this->getAllIconSets(), 'uid', $iconSetUid);
    }

    public function getIconSetByHandle(string $handle): ?IconSetInterface
    {
        return ArrayHelper::firstWhere($this->getAllIconSets(), 'handle', $handle, true);
    }

    /**
     * Returns whether a deleted icon set had the handle.
     */
    public function isDeletedHandle(string $handle): bool
    {
        $this->_deletedHandles ??= IconSetRecord::findTrashed()->select(['handle'])->column();

        return in_array($handle, $this->_deletedHandles, true);
    }

    public function getIconSetsForField(Field $field): array
    {
        $allIconSets = $this->getAllEnabledIconSets();

        if ($field->iconSets === '' || $field->iconSets === null) {
            return [];
        }

        // For each enabled icon set, generate a cache
        if ($field->iconSets === '*') {
            return $allIconSets;
        }

        $iconSets = [];

        foreach ($allIconSets as $allIconSet) {
            if (in_array($allIconSet->uid, $field->iconSets)) {
                $iconSets[] = $allIconSet;
            }
        }

        return $iconSets;
    }

    public function getPreloadedIconSet(string $key): ?IconSet
    {
        return $this->_preloadedIconSets[$key] ?? null;
    }

    public function setPreloadedIconSet(string $key, IconSet $value): void
    {
        $this->_preloadedIconSets[$key] = $value;
        unset($this->_catalogIndexes[$key], $this->_failedPreviews[$key]);
    }

    public function getPreloadedResources(string $key): ?array
    {
        return $this->_preloadedResources[$key] ?? null;
    }

    public function setPreloadedResources(string $key, array $resources): void
    {
        $this->_preloadedResources[$key] = $resources;
    }

    /**
     * Returns an icon set's catalog as type and value → the variants or sprite sheets that have it, or null when the
     * catalog can't be loaded. Built once per request, because every field layout gets its own copy of a field.
     */
    public function getCatalogIndex(IconSet $iconSet): ?array
    {
        $key = IconSet::getCacheKey((string)$iconSet->handle);

        if (!array_key_exists($key, $this->_catalogIndexes)) {
            try {
                $iconSet->populateIcons();
                $index = [];

                foreach ($iconSet->icons as $icon) {
                    $index[$icon->type . "\0" . $icon->value][] = $icon->iconSet;
                }
            } catch (Throwable $e) {
                // Remember the failure, so a page of icons doesn't ask a failing provider again for each one
                IconPicker::error('Unable to load the catalog for the “' . $iconSet->handle . '” icon set: ' . $e->getMessage());
                $index = null;
            }

            $this->_catalogIndexes[$key] = $index;
        }

        return $this->_catalogIndexes[$key];
    }

    /**
     * Runs one step of loading a set to draw a saved icon, and returns null if it fails, so that a set that can't load
     * doesn't stop an entry page or element index. A failed step isn't tried again in the same request, because every icon
     * on the page would ask a failing provider again.
     */
    public function loadForPreview(IconSetInterface $iconSet, string $step, callable $load): mixed
    {
        $key = IconSet::getCacheKey((string)$iconSet->handle);

        if (isset($this->_failedPreviews[$key][$step])) {
            return null;
        }

        try {
            return $load();
        } catch (Throwable $e) {
            IconPicker::error('Unable to load the “' . $iconSet->handle . '” icon set for a preview: ' . $e->getMessage());
            $this->_failedPreviews[$key][$step] = true;

            return null;
        }
    }

    public function createIconSetConfig(IconSetInterface $iconSet): array
    {
        $type = get_class($iconSet);
        $settings = $iconSet->getSettings();

        // Export the original class and settings while a custom icon set's class is unavailable, not the placeholder's
        if ($iconSet instanceof MissingIconSet) {
            $type = $iconSet->expectedType ?? $type;
            $settings = $iconSet->settings ?? [];
        }

        return [
            'name' => $iconSet->name,
            'handle' => $iconSet->handle,
            'type' => $type,
            'enabled' => $iconSet->getEnabled(false),
            'sortOrder' => (int)$iconSet->sortOrder,
            'settings' => ProjectConfigHelper::packAssociativeArrays($settings),
        ];
    }

    public function saveIconSet(IconSetInterface $iconSet, bool $runValidation = true): bool
    {
        $isNewIconSet = $iconSet->getIsNew();

        // Fire a 'beforeSaveIconSet' event
        if ($this->hasEventHandlers(self::EVENT_BEFORE_SAVE_ICON_SET)) {
            $this->trigger(self::EVENT_BEFORE_SAVE_ICON_SET, new IconSetEvent([
                'iconSet' => $iconSet,
                'isNew' => $isNewIconSet,
            ]));
        }

        if (!$iconSet->beforeSave($isNewIconSet)) {
            return false;
        }

        if ($runValidation && !$iconSet->validate()) {
            IconPicker::info('Icon set not saved due to validation error.');

            return false;
        }

        if ($isNewIconSet) {
            $iconSet->uid = StringHelper::UUID();

            $iconSet->sortOrder = (new Query())
                    ->from(['{{%iconpicker_iconsets}}'])
                    ->max('[[sortOrder]]') + 1;
        } elseif (!$iconSet->uid) {
            $iconSet->uid = Db::uidById('{{%iconpicker_iconsets}}', $iconSet->id);
        }

        $configPath = self::CONFIG_ICON_SETS_KEY . '.' . $iconSet->uid;
        $configData = $this->createIconSetConfig($iconSet);
        Craft::$app->getProjectConfig()->set($configPath, $configData, "Save the “{$iconSet->handle}” icon set");

        if ($isNewIconSet) {
            $iconSet->id = Db::idByUid('{{%iconpicker_iconsets}}', $iconSet->uid);
        }

        return true;
    }

    public function handleChangedIconSet(ConfigEvent $event): void
    {
        $iconSetUid = $event->tokenMatches[0];
        $data = $event->newValue;

        $transaction = Craft::$app->getDb()->beginTransaction();

        try {
            $iconSetRecord = $this->_getIconSetRecord($iconSetUid, true);
            $isNewIconSet = $iconSetRecord->getIsNewRecord();
            $previousHandle = $iconSetRecord->handle;

            if (!$isNewIconSet && $previousHandle !== $data['handle']) {
                IconSetIdentity::backfill($previousHandle, $iconSetUid);
            }

            $settings = $data['settings'] ?? [];

            $iconSetRecord->name = $data['name'];
            $iconSetRecord->handle = $data['handle'];
            $iconSetRecord->type = $data['type'];
            // The column also accepts environment references; preserve literal false as "0".
            $iconSetRecord->enabled = is_bool($data['enabled']) ? (int)$data['enabled'] : $data['enabled'];
            $iconSetRecord->sortOrder = $data['sortOrder'];
            $iconSetRecord->settings = ProjectConfigHelper::unpackAssociativeArrays($settings);
            $iconSetRecord->uid = $iconSetUid;

            // Save the iconSet
            if ($wasTrashed = (bool)$iconSetRecord->dateDeleted) {
                $iconSetRecord->restore();
            } else {
                $iconSetRecord->save(false);
            }

            $transaction->commit();
        } catch (Throwable $e) {
            $transaction->rollBack();

            throw $e;
        }

        // Invalidate catalogs for both handles when project config changes or renames a set.
        $this->_clearIconSetCache($previousHandle);
        $this->_clearIconSetCache($iconSetRecord->handle);
        $this->_iconSets = null;
        $this->_deletedHandles = null;

        $iconSet = $this->getIconSetById($iconSetRecord->id);
        $iconSet->afterSave($isNewIconSet);

        // Fire an 'afterSaveIconSet' event
        if ($this->hasEventHandlers(self::EVENT_AFTER_SAVE_ICON_SET)) {
            $this->trigger(self::EVENT_AFTER_SAVE_ICON_SET, new IconSetEvent([
                'iconSet' => $this->getIconSetById($iconSetRecord->id),
                'isNew' => $isNewIconSet,
            ]));
        }
    }

    public function reorderIconSets(array $iconSetIds): bool
    {
        $projectConfig = Craft::$app->getProjectConfig();

        $uidsByIds = Db::uidsByIds('{{%iconpicker_iconsets}}', $iconSetIds);

        foreach ($iconSetIds as $iconSetOrder => $iconSetId) {
            if (!empty($uidsByIds[$iconSetId])) {
                $iconSetUid = $uidsByIds[$iconSetId];
                $projectConfig->set(self::CONFIG_ICON_SETS_KEY . '.' . $iconSetUid . '.sortOrder', $iconSetOrder + 1, "Reorder icon sets");
            }
        }

        return true;
    }

    public function createIconSet(mixed $config): IconSetInterface
    {
        if (is_string($config)) {
            $config = ['type' => $config];
        }

        if (isset($config['settings']) && is_string($config['settings'])) {
            $config['settings'] = Json::decode($config['settings']);
        }

        try {
            $iconSet = ComponentHelper::createComponent($config, IconSetInterface::class);
        } catch (UnknownPropertyException $e) {
            throw $e;
        } catch (MissingComponentException $e) {
            $config['errorMessage'] = $e->getMessage();
            $config['expectedType'] = $config['type'];
            unset($config['type']);

            $iconSet = new MissingIconSet($config);
        }

        return $iconSet;
    }

    public function deleteIconSetById(int $iconSetId): bool
    {
        $iconSet = $this->getIconSetById($iconSetId);

        if (!$iconSet) {
            return false;
        }

        return $this->deleteIconSet($iconSet);
    }

    public function deleteIconSet(IconSetInterface $iconSet): bool
    {
        // Fire a 'beforeDeleteIconSet' event
        if ($this->hasEventHandlers(self::EVENT_BEFORE_DELETE_ICON_SET)) {
            $this->trigger(self::EVENT_BEFORE_DELETE_ICON_SET, new IconSetEvent([
                'iconSet' => $iconSet,
            ]));
        }

        if (!$iconSet->beforeDelete()) {
            return false;
        }

        Craft::$app->getProjectConfig()->remove(self::CONFIG_ICON_SETS_KEY . '.' . $iconSet->uid, "Delete the “{$iconSet->handle}” icon set");

        return true;
    }

    public function handleDeletedIconSet(ConfigEvent $event): void
    {
        $uid = $event->tokenMatches[0];
        $iconSetRecord = $this->_getIconSetRecord($uid);

        if ($iconSetRecord->getIsNewRecord()) {
            return;
        }

        $iconSet = $this->getIconSetById($iconSetRecord->id);

        // Fire a 'beforeApplyIconSetDelete' event
        if ($this->hasEventHandlers(self::EVENT_BEFORE_APPLY_ICON_SET_DELETE)) {
            $this->trigger(self::EVENT_BEFORE_APPLY_ICON_SET_DELETE, new IconSetEvent([
                'iconSet' => $iconSet,
            ]));
        }

        $db = Craft::$app->getDb();
        $transaction = $db->beginTransaction();

        try {
            IconSetIdentity::backfill($iconSetRecord->handle, $uid);
            $iconSet->beforeApplyDelete();

            // Delete the iconSet
            $db->createCommand()
                ->softDelete('{{%iconpicker_iconsets}}', ['id' => $iconSetRecord->id])
                ->execute();

            $iconSet->afterDelete();

            $transaction->commit();
        } catch (Throwable $e) {
            $transaction->rollBack();

            throw $e;
        }

        // A later set may reuse this handle.
        $this->_clearIconSetCache($iconSetRecord->handle);
        $this->_iconSets = null;
        $this->_deletedHandles = null;

        // Fire an 'afterDeleteIconSet' event
        if ($this->hasEventHandlers(self::EVENT_AFTER_DELETE_ICON_SET)) {
            $this->trigger(self::EVENT_AFTER_DELETE_ICON_SET, new IconSetEvent([
                'iconSet' => $iconSet,
            ]));
        }
    }

    // Private Methods
    // =========================================================================

    private function _clearIconSetCache(?string $handle): void
    {
        if (!$handle) {
            return;
        }

        $key = IconSet::getCacheKey($handle);
        unset($this->_preloadedIconSets[$key], $this->_preloadedResources[$key], $this->_catalogIndexes[$key], $this->_failedPreviews[$key]);
        Craft::$app->getCache()->delete($key);
    }

    private function _iconSets(): MemoizableArray
    {
        if (!isset($this->_iconSets)) {
            $iconSets = [];

            foreach ($this->_createIconSetQuery()->all() as $result) {
                $iconSets[] = $this->createIconSet($result);
            }

            $this->_iconSets = new MemoizableArray($iconSets);
        }

        return $this->_iconSets;
    }

    private function _createIconSetQuery(): Query
    {
        return (new Query())
            ->select([
                'id',
                'name',
                'handle',
                'type',
                'enabled',
                'sortOrder',
                'settings',
                'dateCreated',
                'dateUpdated',
                'uid',
            ])
            ->from(['{{%iconpicker_iconsets}}'])
            ->where(['dateDeleted' => null])
            ->orderBy(['sortOrder' => SORT_ASC]);
    }

    private function _getIconSetRecord(string $uid, bool $withTrashed = false): IconSetRecord
    {
        $query = $withTrashed ? IconSetRecord::findWithTrashed() : IconSetRecord::find();
        $query->andWhere(['uid' => $uid]);

        return $query->one() ?? new IconSetRecord();
    }
}
