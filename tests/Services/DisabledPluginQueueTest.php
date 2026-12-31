<?php

declare(strict_types=1);

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\queue\jobs\GenerateIconSetCache;

// Craft doesn’t load a disabled plugin, so it has no instance or translations.
function whileIconPickerIsDisabled(Closure $callback): mixed
{
    $plugin = IconPicker::$plugin;
    $i18n = Craft::$app->getI18n();
    $translations = $i18n->translations['icon-picker'];

    IconPicker::$plugin = null;
    unset($i18n->translations['icon-picker']);

    try {
        return $callback();
    } finally {
        IconPicker::$plugin = $plugin;
        $i18n->translations['icon-picker'] = $translations;
    }
}

it('keeps a waiting job without stopping the queue while Icon Picker is disabled', function(string $jobClass, array $config, string $description) {
    $queue = Craft::$app->getQueue();
    $job = new $jobClass($config);
    $id = $queue->push($job);

    try {
        expect($job->getDescription())->toBe($description);

        whileIconPickerIsDisabled(function() use ($queue, $id, $description) {
            expect($queue->getJobDetails($id)['job']->getDescription())->toBe($description)
                // An error while Craft names the job is thrown from here, and ends the whole run.
                ->and($queue->executeJob($id))->toBeTrue()
                ->and($queue->isFailed($id))->toBeTrue('The job is kept, so it can be retried once Icon Picker is enabled.');
        });
    } finally {
        $queue->release($id);
    }
})->with([
    'icon cache' => [GenerateIconSetCache::class, ['iconSetUid' => 'missing', 'iconSetHandle' => 'arrows'], 'Generating icon cache for "arrows"'],
]);
