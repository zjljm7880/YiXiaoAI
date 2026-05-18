<?php

namespace addons\TutorPro\api\modules\v1\controllers;

use Yii;
use common\helpers\ResultHelper;

/**
 * 学生学习报告API
 * 数据表：rf_addon_tutor_report
 * 实际字段：id, user_id, type, report_date, total_questions, correct_count, accuracy_rate, summary_data, created_at
 * 
 * @package addons\TutorPro\api\modules\v1\controllers
 */
class StudyReportController extends \yii\rest\ActiveController
{
    public $modelClass = '';
    
    /**
     * 获取报告列表
     * GET /v1/tutor/study-report/list?user_id=9&page=1&page_size=20
     */
    public function actionList()
    {
        // 兼容前端发送的 student_id 和后端期望的 user_id
        $userId = (int) Yii::$app->request->get('user_id', 0);
        if ($userId <= 0) {
            $userId = (int) Yii::$app->request->get('student_id', 0);
        }
        $page = (int) Yii::$app->request->get('page', 1);
        $pageSize = min((int) Yii::$app->request->get('page_size', 20), 50);
        $offset = ($page - 1) * $pageSize;
        
        $db = Yii::$app->db;
        $tableName = 'rf_addon_tutor_report';
        
        // 构建查询
        $query = (new \yii\db\Query())
            ->from($tableName)
            ->orderBy('created_at DESC')
            ->limit($pageSize)
            ->offset($offset);
        
        if ($userId > 0) {
            $query->where(['user_id' => $userId]);
        }
        
        $rows = $query->all();
        
        $list = [];
        foreach ($rows as $row) {
            $list[] = $this->formatReportRow($row);
        }
        
        // 获取总数
        $countQuery = (new \yii\db\Query())
            ->from($tableName);
        if ($userId > 0) {
            $countQuery->where(['user_id' => $userId]);
        }
        $total = $countQuery->count();
        
        return ResultHelper::json(200, 'ok', [
            'list' => $list,
            'pagination' => [
                'page' => $page,
                'pageSize' => $pageSize,
                'total' => (int) $total,
            ],
        ]);
    }
    
    /**
     * 获取报告详情
     * GET /v1/tutor/study-report/view?id=6
     */
    public function actionView()
    {
        $id = (int) Yii::$app->request->get('id', 0);
        if ($id <= 0) {
            return ResultHelper::json(422, '请提供报告ID');
        }
        
        $row = (new \yii\db\Query())
            ->from('rf_addon_tutor_report')
            ->where(['id' => $id])
            ->one();
        
        if (!$row) {
            return ResultHelper::json(404, '报告不存在');
        }
        
        return ResultHelper::json(200, 'ok', $this->formatReportRow($row));
    }
    
    /**
     * 生成报告（示例接口）
     * POST /v1/tutor/study-report/generate
     */
    public function actionGenerate()
    {
        $userId = (int) Yii::$app->request->post('user_id', 0);
        $reportType = Yii::$app->request->post('type', 'daily');
        
        if ($userId <= 0) {
            return ResultHelper::json(422, '请提供用户ID');
        }
        
        // TODO: 调用报告生成服务
        return ResultHelper::json(200, '报告生成请求已提交', [
            'status' => 'pending',
        ]);
    }
    
    /**
     * 标记已读
     * POST /v1/tutor/study-report/mark-read
     */
    public function actionMarkRead()
    {
        // 注意：当前表结构没有 read_status/read_at 字段
        // 如需支持，需要添加数据库字段
        return ResultHelper::json(200, '功能开发中');
    }
    
    /**
     * 学生列表（简化版）
     * GET /v1/tutor/study-report/student-list?student_id=9
     */
    public function actionStudentList()
    {
        $studentId = (int) Yii::$app->request->get('student_id', 0);
        
        if ($studentId <= 0) {
            return ResultHelper::json(422, '请提供学生ID');
        }
        
        // 重定向到 list 接口
        return $this->actionList();
    }
    
    /**
     * 格式化报告数据行
     * 适配数据库字段与前端期望的字段结构
     */
    private function formatReportRow($row)
    {
        // 解析 summary_data
        $summaryData = $row['summary_data'] ?? '';
        if (is_string($summaryData) && !empty($summaryData)) {
            $summaryData = json_decode($summaryData, true) ?: [];
        }
        if (!is_array($summaryData)) {
            $summaryData = [];
        }
        
        // 提取 AI 分析数据（兼容新旧格式）
        $aiAnalysis = $summaryData['ai_analysis'] ?? [];
        
        // 获取正确率（数据库是 accuracy_rate，前端期望 accuracy）
        $accuracyRate = (float) ($row['accuracy_rate'] ?? 0);
        $accuracy = (int) $accuracyRate; // 转换为整数百分比
        
        // 获取学生姓名
        $studentName = $summaryData['student_name'] ?? '';
        if (empty($studentName) && !empty($row['user_id'])) {
            // 可选：从 rf_member 表查询学生姓名
            $member = (new \yii\db\Query())
                ->from('rf_member')
                ->where(['id' => $row['user_id']])
                ->one();
            $studentName = $member['realname'] ?? '';
        }
        
        // 获取错误类型
        $errorTypes = $aiAnalysis['error_types'] ?? [];
        if (empty($errorTypes) && isset($summaryData['error_types'])) {
            $errorTypes = $summaryData['error_types'];
        }
        
        // 获取薄弱科目
        $weakSubjects = $aiAnalysis['weak_subjects'] ?? [];
        if (empty($weakSubjects) && isset($summaryData['weak_subjects'])) {
            $weakSubjects = $summaryData['weak_subjects'];
        }
        
        // 获取建议（多种可能的字段名）
        $suggestions = $aiAnalysis['improvement_suggestions'] ?? [];
        if (empty($suggestions)) {
            $suggestions = $summaryData['suggestions'] ?? [];
        }
        // 如果是字符串，转为数组
        if (is_string($suggestions)) {
            $suggestions = $suggestions ? [$suggestions] : [];
        }
        
        // 获取总结
        $summary = $aiAnalysis['summary'] ?? '';
        if (empty($summary)) {
            $summary = $summaryData['summary'] ?? '';
        }
        
        // 获取掌握情况
        $masteredCount = $summaryData['mastered_count'] ?? 0;
        $unmasteredCount = $summaryData['unmastered_count'] ?? 0;
        $totalMistakes = $summaryData['total_mistakes'] ?? 0;
        
        // 如果没有掌握数据，从正确率推算
        if ($masteredCount == 0 && $unmasteredCount == 0) {
            $totalQuestions = (int) ($row['total_questions'] ?? 0);
            $correctCount = (int) ($row['correct_count'] ?? 0);
            if ($totalQuestions > 0) {
                $masteredCount = $correctCount;
                $unmasteredCount = $totalQuestions - $correctCount;
            }
        }
        
        // 生成报告编号
        $reportNo = $row['report_no'] ?? '';
        if (empty($reportNo)) {
            $reportNo = 'RPT' . str_pad($row['id'], 6, '0', STR_PAD_LEFT);
        }
        
        return [
            'id' => $row['id'],
            'report_no' => $reportNo,
            'report_type' => $this->getReportType($row['type'] ?? 'daily'),
            'report_type_text' => $this->getTypeName($row['type'] ?? 'daily'),
            'report_date' => !empty($row['report_date']) ? $row['report_date'] : (!empty($row['created_at']) ? date('Y-m-d', $row['created_at']) : ''),
            // 兼容前端字段名
            'accuracy' => $accuracy,
            'accuracy_rate' => $accuracyRate,
            'total_questions' => (int) ($row['total_questions'] ?? 0),
            'correct_count' => (int) ($row['correct_count'] ?? 0),
            'total_practices' => $summaryData['total_practices'] ?? 0,
            'total_mistakes' => $totalMistakes,
            'mastered_count' => $masteredCount,
            'unmastered_count' => $unmasteredCount,
            'student_id' => $row['user_id'] ?? 0,
            'student_name' => $studentName,
            'grade_level' => $summaryData['grade_level'] ?? '',
            // AI 分析字段
            'summary' => $summary,
            'error_types' => $errorTypes,
            'weak_subjects' => $weakSubjects,
            'suggestions' => $suggestions,
            'ai_analysis' => $aiAnalysis,
            'ai_report' => $summaryData['ai_report'] ?? '',
            'mastery_summary' => $summaryData['mastery_summary'] ?? '',
            'read_status' => 0, // 当前表结构没有此字段
            'created_at' => !empty($row['created_at']) ? date('Y-m-d H:i', $row['created_at']) : '',
            'generated_at' => $summaryData['generated_at'] ?? '',
        ];
    }
    
    /**
     * 获取报告类型名称
     */
    private function getTypeName($type)
    {
        $names = [
            'daily' => '日报',
            'weekly' => '周报',
            'monthly' => '月报',
            'practice' => '练习报告',
            '1' => '日报',
            '2' => '周报',
            '3' => '月报',
        ];
        return $names[$type] ?? '报告';
    }
    
    /**
     * 获取报告类型数值
     */
    private function getReportType($type)
    {
        $typeMap = [
            'daily' => 1,
            'weekly' => 2,
            'monthly' => 3,
            'practice' => 1,
            '1' => 1,
            '2' => 2,
            '3' => 3,
        ];
        return $typeMap[$type] ?? 1;
    }
}
