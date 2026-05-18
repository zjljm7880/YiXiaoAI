<?php

namespace addons\TutorPro\api\controllers;

use Yii;
use addons\TutorPro\common\models\StudentReport;
use addons\TutorPro\common\models\StudentAnswer;
use addons\TutorPro\common\models\MistakeRecord;

/**
 * 学习报告控制器
 */
class ReportController extends BaseController
{
    protected $authMethods = ['daily', 'weekly', 'monthly', 'summary'];

    /**
     * 获取日报
     */
    public function actionDaily()
    {
        $userId = Yii::$app->user->id;
        $date = Yii::$app->request->get('date', date('Y-m-d'));

        $report = StudentReport::generateReport($userId, StudentReport::TYPE_DAILY, $date);

        return $this->formatReport($report);
    }

    /**
     * 获取周报
     */
    public function actionWeekly()
    {
        $userId = Yii::$app->user->id;
        $date = Yii::$app->request->get('date', date('Y-m-d'));

        $report = StudentReport::generateReport($userId, StudentReport::TYPE_WEEKLY, $date);

        return $this->formatReport($report);
    }

    /**
     * 获取月报
     */
    public function actionMonthly()
    {
        $userId = Yii::$app->user->id;
        $date = Yii::$app->request->get('date', date('Y-m-d'));

        $report = StudentReport::generateReport($userId, StudentReport::TYPE_MONTHLY, $date);

        return $this->formatReport($report);
    }

    /**
     * 获取汇总数据（包含改进对比）
     */
    public function actionSummary()
    {
        $userId = Yii::$app->user->id;
        $type = Yii::$app->request->get('type', 'weekly');

        $currentDate = date('Y-m-d');
        $currentReport = StudentReport::generateReport($userId, $type, $currentDate);

        // 获取上一周期的数据
        $lastDate = $this->getLastPeriodDate($currentDate, $type);
        $lastReport = StudentReport::generateReport($userId, $type, $lastDate);

        // 计算改进
        $improvement = 0;
        if ($lastReport && $lastReport->total_questions > 0) {
            $improvement = round($currentReport->accuracy_rate - $lastReport->accuracy_rate, 2);
        }

        // 获取薄弱知识点
        $summary = $currentReport->getSummary();
        $weakPoints = $summary['weak_points'] ?? [];

        // 获取知识点掌握度
        $knowledgeMastery = $this->getKnowledgeMastery($userId);

        return $this->success([
            'summary' => [
                'total_questions' => $currentReport->total_questions,
                'correct_count' => $currentReport->correct_count,
                'accuracy_rate' => $currentReport->accuracy_rate,
                'improvement' => $improvement,
                'weak_points' => $weakPoints
            ],
            'knowledge_mastery' => $knowledgeMastery,
            'report_date' => $currentReport->report_date,
            'period' => $type
        ]);
    }

    /**
     * 格式化报告输出
     */
    protected function formatReport($report)
    {
        if (!$report || $report->total_questions == 0) {
            return $this->success([
                'summary' => [
                    'total_questions' => 0,
                    'correct_count' => 0,
                    'accuracy_rate' => 0,
                    'weak_points' => []
                ],
                'report_date' => date('Y-m-d')
            ]);
        }

        $summary = $report->getSummary();

        return $this->success([
            'summary' => [
                'total_questions' => $report->total_questions,
                'correct_count' => $report->correct_count,
                'accuracy_rate' => $report->accuracy_rate,
                'weak_points' => $summary['weak_points'] ?? []
            ],
            'by_subject' => $summary['by_subject'] ?? [],
            'report_date' => $report->report_date
        ]);
    }

    /**
     * 获取上一周期日期
     */
    protected function getLastPeriodDate($currentDate, $type)
    {
        $timestamp = strtotime($currentDate);

        switch ($type) {
            case 'daily':
                return date('Y-m-d', strtotime('-1 day', $timestamp));
            case 'weekly':
                return date('Y-m-d', strtotime('-1 week', $timestamp));
            case 'monthly':
                return date('Y-m-d', strtotime('-1 month', $timestamp));
            default:
                return $currentDate;
        }
    }

    /**
     * 获取知识点掌握度
     */
    protected function getKnowledgeMastery($userId)
    {
        // 简化版本，实际应查询知识点掌握度表
        $answers = StudentAnswer::find()
            ->where(['user_id' => $userId])
            ->andWhere(['>=', 'submitted_at', strtotime('-30 days')])
            ->with('question')
            ->all();

        $mastery = [];
        $subjectStats = [];

        foreach ($answers as $answer) {
            $subject = $answer->question ? $answer->question->subject : 'unknown';
            if (!isset($subjectStats[$subject])) {
                $subjectStats[$subject] = ['total' => 0, 'correct' => 0];
            }
            $subjectStats[$subject]['total']++;
            if ($answer->is_correct) {
                $subjectStats[$subject]['correct']++;
            }
        }

        foreach ($subjectStats as $subject => $stats) {
            $mastery[] = [
                'name' => \addons\TutorPro\common\models\Question::$subjectMap[$subject] ?? $subject,
                'mastery_level' => $stats['total'] > 0
                    ? round($stats['correct'] / $stats['total'] * 100, 2)
                    : 0
            ];
        }

        return $mastery;
    }
}
