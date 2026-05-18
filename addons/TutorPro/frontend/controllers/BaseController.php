<?php

namespace addons\TutorPro\frontend\controllers;

use Yii;
use common\controllers\AddonsController;

/**
 * 前台基础控制器
 *
 * Class BaseController
 * @package addons\TutorPro\frontend\controllers
 */
class BaseController extends AddonsController
{
    /**
     * @var string
     */
    public $layout = "@addons/TutorPro/frontend/views/layouts/main";
    
    /**
     * 获取当前用户ID
     *
     * @return int|string
     */
    protected function getUserId()
    {
        return Yii::$app->user->id ?? 0;
    }
    
    /**
     * 检查是否已登录
     *
     * @return bool
     */
    protected function checkLogin()
    {
        if (Yii::$app->user->isGuest) {
            return false;
        }
        return true;
    }
}
