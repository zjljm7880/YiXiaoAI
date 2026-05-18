<?php

namespace addons\TutorPro\backend\assets;

use yii\web\AssetBundle;

/**
 * TutorPro 后端资源包
 * 提供现代化的界面样式
 *
 * @package addons\TutorPro\backend\assets
 */
class TutorProAsset extends AssetBundle
{
    public $sourcePath = '@addons/TutorPro/backend/assets';

    public $css = [
        'tutor-pro.css',
    ];

    public $js = [
    ];

    public $depends = [
        'yii\web\YiiAsset',
    ];
}
