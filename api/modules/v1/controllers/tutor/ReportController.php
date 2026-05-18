<?php

namespace api\modules\v1\controllers\tutor;

use Yii;
use api\controllers\ActiveController;
use common\helpers\ResultHelper;
use addons\TutorPro\common\services\QianfanService;

/**
 * 学习报告控制器
 */
class ReportController extends ActiveController
{
    public $modelClass = '';

    /**
     * 关闭默认认证
     */
    public function behaviors()
    {
        $behaviors = parent::behaviors();
        // 关闭默认认证
        unset($behaviors['authenticator'], $behaviors['signTokenValidate']);
        return $behaviors;
    }

    /**
     * 从Token获取家长ID
     */
    protected function getMemberIdFromToken()
    {
        // 优先从 URL 参数获取
        $token = Yii::$app->request->get('access_token', '');
        
        // 如果没有，尝试从 Header 获取
        if (empty($token)) {
            $authHeader = Yii::$app->request->headers->get('Authorization', '');
            if (preg_match('/Bearer\s+(.*)/i', $authHeader, $matches)) {
                $token = trim($matches[1]);
            }
        }
        
        if (empty($token)) {
            return 0;
        }
        
        // 查询数据库
        $row = Yii::$app->db->createCommand(
            "SELECT member_id, `group` FROM rf_member_access_token WHERE token = :token AND status = 1 LIMIT 1",
            [':token' => $token]
        )->queryOne();
        
        if (!$row || $row['group'] !== 'parent') {
            return 0;
        }
        
        return (int)$row['member_id'];
    }

    /**
     * 验证家长是否有权查看该学生
     */
    protected function validateStudentAccess($studentId)
    {
        $memberId = $this->getMemberIdFromToken();
        if (!$memberId) {
            return false;
        }
        
        // 查询家长的孩子列表
        $parent = Yii::$app->db->createCommand(
            "SELECT children FROM rf_addon_tutor_parent WHERE member_id = :mid",
            [':mid' => $memberId]
        )->queryOne();
        
        if (!$parent) {
            return false;
        }
        
        $childrenIds = json_decode($parent['children'] ?? '[]', true);
        return in_array((int)$studentId, array_map('intval', $childrenIds));
    }

    /**
     * 获取孩子的学习报告
     * GET /v1/tutor/report?student_id=xxx&access_token=xxx
     */
    public function actionIndex()
    {
        $studentId = (int)Yii::$app->request->get('student_id', 0);
        
        if ($studentId <= 0) {
            return ResultHelper::json(422, '请选择孩子');
        }
        
        if (!$this->validateStudentAccess($studentId)) {
            return ResultHelper::json(403, '无权查看');
        }

        $db = Yii::$app->db;
        
        // 获取学生的错题统计
        $total = (int)$db->createCommand(
            "SELECT COUNT(*) FROM rf_addon_tutor_mistake WHERE student_id = :sid"
        )->bindParam(':sid', $studentId)->queryScalar();

        $mastered = (int)$db->createCommand(
            "SELECT COUNT(*) FROM rf_addon_tutor_mistake WHERE student_id = :sid AND mastered = 1"
        )->bindParam(':sid', $studentId)->queryScalar();

        // 获取学生信息
        $student = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_student WHERE id = :id"
        )->bindParam(':id', $studentId)->queryOne();

        // 按科目统计
        $bySubject = $db->createCommand(
            "SELECT subject, COUNT(*) as cnt, SUM(mastered) as mastered 
             FROM rf_addon_tutor_mistake 
             WHERE student_id = :sid 
             GROUP BY subject"
        )->bindParam(':sid', $studentId)->queryAll();

        // 获取未掌握的错题（最多取20道用于AI分析）
        $unmasteredMistakes = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_mistake 
             WHERE student_id = :sid AND mastered = 0 
             ORDER BY created_at DESC 
             LIMIT 20"
        )->bindParam(':sid', $studentId)->queryAll();

        return ResultHelper::json(200, 'ok', [
            'student' => $student,
            'total' => $total,
            'mastered' => $mastered,
            'unmastered' => $total - $mastered,
            'accuracy' => $total > 0 ? round(($total - $total + $mastered) / max($total, 1) * 100, 1) : 0,
            'by_subject' => $bySubject,
            'unmastered_mistakes' => $unmasteredMistakes,
        ]);
    }

    /**
     * 获取报告列表
     * GET /v1/tutor/report/list?student_id=xxx
     */
    public function actionList()
    {
        $studentId = (int) Yii::$app->request->get('student_id', 0);
        
        if ($studentId <= 0) {
            return ResultHelper::json(422, '请选择学生');
        }
        
        $db = Yii::$app->db;
        
        $reports = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_report 
             WHERE user_id = :uid 
             ORDER BY created_at DESC 
             LIMIT 50",
            [':uid' => $studentId]
        )->queryAll();
        
        return ResultHelper::json(200, 'ok', [
            'reports' => $reports,
        ]);
    }

    /**
     * 生成AI学习报告
     * POST /v1/tutor/report/generate
     */
    public function actionGenerate()
    {
        // 支持 POST 和 GET 方式获取 student_id
        $studentId = (int)(Yii::$app->request->post('student_id') ?? Yii::$app->request->get('student_id', 0));
        
        if ($studentId <= 0) {
            return ResultHelper::json(422, '请选择孩子');
        }
        
        if (!$this->validateStudentAccess($studentId)) {
            return ResultHelper::json(403, '无权查看该学生');
        }

        $db = Yii::$app->db;
        
        // 获取学生信息
        $student = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_student WHERE id = :id"
        )->bindParam(':id', $studentId)->queryOne();

        if (!$student) {
            return ResultHelper::json(404, '学生不存在');
        }

        // 获取错题统计
        $total = (int)$db->createCommand(
            "SELECT COUNT(*) FROM rf_addon_tutor_mistake WHERE student_id = :sid"
        )->bindParam(':sid', $studentId)->queryScalar();

        $mastered = (int)$db->createCommand(
            "SELECT COUNT(*) FROM rf_addon_tutor_mistake WHERE student_id = :sid AND mastered = 1"
        )->bindParam(':sid', $studentId)->queryScalar();

        $unmastered = $total - $mastered;

        // 按科目统计
        $bySubject = $db->createCommand(
            "SELECT subject, COUNT(*) as cnt, SUM(CASE WHEN mastered = 1 THEN 1 ELSE 0 END) as mastered
             FROM rf_addon_tutor_mistake 
             WHERE student_id = :sid 
             GROUP BY subject"
        )->bindParam(':sid', $studentId)->queryAll();

        // 获取未掌握的错题
        $unmasteredMistakes = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_mistake 
             WHERE student_id = :sid AND mastered = 0 
             ORDER BY created_at DESC 
             LIMIT 10"
        )->bindParam(':sid', $studentId)->queryAll();

        // 构建提示词
        $prompt = $this->buildReportPrompt($student, $total, $mastered, $unmastered, $bySubject, $unmasteredMistakes);

        // 调用千帆大模型
        try {
            $qianfanService = new QianfanService();
            $aiResponse = $qianfanService->generateStudyReport($prompt);
            
            // 保存报告（使用 rf_addon_tutor_report 表的实际字段）
            $now = time();
            $accuracyRate = $total > 0 ? round($mastered / $total * 100, 1) : 0;
            
            $reportData = [
                'user_id' => $studentId,
                'type' => 'ai_report',
                'report_date' => date('Y-m-d'),
                'total_questions' => $total,
                'correct_count' => $mastered,
                'accuracy_rate' => $accuracyRate,
                'summary_data' => json_encode([
                    'ai_report' => $aiResponse,
                    'subjects' => $bySubject,
                    'generated_at' => $now,
                ], JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
            ];
            
            $db->createCommand()->insert('rf_addon_tutor_report', $reportData)->execute();
            
            return ResultHelper::json(200, '报告生成成功', [
                'report' => $aiResponse,
                'stats' => [
                    'total' => $total,
                    'mastered' => $mastered,
                    'unmastered' => $unmastered,
                ],
            ]);
        } catch (\Exception $e) {
            Yii::error('生成学习报告失败: ' . $e->getMessage(), 'tutor');
            return ResultHelper::json(500, '生成报告失败: ' . $e->getMessage());
        }
    }

    /**
     * 构建报告提示词
     */
    private function buildReportPrompt($student, $total, $mastered, $unmastered, $bySubject, $mistakes)
    {
        $subjectNames = [
            'math' => '数学',
            'chinese' => '语文',
            'english' => '英语',
        ];

        $prompt = "请为学生 {$student['name']} 生成一份学习分析报告。\n\n";
        $prompt .= "【学生基本信息】\n";
        $prompt .= "- 姓名：{$student['name']}\n";
        $prompt .= "- 年级：{$student['grade_name']}\n";
        $prompt .= "- 科目：{$student['subject_name']}\n\n";
        
        $prompt .= "【学习情况统计】\n";
        $prompt .= "- 总错题数：{$total} 道\n";
        $prompt .= "- 已掌握：{$mastered} 道\n";
        $prompt .= "- 待巩固：{$unmastered} 道\n\n";
        
        $prompt .= "【按科目统计】\n";
        foreach ($bySubject as $subject) {
            $subjectName = $subjectNames[$subject['subject']] ?? $subject['subject'];
            $prompt .= "- {$subjectName}：{$subject['cnt']} 道错题（已掌握 {$subject['mastered']} 道）\n";
        }
        
        if (!empty($mistakes)) {
            $prompt .= "\n【典型错题示例】\n";
            foreach (array_slice($mistakes, 0, 5) as $i => $m) {
                $prompt .= ($i + 1) . ". {$m['question']}（正确答案：{$m['answer']}）\n";
            }
        }
        
        $prompt .= "\n请从以下方面进行分析：\n";
        $prompt .= "1. 错误类型分析：总结学生的主要错误类型和原因\n";
        $prompt .= "2. 知识薄弱点：指出需要加强的知识点\n";
        $prompt .= "3. 改进建议：提供具体的学习改进方向\n";
        $prompt .= "4. 练习推荐：建议适合的练习方向\n";
        
        return $prompt;
    }
}
