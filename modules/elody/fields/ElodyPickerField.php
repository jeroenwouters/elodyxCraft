<?php
namespace modules\elody\fields;

use Craft;
use craft\base\ElementInterface;
use craft\base\Field;
use craft\helpers\Html;
use modules\elody\web\assets\ElodyPickerAsset;

class ElodyPickerField extends Field
{
    public static function displayName(): string
    {
        return 'Elody Picker';
    }

    public function getInputHtml(mixed $value, ?ElementInterface $element = null): string
    {
        $view = Craft::$app->getView();

        // 1️⃣ Laad je eigen asset bundle (met elody-picker.js enz.)
        $view->registerAssetBundle(ElodyPickerAsset::class);

        // 2️⃣ Registreer de Mirador library via CDN
        $view->registerJsFile(
            'https://unpkg.com/mirador@latest/dist/mirador.min.js',
            ['defer' => true]
        );

        // 3️⃣ Render het Twig-template
        $id = Html::id($this->handle);
        $name = $this->handle;

        return $view->renderTemplate('elody/fields/picker.twig', [
            'id' => $id,
            'name' => $name,
            'value' => (string)$value,
        ]);
    }
}