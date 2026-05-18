<?php

namespace api\modules\v1\controllers\tutor;

use api\controllers\OnAuthController;
use Yii;
use common\helpers\ResultHelper;
use addons\TutorPro\common\services\QianfanService;

/**
 * 学习报告API
 * 
 * 功能：
 * 1. 生成学习报告（练习完成后自动生成）
 * 2. 查询报告列表
 * 3. 查看报告详情
 * 4. 标记已读
 *
 * 数据库表：rf_addon_tutor_report
 * 字段：id, user_id, type, report_date, total_questions, correct_count, accuracy_rate, summary_data, created_at
 *
 * Class StudyReportController
 * @package api\modules\v1\controllers\tutor
 */
class StudyReportController extends OnAuthController
{
    public $modelClass = '';

    /**
     * 不用检验Token的Action
     * @var array
     */
    protected $authOptional = ['list', 'view', 'student-list', 'generate', 'mark-read', 'ai-analyze'];

    /**
     * 获取报告列表
     * GET /v1/tutor/study-report/list?student_id=xxx
     */
    public function actionList()
    {
        $studentId = (int) Yii::$app->request->get('student_id', 0);
        $reportType = Yii::$app->request->get('report_type', '');
        $page = (int) Yii::$app->request->get('page', 1);
        $pageSize = min((int) Yii::$app->request->get('page_size', 10), 50);
        
        if ($studentId <= 0) {
            return ResultHelper::json(422, '请提供学生ID');
        }

        $db = Yii::$app->db;
        $tableName = 'rf_addon_tutor_report';

        $whereParts = ['user_id = :sid'];
        $params = [':sid' => $studentId];
        
        if ($reportType !== '') {
            $whereParts[] = 'type = :type';
            $params[':type'] = $reportType;
        }

        $whereStr = implode(' AND ', $whereParts);
        $offset = ($page - 1) * $pageSize;

        // 查询列表 - 使用实际存在的字段
        $rows = $db->createCommand("
            SELECT id, user_id, type, report_date, total_questions, 
                   correct_count, accuracy_rate, summary_data, created_at
            FROM {$tableName}
            WHERE {$whereStr}
            ORDER BY created_at DESC
            LIMIT {$pageSize} OFFSET {$offset}
        ", $params)->queryAll();

        $total = (int) $db->createCommand("SELECT COUNT(*) FROM {$tableName} WHERE {$whereStr}", $params)->queryScalar();

        $list = [];
        foreach ($rows as $row) {
            $list[] = $this->formatReportData($row);
        }

        return ResultHelper::json(200, 'ok', [
            'list' => $list,
            'pagination' => [
                'page' => $page,
                'pageSize' => $pageSize,
                'total' => $total,
            ],
        ]);
    }

    /**
     * 查看报告详情
     * GET /v1/tutor/study-report/view?id=xxx
     * @param int|null $id 报告ID（可选，从GET参数获取）
     */
    public function actionView($id = null)
    {
        // 兼容两种调用方式：/view?id=xxx 或 /view/123
        if ($id === null) {
            $id = (int) Yii::$app->request->get('id', 0);
        }
        $id = (int) $id;
        if ($id <= 0) {
            return ResultHelper::json(422, '请提供报告ID');
        }

        $db = Yii::$app->db;
        $row = $db->createCommand("SELECT * FROM rf_addon_tutor_report WHERE id = :id", [':id' => $id])->queryOne();

        if (!$row) {
            return ResultHelper::json(404, '报告不存在');
        }

        return ResultHelper::json(200, 'ok', $this->formatReportData($row));
    }

    /**
     * 生成学习报告
     * POST /v1/tutor/study-report/generate
     */
    /**
     * 生成学习报告（AI智能分析）
     * POST /v1/tutor/study-report/generate
     */
    public function actionGenerate()
    {
        $studentId = (int) Yii::$app->request->post('student_id', 0);
        $reportTypeRaw = Yii::$app->request->post('report_type', 'daily');
        
        // 类型映射：前端传数字，后端用字符串
        $typeMap = [1 => 'daily', 2 => 'weekly', 3 => 'monthly'];
        $reportType = is_numeric($reportTypeRaw) ? ($typeMap[$reportTypeRaw] ?? 'daily') : $reportTypeRaw;

        if ($studentId <= 0) {
            return ResultHelper::json(422, '请提供学生ID');
        }

        $db = Yii::$app->db;
        $now = time();
        $today = date('Y-m-d');

        // 检查今天是否已有该类型报告
        $existing = $db->createCommand(
            "SELECT id FROM rf_addon_tutor_report WHERE user_id = :sid AND type = :type AND report_date = :date",
            [':sid' => $studentId, ':type' => $reportType, ':date' => $today]
        )->queryOne();

        if ($existing) {
            return ResultHelper::json(200, '今日报告已存在', ['id' => $existing['id']]);
        }

        // 获取学生的错题数据（最近30天）
        $startTime = $now - 86400 * 30;
        $mistakes = $db->createCommand("
            SELECT id, subject, grade_level, question_content, 
                   student_answer, correct_answer, reason, mistake_count
            FROM rf_addon_tutor_mistake
            WHERE student_id = :sid AND created_at >= :start
            ORDER BY mistake_count DESC, created_at DESC
            LIMIT 20
        ", [':sid' => $studentId, ':start' => $startTime])->queryAll();

        // 获取学生基本信息
        $student = $db->createCommand(
            "SELECT name, grade FROM rf_addon_tutor_student WHERE id = :id",
            [':id' => $studentId]
        )->queryOne();

        $studentName = $student['name'] ?? '学生';
        $gradeLevel = $this->getGradeText($student['grade'] ?? 1);

        // 统计基础数据
        $totalQuestions = count($mistakes);
        $totalMistakes = $totalQuestions;

        try {
            // 调用千帆API生成AI分析
            $service = new QianfanService();
            
            $mistakesData = [
                'total_mistakes' => $totalMistakes,
            ];
            
            $studentInfo = [
                'name' => $studentName,
                'grade_level' => $gradeLevel,
            ];

            // 调用千帆生成分析报告
            $aiAnalysis = $service->generateReportAnalysis($mistakes, $studentInfo);

            // 构建 summary_data
            $summaryData = json_encode([
                'total_mistakes' => $totalMistakes,
                'student_name' => $studentName,
                'grade_level' => $gradeLevel,
                'ai_analysis' => $aiAnalysis,
                'generated_at' => date('Y-m-d H:i:s'),
            ], JSON_UNESCAPED_UNICODE);

            // 保存报告
            $db->createCommand()->insert('rf_addon_tutor_report', [
                'user_id' => $studentId,
                'type' => $reportType,
                'report_date' => $today,
                'total_questions' => $totalQuestions,
                'correct_count' => 0,
                'accuracy_rate' => 0,
                'summary_data' => $summaryData,
                'created_at' => $now,
            ])->execute();

            $reportId = $db->getLastInsertID();

            return ResultHelper::json(200, 'AI学习报告生成成功', [
                'id' => $reportId,
                'ai_analysis' => $aiAnalysis,
            ]);

        } catch (\Exception $e) {
            Yii::error('AI报告生成失败: ' . $e->getMessage(), __METHOD__);
            return ResultHelper::json(500, 'AI报告生成失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取年级文本
     */
    private function getGradeText($gradeLevel)
    {
        $grades = [1 => '一年级', 2 => '二年级', 3 => '三年级', 4 => '四年级', 
                   5 => '五年级', 6 => '六年级', 7 => '七年级', 8 => '八年级', 
                   9 => '九年级', 10 => '高一', 11 => '高二', 12 => '高三'];
        return $grades[$gradeLevel] ?? '初中';
    }

    /**
     * AI分析报告（使用千帆大模型）
     * 根据学生的错题数据，生成错误类型总结和改进步伐
     *
     * POST /v1/tutor/study-report/ai-analyze
     */
    public function actionAiAnalyze()
    {
        $studentId = (int) Yii::$app->request->post('student_id', 0);

        if ($studentId <= 0) {
            return ResultHelper::json(422, '请提供学生ID');
        }

        $db = Yii::$app->db;

        // 获取学生的错题数据（最近30天的未掌握错题）
        $startTime = time() - 86400 * 30;
        $mistakes = $db->createCommand("
            SELECT id, subject, question_content, student_answer, correct_answer, reason, mistake_count
            FROM rf_addon_tutor_mistake
            WHERE student_id = :sid AND created_at >= :start AND mastered = 0
            ORDER BY mistake_count DESC, created_at DESC
            LIMIT 20
        ", [':sid' => $studentId, ':start' => $startTime])->queryAll();

        if (empty($mistakes)) {
            return ResultHelper::json(200, 'ok', [
                'message' => '暂无未掌握的错题数据',
                'analysis' => null,
            ]);
        }

        try {
            $service = new QianfanService();

            // 准备数据
            $mistakesData = [
                'total_mistakes' => count($mistakes),
            ];

            $studentInfo = [
                'name' => '',
                'grade_level' => '初中',
            ];

            // 调用千帆生成分析
            $analysis = $service->generateReportAnalysis($mistakes, $studentInfo);

            return ResultHelper::json(200, 'ok', [
                'student_id' => $studentId,
                'student_name' => $studentInfo['name'],
                'mistakes_count' => count($mistakes),
                'analysis' => $analysis,
            ]);

        } catch (\Exception $e) {
            Yii::error('AI分析报告失败: ' . $e->getMessage(), __METHOD__);
            return ResultHelper::json(500, 'AI分析失败: ' . $e->getMessage());
        }
    }

    /**
     * 标记报告已读
     * POST /v1/tutor/study-report/mark-read
     */
    public function actionMarkRead()
    {
        $id = (int) Yii::$app->request->post('id', 0);
        
        if ($id <= 0) {
            return ResultHelper::json(422, '请提供报告ID');
        }

        // 注意：该表没有 read_status 字段，这里只返回成功
        return ResultHelper::json(200, '标记成功');
    }

    /**
     * 获取学生报告列表（简化版，供学生端使用）
     * GET /v1/tutor/study-report/student-list?student_id=xxx
     */
    public function actionStudentList()
    {
        $studentId = (int) Yii::$app->request->get('student_id', 0);
        
        if ($studentId <= 0) {
            return ResultHelper::json(422, '请提供学生ID');
        }

        $rows = Yii::$app->db->createCommand("
            SELECT id, type, report_date, total_questions, correct_count, accuracy_rate, created_at
            FROM rf_addon_tutor_report
            WHERE user_id = :sid
            ORDER BY created_at DESC
            LIMIT 20
        ", [':sid' => $studentId])->queryAll();

        $list = [];
        foreach ($rows as $row) {
            $summary = [];
            if (!empty($row['summary_data'])) {
                $summary = @json_decode($row['summary_data'], true) ?: [];
            }
            $list[] = [
                'id' => $row['id'],
                'type' => $row['type'],
                'type_text' => $this->getReportTypeText($row['type']),
                'report_date' => $row['report_date'],
                'total_questions' => $row['total_questions'],
                'correct_count' => $row['correct_count'],
                'accuracy_rate' => (float) $row['accuracy_rate'],
                'summary_data' => $summary,
                'created_at' => $row['created_at'] ? date('Y-m-d H:i', $row['created_at']) : '',
            ];
        }

        return ResultHelper::json(200, 'ok', ['list' => $list]);
    }

    /**
     * 生成学习建议
     */
    private function generateSuggestions($mistakeStats, $subjectStats, $practiceStats)
    {
        $suggestions = [];

        $totalMistakes = (int) ($mistakeStats['total'] ?? 0);
        $totalPractices = (int) ($mistakeStats['total_practices'] ?? 0);
        $avgAccuracy = (float) ($practiceStats['avg_accuracy'] ?? 0);

        if ($totalMistakes > 10) {
            $suggestions[] = '本周错题较多，建议每天安排15-20分钟进行针对性练习，重点突破薄弱知识点。';
        }

        if ($avgAccuracy < 60) {
            $suggestions[] = '正确率偏低，建议先复习相关知识点再做练习，避免盲目刷题。';
        } elseif ($avgAccuracy >= 80) {
            $suggestions[] = '学习效果良好！继续保持，可以尝试挑战更高难度的题目。';
        }

        if ($totalPractices < 3 && $totalMistakes > 0) {
            $suggestions[] = '练习次数偏少，建议增加练习频率，熟能生巧。';
        }

        // 找出最薄弱的科目
        $weakest = null;
        $lowestRate = 100;
        foreach ($subjectStats as $s) {
            $rate = $s['count'] > 0 ? ((int)($s['mastered'] ?? 0) / $s['count']) * 100 : 0;
            if ($rate < $lowestRate) {
                $lowestRate = $rate;
                $weakest = $s['subject'];
            }
        }
        if ($weakest && $lowestRate < 50) {
            $subjectName = $this->getSubjectName($weakest);
            $suggestions[] = "建议加强{$subjectName}的学习，可以观看相关教学视频或请教老师。";
        }

        if (empty($suggestions)) {
            $suggestions[] = '继续保持良好的学习习惯，注意劳逸结合。';
        }

        return implode("\n", $suggestions);
    }

    /**
     * 生成掌握情况总结
     */
    private function generateMasterySummary($mistakeStats, $practiceStats)
    {
        $totalMistakes = (int) ($mistakeStats['total'] ?? 0);
        $masteredCount = (int) ($mistakeStats['mastered'] ?? 0);
        $unmasteredCount = (int) ($mistakeStats['unmastered'] ?? 0);
        $totalPractices = (int) ($mistakeStats['total_practices'] ?? 0);

        $parts = [];

        if ($totalMistakes == 0) {
            $parts[] = '本周暂无错题记录，学习状态良好！';
        } else {
            $masteryRate = $totalMistakes > 0 ? round($masteredCount / $totalMistakes * 100) : 0;
            $parts[] = "本周共产生{$totalMistakes}道错题，其中{$masteredCount}道已掌握（掌握率{$masteryRate}%）。";
            
            if ($unmasteredCount > 0) {
                $parts[] = "仍有{$unmasteredCount}道错题需要继续练习，建议通过AI生成练习题强化训练。";
            } else {
                $parts[] = '所有错题均已掌握，学习效果显著！';
            }
        }

        if ($totalPractices > 0) {
            $parts[] = "本周共完成{$totalPractices}次练习，";
            if ($totalPractices >= 5) {
                $parts[count($parts) - 1] .= '学习积极性很高，继续保持！';
            } else {
                $parts[count($parts) - 1] .= '建议适当增加练习频率。';
            }
        }

        return implode(' ', $parts);
    }

    /**
     * 获取报告类型文本
     */
    private function getReportTypeText($type)
    {
        $types = [
            'daily' => '日报',
            'weekly' => '周报',
            'monthly' => '月报',
        ];
        return $types[$type] ?? $type;
    }

    /**
     * 获取科目名称
     */
    private function getSubjectName($code)
    {
        $subjects = [
            'chinese' => '语文', 'math' => '数学', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        return $subjects[$code] ?? $code;
    }

    /**
     * 格式化报告数据（公共方法）
     * 兼容不同的 summary_data 格式
     */
    private function formatReportData($row)
    {
        // 解析 summary_data
        $summaryData = [];
        if (!empty($row['summary_data'])) {
            $decoded = @json_decode($row['summary_data'], true);
            if (is_array($decoded)) {
                $summaryData = $decoded;
            }
        }
        
        // 类型映射：daily->1, weekly->2, monthly->3, 数字->保持不变
        $typeToNum = ['daily' => 1, 'weekly' => 2, 'monthly' => 3];
        $typeVal = $row['type'];
        $reportTypeNum = is_numeric($typeVal) ? (int)$typeVal : ($typeToNum[$typeVal] ?? 1);
        
        // 从summary_data中提取AI分析内容（支持多种格式）
        $errorTypes = [];
        $weakSubjects = [];
        $improvementSuggestions = [];
        $summaryText = '';
        
        // 格式1：ai_analysis 字段（新版）
        if (isset($summaryData['ai_analysis']) && is_array($summaryData['ai_analysis'])) {
            $aiAnalysis = $summaryData['ai_analysis'];
            $errorTypes = is_array($aiAnalysis['error_types'] ?? []) ? $aiAnalysis['error_types'] : [];
            $weakSubjects = is_array($aiAnalysis['weak_subjects'] ?? []) ? $aiAnalysis['weak_subjects'] : [];
            $improvementSuggestions = is_array($aiAnalysis['improvement_suggestions'] ?? []) ? $aiAnalysis['improvement_suggestions'] : [];
            $summaryText = $aiAnalysis['summary'] ?? '';
        }
        // 格式2：旧的 weak_subjects 和 suggestions 字段
        elseif (!empty($summaryData['weak_subjects']) || !empty($summaryData['suggestions'])) {
            $weakSubjects = is_array($summaryData['weak_subjects'] ?? []) ? $summaryData['weak_subjects'] : [];
            $suggestionsRaw = $summaryData['suggestions'] ?? [];
            if (is_string($suggestionsRaw)) {
                $improvementSuggestions = array_filter(array_map('trim', explode("\n", $suggestionsRaw)));
            } elseif (is_array($suggestionsRaw)) {
                $improvementSuggestions = $suggestionsRaw;
            }
            $summaryText = $summaryData['mastery_summary'] ?? '';
        }
        // 格式3：ai_report 字符串（旧版）
        elseif (!empty($summaryData['ai_report']) && is_string($summaryData['ai_report'])) {
            $summaryText = $summaryData['ai_report'];
        }
        
        // 计算已掌握/未掌握数量
        $masteredCount = $summaryData['mastered_count'] ?? 0;
        $unmasteredCount = $summaryData['unmastered_count'] ?? 0;
        if ($masteredCount == 0 && $unmasteredCount == 0) {
            $totalQ = (int)($row['total_questions'] ?? 0);
            $correctQ = (int)($row['correct_count'] ?? 0);
            if ($totalQ > 0) {
                $masteredCount = $correctQ;
                $unmasteredCount = $totalQ - $correctQ;
            }
        }

        return [
            'id' => $row['id'],
            'student_id' => $row['user_id'],
            'type' => $reportTypeNum,
            'report_type' => $reportTypeNum,
            'report_type_text' => $this->getReportTypeText($row['type']),
            'report_date' => $row['report_date'] ?? '',
            'total_questions' => $row['total_questions'] ?? 0,
            'correct_count' => $row['correct_count'] ?? 0,
            'accuracy' => (float) ($row['accuracy_rate'] ?? 0),
            'accuracy_rate' => (float) ($row['accuracy_rate'] ?? 0),
            'mastered_count' => $masteredCount,
            'unmastered_count' => $unmasteredCount,
            // AI分析内容（确保是正确的数据类型）
            'error_types' => $errorTypes,
            'weak_subjects' => $weakSubjects,
            'suggestions' => $improvementSuggestions,
            'summary' => $summaryText,
            // 返回 ai_analysis 以便前端渲染结构化数据
            'summary_data' => null,
            'ai_analysis' => $summaryData['ai_analysis'] ?? null,
            'student_name' => $summaryData['student_name'] ?? '',
            'grade_level' => $summaryData['grade_level'] ?? '',
            'created_at' => !empty($row['created_at']) ? (is_numeric($row['created_at']) ? date('Y-m-d H:i', $row['created_at']) : $row['created_at']) : '',
        ];
    }
}
