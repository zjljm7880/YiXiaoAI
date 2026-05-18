<?php

namespace addons\TutorPro\api\controllers;

use Yii;
use addons\TutorPro\common\models\Question;
use addons\TutorPro\common\services\AligenieService;

/**
 * 教师端组卷控制器
 */
class ExamController extends BaseController
{
    protected $authMethods = ['compose', 'preview', 'export'];

    /**
     * 智能组卷
     */
    public function actionCompose()
    {
        $request = Yii::$app->request;

        $subject = $request->post('subject', '');           // 科目
        $gradeLevel = $request->post('grade_level', '');    // 年级（为空则自动获取）
        $examName = $request->post('exam_name', '单元测试');    // 试卷名称
        $totalQuestions = $request->post('total_questions', 20); // 总题量
        $difficulty = $request->post('difficulty', [
            'easy' => 30,
            'medium' => 50,
            'hard' => 20
        ]); // 难度分布
        $knowledgePoints = $request->post('knowledge_points', []); // 知识点
        $questionTypes = $request->post('question_types', ['choice', 'fill', 'solve']); // 题型

        if (!$subject) {
            return $this->error('请选择科目');
        }

        // 如果未传年级，自动从当前教师的班级获取
        if (empty($gradeLevel)) {
            $teacherId = Yii::$app->user->id;
            $class = Yii::$app->db->createCommand(
                'SELECT grade FROM rf_addon_tutor_class WHERE teacher_id = :tid LIMIT 1',
                [':tid' => $teacherId]
            )->queryOne();
            if ($class && $class['grade'] > 0) {
                $gradeMap = [
                    1=>'一年级', 2=>'二年级', 3=>'三年级', 4=>'四年级',
                    5=>'五年级', 6=>'六年级',
                    7=>'初一', 8=>'初二', 9=>'初三',
                    10=>'高一', 11=>'高二', 12=>'高三',
                ];
                $gradeLevel = $gradeMap[$class['grade']] ?? '初一';
            } else {
                $gradeLevel = '初一'; // 兜底
            }
        }

        $aligenieService = new AligenieService();

        try {
            // 调用AI生成试卷
            $result = $aligenieService->generateExam($subject, $gradeLevel, $totalQuestions, 3, '');

            // 构建试卷结构
            $exam = $this->buildExamStructure(
                $result['questions'] ?? [],
                $examName,
                $subject,
                $gradeLevel,
                $questionTypes
            );

            return $this->success($exam, '组卷成功');
        } catch (\Exception $e) {
            // 使用模板试卷
            $exam = $this->getTemplateExam($subject, $gradeLevel, $totalQuestions, $questionTypes);
            return $this->success($exam, '使用模板生成');
        }
    }

    /**
     * 构建试卷结构
     */
    protected function buildExamStructure($questions, $examName, $subject, $gradeLevel, $questionTypes)
    {
        $sections = [];
        $totalScore = 0;
        $scorePerQuestion = 100 / count($questions);

        // 按题型分组
        $byType = ['choice' => [], 'fill' => [], 'judge' => [], 'solve' => []];
        foreach ($questions as $q) {
            $type = $q['type'] ?? 'choice';
            $byType[$type][] = $q;
        }

        // 选择题
        if (in_array('choice', $questionTypes) && !empty($byType['choice'])) {
            $choiceScore = 5;
            $sections[] = [
                'title' => '一、选择题',
                'score' => count($byType['choice']) * $choiceScore,
                'type' => 'choice',
                'questions' => array_map(function ($q, $i) use ($choiceScore) {
                    return [
                        'type' => 'choice',
                        'text' => $q['text'] ?? '',
                        'choices' => $q['choices'] ?? ['A', 'B', 'C', 'D'],
                        'score' => $choiceScore
                    ];
                }, $byType['choice'], array_keys($byType['choice']))
            ];
            $totalScore += count($byType['choice']) * $choiceScore;
        }

        // 填空题
        if (in_array('fill', $questionTypes) && !empty($byType['fill'])) {
            $fillScore = 5;
            $sections[] = [
                'title' => '二、填空题',
                'score' => count($byType['fill']) * $fillScore,
                'type' => 'fill',
                'questions' => array_map(function ($q) use ($fillScore) {
                    return [
                        'type' => 'fill',
                        'text' => $q['text'] ?? '',
                        'score' => $fillScore
                    ];
                }, $byType['fill'])
            ];
            $totalScore += count($byType['fill']) * $fillScore;
        }

        // 解答题
        if (in_array('solve', $questionTypes) && !empty($byType['solve'])) {
            $solveScore = 10;
            $sections[] = [
                'title' => '三、解答题',
                'score' => count($byType['solve']) * $solveScore,
                'type' => 'solve',
                'questions' => array_map(function ($q) use ($solveScore) {
                    return [
                        'type' => 'solve',
                        'text' => $q['text'] ?? '',
                        'score' => $solveScore
                    ];
                }, $byType['solve'])
            ];
            $totalScore += count($byType['solve']) * $solveScore;
        }

        return [
            'name' => $examName,
            'subject' => Question::$subjectMap[$subject] ?? $subject,
            'grade_level' => $gradeLevel,
            'total_score' => $totalScore,
            'sections' => $sections
        ];
    }

    /**
     * 获取模板试卷
     */
    protected function getTemplateExam($subject, $gradeLevel, $totalQuestions, $questionTypes)
    {
        $sections = [];

        // 选择题模板
        if (in_array('choice', $questionTypes)) {
            $choiceCount = (int)($totalQuestions * 0.3);
            $sections[] = [
                'title' => '一、选择题',
                'score' => $choiceCount * 5,
                'type' => 'choice',
                'questions' => [
                    [
                        'type' => 'choice',
                        'text' => '（模板题目）请根据所学知识选择正确答案',
                        'choices' => ['A. 选项A', 'B. 选项B', 'C. 选项C', 'D. 选项D'],
                        'score' => 5
                    ]
                ]
            ];
        }

        // 填空题模板
        if (in_array('fill', $questionTypes)) {
            $fillCount = (int)($totalQuestions * 0.3);
            $sections[] = [
                'title' => '二、填空题',
                'score' => $fillCount * 5,
                'type' => 'fill',
                'questions' => [
                    [
                        'type' => 'fill',
                        'text' => '（模板题目）请在横线处填写正确答案',
                        'score' => 5
                    ]
                ]
            ];
        }

        // 解答题模板
        if (in_array('solve', $questionTypes)) {
            $solveCount = (int)($totalQuestions * 0.4);
            $sections[] = [
                'title' => '三、解答题',
                'score' => $solveCount * 10,
                'type' => 'solve',
                'questions' => [
                    [
                        'type' => 'solve',
                        'text' => '（模板题目）请写出解题过程',
                        'score' => 10
                    ]
                ]
            ];
        }

        return [
            'name' => '单元测试',
            'subject' => Question::$subjectMap[$subject] ?? $subject,
            'grade_level' => $gradeLevel,
            'total_score' => 100,
            'sections' => $sections
        ];
    }

    /**
     * 预览试卷
     */
    public function actionPreview()
    {
        $request = Yii::$app->request;
        $examId = $request->get('exam_id');

        // 实际应该从数据库读取
        return $this->success([
            'exam_id' => $examId,
            'preview_url' => '/api/tutor-pro/exam/preview?id=' . $examId
        ]);
    }

    /**
     * 导出试卷
     */
    public function actionExport()
    {
        $request = Yii::$app->request;
        $format = $request->get('format', 'docx'); // docx/pdf
        $examData = $request->post('exam');

        if (!$examData) {
            return $this->error('缺少试卷数据');
        }

        // 实际应该生成文档
        return $this->success([
            'download_url' => '/api/tutor-pro/exam/download?format=' . $format,
            'filename' => '试卷_' . date('Ymd') . '.' . $format
        ], '导出成功');
    }
}
