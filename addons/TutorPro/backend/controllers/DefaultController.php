<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use yii\data\Pagination;
use common\helpers\ResultHelper;

/**
 * Class DefaultController
 * @package addons\TutorPro\backend\controllers
 */
class DefaultController extends BaseController
{
    /**
     * 首页
     *
     * @return string
     */
    public function actionIndex()
    {
        // 获取统计数据
        $stats = $this->getStats();
        
        return $this->render('index', [
            'stats' => $stats,
        ]);
    }

    /**
     * 获取统计数据
     *
     * @return array
     */
    protected function getStats()
    {
        $connection = Yii::$app->db;
        
        // 总题目数
        $questionCount = $connection->createCommand("SELECT COUNT(*) FROM {{%tutor_question}}")->queryScalar();
        
        // 总批改数
        $answerCount = $connection->createCommand("SELECT COUNT(*) FROM {{%tutor_student_answer}}")->queryScalar();
        
        // 正确数
        $correctCount = $connection->createCommand("SELECT COUNT(*) FROM {{%tutor_student_answer}} WHERE is_correct = 1")->queryScalar();
        
        // 错题数
        $mistakeCount = $connection->createCommand("SELECT COUNT(*) FROM {{%tutor_mistake}} WHERE is_mastered = 0")->queryScalar();
        
        // 今日新增
        $today = strtotime(date('Y-m-d'));
        $todayAnswerCount = $connection->createCommand("SELECT COUNT(*) FROM {{%tutor_student_answer}} WHERE created_at >= :today", [':today' => $today])->queryScalar();
        
        return [
            'question_count' => $questionCount ?? 0,
            'answer_count' => $answerCount ?? 0,
            'correct_rate' => $answerCount > 0 ? round($correctCount / $answerCount * 100, 1) : 0,
            'mistake_count' => $mistakeCount ?? 0,
            'today_count' => $todayAnswerCount ?? 0,
        ];
    }
}
