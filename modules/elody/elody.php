<?php

namespace modules\elody;

use Craft;
use yii\base\Module as BaseModule;
use craft\services\Fields;
use craft\web\UrlManager;
use craft\events\RegisterUrlRulesEvent;
use craft\web\View;
use yii\base\Event;

/**
 * elody module
 *
 * @method static elody getInstance()
 */
class elody extends BaseModule
{
    public function init(): void
    {
        Craft::setAlias('@modules/elody', __DIR__);

        // Set the controllerNamespace based on whether this is a console or web request
        if (Craft::$app->request->isConsoleRequest) {
            $this->controllerNamespace = 'modules\\elody\\console\\controllers';
        } else {
            $this->controllerNamespace = 'modules\\elody\\controllers';
        }

        parent::init();

        $this->attachEventHandlers();

        // Any code that creates an element query or loads Twig should be deferred until
        // after Craft is fully initialized, to avoid conflicts with other plugins/modules
        Craft::$app->onInit(function() {
            // ...
        });
    }

    private function attachEventHandlers(): void
    {
        // 1) CP route for AJAX search in Elody
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            static function(RegisterUrlRulesEvent $event) {
                // maps to modules\elody\controllers\ElodyController::actionSearch()
                $event->rules['elody/search'] = 'elody/elody/search';
                $event->rules['elody/manifest'] = 'elody/elody/manifest';
            }
        );

        // 2) Register the custom field type so it appears in Settings → Fields
        Event::on(
            Fields::class,
            Fields::EVENT_REGISTER_FIELD_TYPES,
            static function($event) {
                $event->types[] = \modules\elody\fields\ElodyPickerField::class;
            }
        );

        // 3) Make the module's CP templates available under the `elody/` namespace
        Event::on(
            View::class,
            View::EVENT_REGISTER_CP_TEMPLATE_ROOTS,
            static function($event) {
                $event->roots['elody'] = __DIR__ . '/templates';
            }
        );
    }
}
