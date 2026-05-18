<?php

namespace addons\TutorPro\html5\controllers;

use Yii;
use yii\web\Controller;

/**
 * Class DefaultController
 * @package addons\TutorPro\html5\controllers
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
