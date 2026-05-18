<?php

namespace api\modules\v1\controllers\tutor;

use api\controllers\OnAuthController;
use Yii;
use common\helpers\ResultHelper;

/**
 * 个人中心API
 *
 * Class MemberController
 * @package api\modules\v1\controllers\tutor
 */
class MemberController extends OnAuthController
{
    public $modelClass = '';

    /**
     * 不用进行登录验证
     * @var array
     */
    protected $authOptional = ['login', 'register', 'info'];

    /**
     * 获取用户信息
     */
    public function actionInfo()
    {
        return [
            'id' => 1,
            'username' => 'student001',
            'nickname' => '张小明',
            'avatar' => '/images/avatar/default.jpg',
            'role' => 'student',
            'grade' => '三年级',
            'school' => 'XX小学',
            'points' => 1250,
            'level' => 5,
            'badges' => ['学习达人', '作业小能手', '连续打卡7天'],
            'stats' => [
                'total_corrections' => 156,
                'total_mistakes' => 23,
                'total_reviews' => 89,
                'correct_rate' => 0.85,
            ],
            'created_at' => '2026-01-01 08:00:00',
        ];
    }

    /**
     * 更新用户信息
     */
    public function actionUpdate()
    {
        $post = Yii::$app->request->post();
        
        return ResultHelper::json(200, '更新成功', [
            'nickname' => $post['nickname'] ?? '张小明',
        ]);
    }

    /**
     * 登录
     */
    public function actionLogin()
    {
        $post = Yii::$app->request->post();
        
        if (empty($post['username']) || empty($post['password'])) {
            return ResultHelper::json(422, '请输入用户名和密码');
        }

        // 模拟登录
        return ResultHelper::json(200, '登录成功', [
            'token' => 'mock_token_' . time(),
            'user' => [
                'id' => 1,
                'username' => $post['username'],
                'nickname' => '张小明',
                'role' => 'student',
            ],
        ]);
    }

    /**
     * 获取学习设置
     */
    public function actionSettings()
    {
        return [
            'notifications' => true,
            'sound_effects' => true,
            'auto_review' => true,
            'review_reminder' => '09:00',
            'grade' => '三年级',
            'subjects' => ['数学', '语文', '英语'],
        ];
    }

    /**
     * 更新设置
     */
    public function actionUpdateSettings()
    {
        $post = Yii::$app->request->post();
        
        return ResultHelper::json(200, '设置已更新');
    }
}
