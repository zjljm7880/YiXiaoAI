<?php

namespace addons\TutorPro\frontend\controllers;

use Yii;

/**
 * 个人中心控制器
 *
 * Class MemberController
 * @package addons\TutorPro\frontend\controllers
 */
class MemberController extends BaseController
{
    /**
     * 个人中心首页
     *
     * @return string
     */
    public function actionIndex()
    {
        $user = Yii::$app->user->identity;
        
        return $this->render('index', [
            'user' => $user,
        ]);
    }

    /**
     * 设置页面
     *
     * @return string
     */
    public function actionSetting()
    {
        return $this->render('setting');
    }

    /**
     * 关于页面
     *
     * @return string
     */
    public function actionAbout()
    {
        return $this->render('about');
    }
}
