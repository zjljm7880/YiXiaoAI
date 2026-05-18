<?php

namespace addons\TutorPro\backend;

use Yii;
use yii\base\BootstrapInterface;

/**
 * 后台引导程序
 *
 * @package addons\TutorPro\backend
 */
class Bootstrap implements BootstrapInterface
{
    /**
     * @param \yii\web\Application $app
     */
    public function bootstrap($app)
    {
        // 添加控制器命名空间
        $app->controllerMap = array_merge($app->controllerMap, [
            // 自定义控制器映射
        ]);
    }
}
