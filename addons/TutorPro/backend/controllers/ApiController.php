<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use addons\TutorPro\common\services\EduTutorService;

/**
 * API控制器 - 处理EduTutor服务调用
 *
 * @package addons\TutorPro\backend\controllers
 */
class ApiController extends BaseController
{
    /**
     * 试卷切题API
     *
     * @return array
     */
    public function actionCutQuestions()
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        
        $imageUrl = Yii::$app->request->post('image_url');
        
        if (empty($imageUrl)) {
            return [
                'success' => false,
                'message' => '请提供图片URL',
            ];
        }
        
        try {
            $result = EduTutorService::cutQuestions($imageUrl, true, true);
            
            return [
                'success' => true,
                'data' => $result,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * 解题辅导API
     *
     * @return array
     */
    public function actionAnswer()
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        
        $question = Yii::$app->request->post('question');
        $imageUrl = Yii::$app->request->post('image_url');
        $grade = Yii::$app->request->post('grade', 8);
        $subject = Yii::$app->request->post('subject', '数学');
        
        if (empty($question) && empty($imageUrl)) {
            return [
                'success' => false,
                'message' => '请提供题目内容或图片',
            ];
        }
        
        try {
            $result = EduTutorService::answer($question, $imageUrl, $grade, $subject);
            
            return [
                'success' => true,
                'answer' => $result['answer'],
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * 连接测试
     *
     * @return array
     */
    public function actionTest()
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        
        return EduTutorService::testConnection();
    }
}
