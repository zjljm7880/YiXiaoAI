<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use common\controllers\AddonsController;

/**
 * Class BaseController
 * @package addons\TutorPro\backend\controllers
 */
class BaseController extends AddonsController
{
    /**
     * 返回模型
     *
     * @param string $modelClass
     * @param string|int $id
     * @return mixed
     * @throws \yii\web\NotFoundHttpException
     */
    protected function findModel($modelClass, $id)
    {
        $class = "addons\\TutorPro\\common\\models\\{$modelClass}";
        
        if (class_exists($class) && ($model = $class::findOne($id)) !== null) {
            return $model;
        }
        
        throw new \yii\web\NotFoundHttpException('请求的内容不存在');
    }
}
