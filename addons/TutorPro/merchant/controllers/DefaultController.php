<?php

namespace addons\TutorPro\merchant\controllers;

use Yii;
use yii\web\Controller;

/**
 * Class DefaultController
 * @package addons\TutorPro\merchant\controllers
 */
class DefaultController extends Controller
{
    /**
     * 首页
     *
     * @return string
     */
    public function actionIndex()
    {
        return $this->render('index');
    }
}
