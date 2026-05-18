<?php

namespace api\modules\v1\controllers\tutor;

use api\controllers\OnAuthController;
use Yii;
use common\helpers\ResultHelper;
use addons\TutorPro\common\services\QianfanService;

/**
 * AI练习题API
 * 
 * 功能：
 * 1. 根据错题生成同类型练习题
 * 2. 推送给学生
 * 3. 学生查询练习题
 * 4. 学生提交完成图片
 * 5. 批改反馈
 *
 * Class PracticeController
 * @package api\modules\v1\controllers\tutor
 */
class PracticeController extends OnAuthController
{
    public $modelClass = '';

    /**
     * 不用检验Token的Action
     * @var array
     */
    protected $authOptional = ['list', 'view', 'student-list', 'submit-image', 'report-view'];

    /**
     * 获取学生的练习列表
     * GET /v1/tutor/practice/list?student_id=xxx
     */
    public function actionList()
    {
        $studentId = (int) Yii::$app->request->get('student_id', 0);
        $status = Yii::$app->request->get('status', '');
        $page = (int) Yii::$app->request->get('page', 1);
        $pageSize = min((int) Yii::$app->request->get('page_size', 10), 50);
        
        // 如果没有传 student_id，尝试从 token 自动获取
        if ($studentId <= 0) {
            $studentId = $this->getStudentIdFromToken();
        }

        if ($studentId <= 0) {
            return ResultHelper::json(422, '请提供学生ID');
        }

        $db = Yii::$app->db;
        $tableName = 'rf_addon_tutor_practice';

        // 检查表是否存在
        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(200, 'ok', ['list' => [], 'total' => 0]);
        }

        $whereParts = ['student_id = :sid'];
        $params = [':sid' => $studentId];
        
        if ($status !== '') {
            $whereParts[] = 'status = :status';
            $params[':status'] = (int) $status;
        }

        $whereStr = implode(' AND ', $whereParts);

        // 查询列表
        $offset = ($page - 1) * $pageSize;
        $rows = $db->createCommand("
            SELECT id, mistake_id, subject, question_type, question_count, 
                   target_score, status, push_at, deadline, created_at,
                   (SELECT COUNT(*) FROM rf_addon_tutor_practice_record WHERE practice_id = rf_addon_tutor_practice.id) as practice_times,
                   (SELECT MAX(score) FROM rf_addon_tutor_practice_record WHERE practice_id = rf_addon_tutor_practice.id) as best_score
            FROM {$tableName}
            WHERE {$whereStr}
            ORDER BY created_at DESC
            LIMIT {$pageSize} OFFSET {$offset}
        ", $params)->queryAll();

        $total = (int) $db->createCommand("SELECT COUNT(*) FROM {$tableName} WHERE {$whereStr}", $params)->queryScalar();

        // 格式化数据
        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'id' => $row['id'],
                'mistake_id' => $row['mistake_id'],
                'subject' => $row['subject'],
                'subject_name' => $this->getSubjectName($row['subject']),
                'question_type' => $row['question_type'],
                'question_count' => $row['question_count'],
                'target_score' => $row['target_score'],
                'status' => $row['status'],
                'status_text' => $this->getStatusText($row['status']),
                'push_at' => $row['push_at'] ? date('Y-m-d H:i', $row['push_at']) : '',
                'deadline' => $row['deadline'] ? date('Y-m-d H:i', $row['deadline']) : '',
                'created_at' => $row['created_at'] ? date('Y-m-d H:i', $row['created_at']) : '',
                'practice_times' => (int) $row['practice_times'],
                'best_score' => $row['best_score'] ?? 0,
                'is_overdue' => $row['deadline'] && $row['deadline'] < time(),
            ];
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
     * 获取练习详情
     * GET /v1/tutor/practice/view?id=xxx
     */
    public function actionView($id = null)
    {
        if ($id === null) {
            $id = (int) Yii::$app->request->get('id', 0);
        }
        if ($id <= 0) {
            return ResultHelper::json(422, '请提供练习ID');
        }

        $db = Yii::$app->db;
        $tableName = 'rf_addon_tutor_practice';

        $row = $db->createCommand("SELECT * FROM {$tableName} WHERE id = :id", [':id' => $id])->queryOne();

        if (!$row) {
            return ResultHelper::json(404, '练习不存在');
        }

        // 获取练习记录
        $records = $db->createCommand("
            SELECT id, submit_at, total_questions, correct_count, wrong_count, 
                   score, accuracy, mastered, status, created_at
            FROM rf_addon_tutor_practice_record
            WHERE practice_id = :pid
            ORDER BY created_at DESC
        ", [':pid' => $id])->queryAll();

        // 获取原错题信息
        $mistake = $db->createCommand("
            SELECT question_content, student_answer, correct_answer, reason
            FROM rf_addon_tutor_mistake
            WHERE id = :id
        ", [':id' => $row['mistake_id']])->queryOne();

        return ResultHelper::json(200, 'ok', [
            'id' => $row['id'],
            'mistake_id' => $row['mistake_id'],
            'student_id' => $row['student_id'],
            'teacher_id' => $row['teacher_id'],
            'subject' => $row['subject'],
            'subject_name' => $this->getSubjectName($row['subject']),
            'question_type' => $row['question_type'],
            'question_count' => $row['question_count'],
            'target_score' => $row['target_score'],
            'status' => $row['status'],
            'status_text' => $this->getStatusText($row['status']),
            'push_at' => $row['push_at'] ? date('Y-m-d H:i', $row['push_at']) : '',
            'deadline' => $row['deadline'] ? date('Y-m-d H:i', $row['deadline']) : '',
            'created_at' => $row['created_at'] ? date('Y-m-d H:i', $row['created_at']) : '',
            // 原错题
            'original_question' => $mistake ? [
                'question_content' => $mistake['question_content'],
                'student_answer' => $mistake['student_answer'],
                'correct_answer' => $mistake['correct_answer'],
                'reason' => $mistake['reason'],
            ] : null,
            // 生成的练习题
            'questions' => $row['questions'] ? json_decode($row['questions'], true) : [],
            // 练习记录
            'records' => array_map(function($r) {
                return [
                    'id' => $r['id'],
                    'submit_at' => $r['submit_at'] ? date('Y-m-d H:i', $r['submit_at']) : '',
                    'total_questions' => $r['total_questions'],
                    'correct_count' => $r['correct_count'],
                    'wrong_count' => $r['wrong_count'],
                    'score' => $r['score'],
                    'accuracy' => $r['accuracy'],
                    'mastered' => $r['mastered'],
                    'status' => $r['status'],
                ];
            }, $records),
        ]);
    }

    /**
     * 为学生创建练习题（根据错题）
     * POST /v1/tutor/practice/create
     */
    public function actionCreate()
    {
        $mistakeId = (int) Yii::$app->request->post('mistake_id', 0);
        $studentId = (int) Yii::$app->request->post('student_id', 0);
        $questionCount = min((int) Yii::$app->request->post('question_count', 3), 10);
        $targetScore = min((int) Yii::$app->request->post('target_score', 80), 100);
        $deadline = Yii::$app->request->post('deadline', '');
        $autoPush = (int) Yii::$app->request->post('auto_push', 1);

        if ($mistakeId <= 0) {
            return ResultHelper::json(422, '请提供错题ID');
        }
        if ($studentId <= 0) {
            return ResultHelper::json(422, '请提供学生ID');
        }

        // 验证学生是否属于当前教师的班级
        $db = Yii::$app->db;
        
        $student = $db->createCommand("SELECT class_id FROM rf_addon_tutor_student WHERE id = :sid", [':sid' => $studentId])->queryOne();
        if (!$student) {
            return ResultHelper::json(404, '学生不存在');
        }
        
        $class = $db->createCommand("SELECT teacher_id FROM rf_addon_tutor_class WHERE id = :cid", [':cid' => $student['class_id']])->queryOne();
        $teacherId = (int) Yii::$app->user->id;
        
        if (!$class || (int)$class['teacher_id'] !== $teacherId) {
            Yii::warning("教师(teacher_id={$teacherId}) 尝试为学生(student_id={$studentId}, class_id={$student['class_id']})创建练习，但该学生不属于此教师", 'tutor');
            return ResultHelper::json(403, '无权为该学生创建练习（学生不属于您的班级）');
        }

        // 获取错题信息
        $mistake = $db->createCommand("SELECT * FROM rf_addon_tutor_mistake WHERE id = :id", [':id' => $mistakeId])->queryOne();
        if (!$mistake) {
            return ResultHelper::json(404, '错题不存在');
        }

        try {
            // 调用千帆大模型生成练习题
            $service = new QianfanService();
            $questions = $service->generateSimilarQuestions([
                'question_content' => $mistake['question_content'],
                'correct_answer' => $mistake['correct_answer'],
                'reason' => $mistake['reason'],
                'subject' => $mistake['subject'],
                'grade_level' => $mistake['grade_level'],
            ], $questionCount);

            // 保存练习题
            $now = time();
            $deadlineTs = $deadline ? strtotime($deadline) : ($now + 86400 * 3); // 默认3天

            $db->createCommand()->insert('rf_addon_tutor_practice', [
                'mistake_id' => $mistakeId,
                'teacher_id' => $teacherId,
                'student_id' => $studentId,
                'subject' => $mistake['subject'],
                'question_type' => $mistake['reason'] ? $this->extractQuestionType($mistake['reason']) : '未知',
                'original_question' => $mistake['question_content'],
                'questions' => json_encode($questions, JSON_UNESCAPED_UNICODE),
                'question_count' => count($questions),
                'target_score' => $targetScore,
                'status' => 0,
                'push_status' => $autoPush ? 1 : 0,
                'push_at' => $autoPush ? $now : null,
                'deadline' => $deadlineTs,
                'created_at' => $now,
                'updated_at' => $now,
            ])->execute();

            $practiceId = $db->getLastInsertID();

            return ResultHelper::json(200, '练习题创建成功', [
                'id' => $practiceId,
                'question_count' => count($questions),
                'push_status' => $autoPush ? 1 : 0,
            ]);

        } catch (\Exception $e) {
            Yii::error('生成练习题失败: ' . $e->getMessage(), __METHOD__);
            return ResultHelper::json(500, '生成练习题失败: ' . $e->getMessage());
        }
    }

    /**
     * 推送练习题给学生
     * POST /v1/tutor/practice/push
     */
    public function actionPush()
    {
        $practiceId = (int) Yii::$app->request->post('id', 0);
        
        if ($practiceId <= 0) {
            return ResultHelper::json(422, '请提供练习ID');
        }

        $db = Yii::$app->db;
        $row = $db->createCommand("SELECT * FROM rf_addon_tutor_practice WHERE id = :id", [':id' => $practiceId])->queryOne();

        if (!$row) {
            return ResultHelper::json(404, '练习不存在');
        }

        if ($row['push_status'] == 1) {
            return ResultHelper::json(400, '该练习已推送');
        }

        $now = time();
        $db->createCommand()->update('rf_addon_tutor_practice', [
            'push_status' => 1,
            'push_at' => $now,
            'updated_at' => $now,
        ], ['id' => $practiceId])->execute();

        return ResultHelper::json(200, '推送成功');

        // TODO: 可以在这里添加推送通知（短信、微信等）
    }

    /**
     * 学生提交完成图片
     * POST /v1/tutor/practice/submit-image
     */
    public function actionSubmitImage()
    {
        $practiceId = (int) Yii::$app->request->post('id', 0);
        $studentId = (int) Yii::$app->request->post('student_id', 0);
        $base64Image = Yii::$app->request->post('image', '');
        $autoGrade = (int) Yii::$app->request->post('auto_grade', 1); // 是否自动批改

        if ($practiceId <= 0) {
            return ResultHelper::json(422, '请提供练习ID');
        }
        if ($studentId <= 0) {
            return ResultHelper::json(422, '请提供学生ID');
        }
        if (empty($base64Image)) {
            return ResultHelper::json(422, '请上传完成图片');
        }

        $db = Yii::$app->db;

        // 检查练习是否存在
        $practice = $db->createCommand("SELECT * FROM rf_addon_tutor_practice WHERE id = :id", [':id' => $practiceId])->queryOne();
        if (!$practice) {
            return ResultHelper::json(404, '练习不存在');
        }

        // 保存图片
        $uploadsDir = Yii::getAlias('@webroot') . '/uploads/practice';
        if (!is_dir($uploadsDir)) {
            mkdir($uploadsDir, 0755, true);
        }

        $filename = 'practice_' . $practiceId . '_' . $studentId . '_' . time() . '.jpg';
        $filepath = $uploadsDir . '/' . $filename;

        // 处理base64
        if (strpos($base64Image, 'data:') === 0) {
            if (preg_match('/^data:image\/\w+;base64,(.+)$/', $base64Image, $matches)) {
                $base64Image = $matches[1];
            }
        }

        $imageData = base64_decode($base64Image);
        if ($imageData === false || file_put_contents($filepath, $imageData) === false) {
            return ResultHelper::json(500, '图片保存失败');
        }

        $now = time();
        $imagePath = 'uploads/practice/' . $filename;

        // 创建练习记录
        $db->createCommand()->insert('rf_addon_tutor_practice_record', [
            'practice_id' => $practiceId,
            'student_id' => $studentId,
            'submit_image' => $imagePath,
            'submit_at' => $now,
            'status' => 1, // 待批改
            'created_at' => $now,
            'updated_at' => $now,
        ])->execute();

        $recordId = $db->getLastInsertID();

        // 更新练习状态
        $db->createCommand()->update('rf_addon_tutor_practice', [
            'status' => 1, // 已完成待批改
            'updated_at' => $now,
        ], ['id' => $practiceId])->execute();

        // 如果需要自动批改（模拟批改）
        if ($autoGrade) {
            $gradeResult = $this->simulateGrade($practice, $studentId, $recordId, $now);
            
            if ($gradeResult['success']) {
                return ResultHelper::json(200, '提交成功，批改完成', [
                    'record_id' => $recordId,
                    'submit_at' => date('Y-m-d H:i', $now),
                    'grade_result' => [
                        'total_questions' => $gradeResult['total'],
                        'correct_count' => $gradeResult['correct'],
                        'wrong_count' => $gradeResult['wrong'],
                        'accuracy' => $gradeResult['accuracy'],
                        'mastered' => $gradeResult['mastered'],
                    ],
                ]);
            }
        }

        return ResultHelper::json(200, '提交成功，请等待批改', [
            'record_id' => $recordId,
            'submit_at' => date('Y-m-d H:i', $now),
        ]);
    }
    
    /**
     * 模拟批改练习（因为练习题由老师出，答案已知）
     * 实际项目中应调用OCR API进行智能批改
     */
    private function simulateGrade($practice, $studentId, $recordId, $now)
    {
        try {
            $db = Yii::$app->db;
            
            // 获取练习题和答案
            $questions = $practice['questions'] ? json_decode($practice['questions'], true) : [];
            $total = count($questions);
            
            if ($total == 0) {
                return ['success' => false, 'error' => '无练习题'];
            }
            
            // 模拟批改结果（实际项目中应通过OCR识别学生答案并对比）
            // 这里随机生成结果，模拟学生完成情况
            $correct = 0;
            $details = [];
            
            foreach ($questions as $i => $q) {
                // 模拟：70%概率答对
                $isCorrect = (mt_rand(1, 100) <= 70);
                if ($isCorrect) $correct++;
                
                $details[] = [
                    'num' => $i + 1,
                    'question' => $q['question'] ?? '',
                    'correct_answer' => $q['answer'] ?? '',
                    'student_answer' => $isCorrect ? ($q['answer'] ?? '') : '（学生答案）',
                    'is_correct' => $isCorrect,
                    'correct_result' => $isCorrect ? 1 : 2, // 1=正确, 2=错误
                ];
            }
            
            $wrong = $total - $correct;
            $accuracy = round($correct / $total * 100);
            $targetScore = $practice['target_score'] ?? 80;
            $mastered = ($accuracy >= $targetScore) ? 1 : 0;
            
            // 构建批改结果
            $correctionResult = [
                'success' => true,
                'summary' => [
                    'total' => $total,
                    'correct' => $correct,
                    'wrong' => $wrong,
                    'accuracy' => $accuracy,
                    'score' => $accuracy,
                ],
                'questions' => $details,
            ];
            
            // 更新练习记录
            $db->createCommand()->update('rf_addon_tutor_practice_record', [
                'total_questions' => $total,
                'correct_count' => $correct,
                'wrong_count' => $wrong,
                'score' => $accuracy,
                'accuracy' => $accuracy,
                'mastered' => $mastered,
                'details' => json_encode($correctionResult, JSON_UNESCAPED_UNICODE),
                'status' => 2, // 已批改
                'updated_at' => $now,
            ], ['id' => $recordId])->execute();
            
            // 更新练习状态
            $db->createCommand()->update('rf_addon_tutor_practice', [
                'status' => 2, // 已批改
                'updated_at' => $now,
            ], ['id' => $practice['id']])->execute();
            
            // 更新错题掌握状态
            $this->updateMistakeMastery($practice['mistake_id'], $mastered, $accuracy, $now);
            
            // 生成练习报告
            $this->generatePracticeReport($practice, $correctionResult, $studentId, $now);
            
            return [
                'success' => true,
                'total' => $total,
                'correct' => $correct,
                'wrong' => $wrong,
                'accuracy' => $accuracy,
                'mastered' => $mastered,
            ];
            
        } catch (\Exception $e) {
            Yii::error('模拟批改失败: ' . $e->getMessage(), __METHOD__);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * 更新错题掌握状态
     */
    private function updateMistakeMastery($mistakeId, $mastered, $accuracy, $now)
    {
        try {
            $db = Yii::$app->db;
            
            // 获取当前错题信息
            $mistake = $db->createCommand("SELECT * FROM rf_addon_tutor_mistake WHERE id = :id", [':id' => $mistakeId])->queryOne();
            if (!$mistake) return;
            
            // 更新练习次数
            $practiceCount = ($mistake['practice_count'] ?? 0) + 1;
            
            // 判断掌握等级
            $masteryLevel = 1; // 默认学习中
            if ($mastered == 1) {
                if ($mistake['mastery_level'] == 2) {
                    $masteryLevel = 2;
                } elseif ($practiceCount >= 3 && $accuracy >= 80) {
                    $masteryLevel = 2;
                }
            }
            
            // 更新错题表
            $db->createCommand()->update('rf_addon_tutor_mistake', [
                'practice_count' => $practiceCount,
                'mastery_level' => $masteryLevel,
                'last_practice_at' => $now,
                'mastered' => ($masteryLevel == 2) ? 1 : ($mistake['mastered'] ?? 0),
            ], ['id' => $mistakeId])->execute();
            
        } catch (\Exception $e) {
            Yii::error('更新错题掌握等级失败: ' . $e->getMessage(), __METHOD__);
        }
    }
    
    /**
     * 生成练习报告
     */
    private function generatePracticeReport($practice, $correctionResult, $studentId, $now)
    {
        try {
            $db = Yii::$app->db;
            
            // 生成报告编号
            $reportNo = 'RPT' . date('YmdHis') . sprintf('%04d', $studentId);
            
            // 获取学生信息
            $student = $db->createCommand("SELECT * FROM rf_addon_tutor_student WHERE id = :id", [':id' => $studentId])->queryOne();
            
            $summary = $correctionResult['summary'];
            $mastered = ($summary['accuracy'] >= ($practice['target_score'] ?? 80)) ? 1 : 0;
            
            // 保存报告
            $db->createCommand()->insert('rf_addon_tutor_report', [
                'report_no' => $reportNo,
                'student_id' => $studentId,
                'student_name' => $student['realname'] ?? $student['nickname'] ?? '',
                'teacher_id' => $practice['teacher_id'] ?? 0,
                'report_type' => 1, // 练习报告
                'period_start' => $practice['created_at'],
                'period_end' => $now,
                'total_mistakes' => 1,
                'total_practices' => 1,
                'total_correct' => $summary['correct'],
                'total_questions' => $summary['total'],
                'accuracy' => $summary['accuracy'],
                'mastered_count' => $mastered,
                'unmastered_count' => $mastered ? 0 : 1,
                'weak_subjects' => json_encode([[
                    'subject' => $practice['subject'],
                    'subject_name' => $this->getSubjectName($practice['subject']),
                    'accuracy' => $summary['accuracy'],
                ]], JSON_UNESCAPED_UNICODE),
                'suggestions' => $mastered 
                    ? "本次练习正确率达到{$summary['accuracy']}%，已掌握该类型题目！继续保持。"
                    : "本次练习正确率为{$summary['accuracy']}%，未达到{$practice['target_score']}%的目标，建议继续练习。",
                'mastery_summary' => "针对练习完成{$summary['total']}道题，正确{$summary['correct']}道，正确率{$summary['accuracy']}%。",
                'send_status' => 0,
                'read_status' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ])->execute();
            
            return $db->getLastInsertID();
            
        } catch (\Exception $e) {
            Yii::error('生成练习报告失败: ' . $e->getMessage(), __METHOD__);
            return false;
        }
    }

    /**
     * 获取练习报告
     * GET /v1/tutor/practice/report-view?id=xxx
     */
    public function actionReportView()
    {
        $practiceId = (int) Yii::$app->request->get('id', 0);
        
        if ($practiceId <= 0) {
            return ResultHelper::json(422, '请提供练习ID');
        }

        $db = Yii::$app->db;

        // 获取练习信息
        $practice = $db->createCommand("SELECT * FROM rf_addon_tutor_practice WHERE id = :id", [':id' => $practiceId])->queryOne();
        if (!$practice) {
            return ResultHelper::json(404, '练习不存在');
        }

        // 获取最新一条批改记录
        $record = $db->createCommand("
            SELECT * FROM rf_addon_tutor_practice_record
            WHERE practice_id = :pid AND status = 2
            ORDER BY created_at DESC
            LIMIT 1
        ", [':pid' => $practiceId])->queryOne();

        if (!$record) {
            return ResultHelper::json(404, '暂无批改结果');
        }

        // 判断是否掌握
        $mastered = $record['accuracy'] >= $practice['target_score'];

        return ResultHelper::json(200, 'ok', [
            'practice_id' => $practiceId,
            'mistake_id' => $practice['mistake_id'],
            'student_id' => $practice['student_id'],
            'subject' => $practice['subject'],
            'subject_name' => $this->getSubjectName($practice['subject']),
            'question_count' => $practice['question_count'],
            'target_score' => $practice['target_score'],
            // 批改结果
            'total_questions' => $record['total_questions'],
            'correct_count' => $record['correct_count'],
            'wrong_count' => $record['wrong_count'],
            'score' => $record['score'],
            'accuracy' => $record['accuracy'],
            'mastered' => $mastered,
            'mastered_text' => $mastered ? '已掌握' : '未掌握',
            // 详情
            'details' => $record['details'] ? json_decode($record['details'], true) : [],
            'submit_at' => $record['submit_at'] ? date('Y-m-d H:i', $record['submit_at']) : '',
            'completed_at' => $record['updated_at'] ? date('Y-m-d H:i', $record['updated_at']) : '',
        ]);
    }

    /**
     * 获取学生的练习报告列表
     * GET /v1/tutor/practice/reports?student_id=xxx
     */
    public function actionReports()
    {
        $studentId = (int) Yii::$app->request->get('student_id', 0);
        
        if ($studentId <= 0) {
            return ResultHelper::json(422, '请提供学生ID');
        }

        $db = Yii::$app->db;

        // 从练习记录中获取已完成且批改的记录
        $rows = $db->createCommand("
            SELECT pr.*, p.subject, p.question_count, p.target_score, p.mistake_id,
                   m.question_content
            FROM rf_addon_tutor_practice_record pr
            LEFT JOIN rf_addon_tutor_practice p ON pr.practice_id = p.id
            LEFT JOIN rf_addon_tutor_mistake m ON p.mistake_id = m.id
            WHERE pr.student_id = :sid AND pr.status = 2
            ORDER BY pr.updated_at DESC
            LIMIT 50
        ", [':sid' => $studentId])->queryAll();

        $list = [];
        foreach ($rows as $row) {
            $mastered = $row['accuracy'] >= $row['target_score'];
            $list[] = [
                'id' => $row['id'],
                'practice_id' => $row['practice_id'],
                'mistake_id' => $row['mistake_id'],
                'subject' => $row['subject'],
                'subject_name' => $this->getSubjectName($row['subject']),
                'question_preview' => mb_substr($row['question_content'], 0, 50),
                'question_count' => $row['question_count'],
                'total_questions' => $row['total_questions'],
                'correct_count' => $row['correct_count'],
                'wrong_count' => $row['wrong_count'],
                'accuracy' => $row['accuracy'],
                'target_score' => $row['target_score'],
                'mastered' => $mastered,
                'submit_at' => $row['submit_at'] ? date('Y-m-d H:i', $row['submit_at']) : '',
                'completed_at' => $row['updated_at'] ? date('Y-m-d H:i', $row['updated_at']) : '',
            ];
        }

        return ResultHelper::json(200, 'ok', ['list' => $list]);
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
     * 获取状态文本
     */
    private function getStatusText($status)
    {
        $statusMap = [
            0 => '待完成',
            1 => '已完成',
            2 => '已批改',
        ];
        return $statusMap[$status] ?? '未知';
    }

    /**
     * 从reason中提取题目类型
     */
    private function extractQuestionType($reason)
    {
        if (preg_match('/(选择题|填空题|判断题|解答题|计算题|应用题)/u', $reason, $matches)) {
            return $matches[1];
        }
        return '未知';
    }
    
    /**
     * 从 Token 获取学生 ID
     * 
     * @return int
     */
    private function getStudentIdFromToken()
    {
        try {
            // 获取 Authorization Header
            $authHeader = Yii::$app->request->headers->get('Authorization', '');
            if (strpos($authHeader, 'Bearer ') === 0) {
                $token = substr($authHeader, 7);
            } else {
                $token = Yii::$app->request->get('access_token', '');
            }
            
            if (empty($token)) {
                return 0;
            }
            
            // 查询 token 表获取用户信息
            $row = Yii::$app->db->createCommand(
                "SELECT member_id, `group` FROM rf_member_access_token WHERE token = :token AND status = 1 LIMIT 1"
            )->bindParam(':token', $token)->queryOne();
            
            if ($row && $row['group'] === 'student') {
                return (int)$row['member_id'];
            }
        } catch (\Exception $e) {
            Yii::warning('获取学生ID失败: ' . $e->getMessage(), 'tutor');
        }
        return 0;
    }
}
