<?php

namespace addons\TutorPro\api\controllers;

use Yii;

/**
 * API基类控制器
 */
class BaseController extends \yii\rest\Controller
{
    /**
     * 需要认证的方法
     */
    protected $authMethods = [];

    /**
     * 初始化
     */
    public function init()
    {
        parent::init();

        // 允许跨域
        Yii::$app->response->headers->set('Access-Control-Allow-Origin', '*');
        Yii::$app->response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
        Yii::$app->response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization');
    }

    /**
     * 行为控制
     */
    public function behaviors()
    {
        $behaviors = parent::behaviors();

        // 移除默认的认证
        unset($behaviors['authenticator']);

        // 添加自定义认证
        $behaviors['authenticator'] = [
            'class' => \yii\filters\auth\QueryParamAuth::className(),
            'tokenParam' => 'access_token',
            'optional' => []
        ];

        return $behaviors;
    }

    /**
     * 返回成功
     */
    protected function success($data = [], $message = '操作成功')
    {
        return [
            'code' => 0,
            'message' => $message,
            'data' => $data
        ];
    }

    /**
     * 返回错误
     */
    protected function error($message = '操作失败', $code = 400)
    {
        Yii::$app->response->statusCode = $code;
        return [
            'code' => $code,
            'message' => $message,
            'data' => null
        ];
    }

    /**
     * OPTIONS请求处理
     */
    public function actionOptions()
    {
        Yii::$app->response->statusCode = 200;
        return '';
    }
}
