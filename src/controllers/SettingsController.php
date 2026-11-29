<?php
namespace verbb\iconpicker\controllers;

use verbb\iconpicker\IconPicker;
use verbb\iconpicker\models\Settings;
use verbb\iconpicker\utilities\CacheUtility;

use Craft;
use craft\web\Controller;

use yii\web\ForbiddenHttpException;
use yii\web\Response;

class SettingsController extends Controller
{
    // Public Methods
    // =========================================================================

    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }

        if ($action->id === 'clear-cache') {
            // Cache regeneration runs from the cache utility, so it follows the utility's own permission.
            $this->requirePostRequest();
            $this->requireCpRequest();

            if (!Craft::$app->getUtilities()->checkAuthorization(CacheUtility::class)) {
                throw new ForbiddenHttpException('User is not permitted to perform this action.');
            }

            return true;
        }

        // Settings templates use {% requireAdmin %}, so the actions must enforce the same.
        $this->requireAdmin();

        return true;
    }

    public function actionIndex(): Response
    {
        $settings = IconPicker::$plugin->getSettings();

        return $this->renderTemplate('icon-picker/settings/general', [
            'settings' => $settings,
        ]);
    }

    public function actionSaveSettings(): ?Response
    {
        $this->requirePostRequest();

        $request = Craft::$app->getRequest();

        /* @var Settings $settings */
        $settings = IconPicker::$plugin->getSettings();
        $settings->setAttributes($request->getParam('settings'), false);

        if (!$settings->validate()) {
            Craft::$app->getSession()->setError(Craft::t('icon-picker', 'Couldn’t save settings.'));

            Craft::$app->getUrlManager()->setRouteParams([
                'settings' => $settings,
            ]);

            return null;
        }

        $pluginSettingsSaved = Craft::$app->getPlugins()->savePluginSettings(IconPicker::$plugin, $settings->toArray());

        if (!$pluginSettingsSaved) {
            Craft::$app->getSession()->setError(Craft::t('icon-picker', 'Couldn’t save settings.'));

            Craft::$app->getUrlManager()->setRouteParams([
                'settings' => $settings,
            ]);

            return null;
        }

        Craft::$app->getSession()->setNotice(Craft::t('icon-picker', 'Settings saved.'));

        return $this->redirectToPostedUrl();
    }

    public function actionClearCache(): Response
    {
        IconPicker::$plugin->getService()->clearAndRegenerateCache();

        Craft::$app->getSession()->setNotice(Craft::t('icon-picker', 'Icon set cache re-generation started.'));

        return $this->redirectToPostedUrl();
    }

}
