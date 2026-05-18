<?php

namespace addons\TutorPro\api\modules\v1\controllers;

use Yii;
use common\helpers\ResultHelper;

/**
 * Class DefaultController
 * @package addons\TutorPro\api\modules\v1\controllers
 */
class DefaultController extends \yii\rest\Controller
{
    /**
     * 检查服务状态
     *
     * @return array
     */
    public function actionIndex()
    {
        return ResultHelper::json(200, '教师辅助系统 API 服务正常', [
            'version' => '1.0.0',
            'server_time' => time(),
        ]);
    }
}
