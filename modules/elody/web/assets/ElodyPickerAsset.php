<?php
namespace modules\elody\web\assets;

use craft\web\AssetBundle;

class ElodyPickerAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/dist';
        $this->js = ['elody-picker.js'];
        $this->css = ['elody-picker.css'];
        parent::init();
    }
}