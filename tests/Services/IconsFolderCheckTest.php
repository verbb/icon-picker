<?php

declare(strict_types=1);

use craft\db\Query;
use craft\db\Table;
use craft\helpers\App;
use craft\helpers\FileHelper;
use verbb\iconpicker\IconPicker;
use verbb\iconpicker\iconsets\SvgFolder;

it('leaves a changed icons folder for later while Icon Picker can’t use its table', function(string $property, mixed $value) {
    $plugin = IconPicker::$plugin;
    $settings = $plugin->getSettings();
    $sets = $plugin->getIconSets();
    $cache = Craft::$app->getCache();
    $root = sys_get_temp_dir() . '/icons-folder-check-' . bin2hex(random_bytes(4));
    $iconSet = new SvgFolder(['name' => 'Folder check', 'handle' => 'folderCheck' . bin2hex(random_bytes(4)), 'folder' => '[root]']);
    $previous = [$settings->iconSetsPath, $plugin->$property];
    $lastJobId = (int)(new Query())->from(Table::QUEUE)->max('[[id]]');
    $countJobs = fn(): int => (int)(new Query())->from(Table::QUEUE)->where(['like', 'job', $iconSet->handle])->count();

    try {
        mkdir($root);
        expect($sets->saveIconSet($iconSet))->toBeTrue();
        $settings->iconSetsPath = $root;
        $cache->set('icon-picker:modified-time', 1);
        $jobs = $countJobs();

        // Reading the icon sets here is what stopped a reinstall, because the table doesn’t exist yet.
        $plugin->$property = $value;
        $plugin->getService()->checkToInvalidateCache();

        expect($countJobs())->toBe($jobs)
            ->and($cache->get('icon-picker:modified-time'))->toBe(1);

        // The change is still noticed once the install or update has finished.
        $plugin->$property = $previous[1];
        $plugin->getService()->checkToInvalidateCache();

        clearstatcache();
        expect($countJobs())->toBe($jobs + 1)
            ->and($cache->get('icon-picker:modified-time'))->toBe(filemtime($root));
    } finally {
        [$settings->iconSetsPath, $plugin->$property] = $previous;
        $cache->delete('icon-picker:modified-time');

        if ($saved = $sets->getIconSetByHandle($iconSet->handle)) {
            $sets->deleteIconSet($saved);
        }

        Craft::$app->getDb()->createCommand()->delete(Table::QUEUE, ['>', 'id', $lastJobId])->execute();
        FileHelper::removeDirectory($root);
    }
})->with([
    'during an install' => ['isInstalled', false],
    'while an update waits' => ['schemaVersion', '999.0.0'],
])->skip(fn() => !App::devMode(), 'The icons folder check only runs in dev mode.');
