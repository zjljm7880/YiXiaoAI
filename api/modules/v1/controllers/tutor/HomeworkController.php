<?php

namespace api\modules\v1\controllers\tutor;

use api\controllers\OnAuthController;
use Yii;
use common\helpers\ResultHelper;
use addons\TutorPro\common\models\Homework;
use addons\TutorPro\common\models\HomeworkSubmission;
use addons\TutorPro\common\models\HomeworkCorrectionProgress;
use addons\TutorPro\common\models\HomeworkScore;
use addons\TutorPro\common\models\TutorStudent;
use addons\TutorPro\common\models\TutorClass;
use addons\TutorPro\common\models\Teacher;
use addons\TutorPro\common\models\Subject;
use addons\TutorPro\common\models\ClassTeacher;

/**
 * 作业管理 API 控制器
 * 
 * 功能:
 * 1. 作业发布 - 教师发布作业（支持文字、图片、附件）
 * 2. 作业提交 - 学生拍照/上传提交作业
 * 3. 作业追踪 - 查看班级/个人提交进度
 * 4. 批改进度 - 实时追踪每道题批改状态
 * 5. 成绩汇总 - 自动统计成绩数据
 */
class HomeworkController extends OnAuthController
{
    public $modelClass = '';

    /**
     * 不用进行登录验证的方法
     */
    protected $authOptional = [];

    /**
     * 当前教师
     */
    private $teacher = null;

    /**
     * 当前学生
     */
    private $student = null;

    /**
     * 获取当前登录用户角色
     */
    private function getCurrentRole()
    {
        $userId = Yii::$app->user->id ?? 0;
        if (empty($userId)) {
            return ['role' => 'guest', 'id' => 0];
        }

        // 检查是否为教师（通过 rf_addon_tutor_teacher 的 user_id）
        $teacher = Teacher::find()
            ->where(['user_id' => $userId, 'status' => 1])
            ->one();
        if ($teacher) {
            return ['role' => 'teacher', 'id' => $teacher->id];
        }

        // 检查是否为学生：直接用 token 中的 member_id 匹配 rf_addon_tutor_student.id
        // 学生登录时 token.member_id = rf_addon_tutor_student.id
        $student = TutorStudent::findOne(['id' => $userId, 'status' => 1]);
        if ($student) {
            return ['role' => 'student', 'id' => $student->id];
        }

        return ['role' => 'guest', 'id' => 0];
    }

    // ==================== 1. 作业发布 ====================

    /**
     * 创建作业
     * 
     * POST /api/v1/tutor/homework/create
     * {
     *   "title": "数学作业 - 第三章",
     *   "type": "homework",
     *   "content": "完成第三章练习题",
     *   "subject_id": 1,
     *   "publish_mode": 2,
     *   "class_ids": [1, 2],
     *   "student_ids": [],
     *   "deadline": "2026-05-20 23:59:59",
     *   "questions": "[{\"num\":1,\"stem\":\"...\",\"type\":\"choice\"}]",
     *   "attachments": "[{\"name\":\"file.pdf\",\"url\":\"...\"}]",
     *   "status": 1
     * }
     */
    public function actionCreate()
    {
        $roleInfo = $this->getCurrentRole();
        if ($roleInfo['role'] !== 'teacher') {
            return ResultHelper::json(403, '只有教师可以发布作业');
        }

        $request = Yii::$app->request;
        if (!$request->isPost) {
            return ResultHelper::json(422, '请使用 POST 请求');
        }

        $data = $request->post();
        $teacher = Teacher::findOne(['user_id' => Yii::$app->user->id, 'status' => 1]);

        if (!$teacher) {
            return ResultHelper::json(403, '教师信息不存在');
        }

        $title = trim($data['title'] ?? '');
        $type = $data['type'] ?? 'homework';
        $content = $data['content'] ?? '';
        $subjectId = intval($data['subject_id'] ?? 0);
        $publishMode = intval($data['publish_mode'] ?? 2);
        $deadline = !empty($data['deadline']) ? strtotime($data['deadline']) : null;
        $status = intval($data['status'] ?? 1);
        $questions = $data['questions'] ?? null;
        $attachments = $data['attachments'] ?? null;

        if (empty($title)) {
            return ResultHelper::json(422, '作业标题不能为空');
        }

        if ($subjectId <= 0) {
            return ResultHelper::json(422, '请选择科目');
        }

        try {
            $homework = new Homework();
            $homework->title = $title;
            $homework->type = $type;
            $homework->content = $content;
            $homework->subject_id = $subjectId;
            $homework->teacher_id = $teacher->id;
            $homework->publish_mode = $publishMode;
            $homework->status = $status;
            $homework->deadline = $deadline;
            $homework->questions = is_string($questions) ? $questions : json_encode($questions, JSON_UNESCAPED_UNICODE);
            $homework->attachments = is_string($attachments) ? $attachments : json_encode($attachments, JSON_UNESCAPED_UNICODE);
            $homework->created_at = time();

            if ($status === 1) {
                $homework->published_at = time();
            }

            if (!$homework->save()) {
                return ResultHelper::json(500, '保存失败: ' . json_encode($homework->errors));
            }

            // 根据发布方式处理接收者
            if ($publishMode == 2) {
                // 班级发布
                $classIds = $data['class_ids'] ?? [];
                if (!empty($classIds)) {
                    $this->publishToClass($homework->id, $classIds, $teacher->id);
                }
            } else {
                // 单发
                $studentIds = $data['student_ids'] ?? [];
                if (!empty($studentIds)) {
                    $this->publishToStudents($homework->id, $studentIds, $teacher->id);
                }
            }

            return ResultHelper::json(200, '作业发布成功', [
                'id' => $homework->id,
                'title' => $homework->title,
                'status' => $homework->status,
                'status_name' => $homework->getStatusName(),
            ]);
        } catch (\Exception $e) {
            Yii::error('发布作业失败: ' . $e->getMessage(), 'homework');
            return ResultHelper::json(500, '发布作业失败: ' . $e->getMessage());
        }
    }

    /**
     * 发布到班级
     */
    private function publishToClass($homeworkId, $classIds, $teacherId)
    {
        foreach ($classIds as $classId) {
            $classStudents = TutorStudent::find()
                ->where(['class_id' => $classId, 'status' => 1])
                ->all();

            foreach ($classStudents as $student) {
                $submission = new HomeworkSubmission();
                $submission->homework_id = $homeworkId;
                $submission->student_id = $student->id;
                $submission->student_name = $student->name;
                $submission->class_id = $classId;
                $submission->submit_status = 0;
                $submission->correction_status = 0;
                $submission->created_at = time();
                $submission->updated_at = time();
                $submission->save();
            }
        }
    }

    /**
     * 发布到指定学生
     */
    private function publishToStudents($homeworkId, $studentIds, $teacherId)
    {
        foreach ($studentIds as $studentId) {
            $student = TutorStudent::findOne($studentId);
            if (!$student) {
                continue;
            }

            $submission = new HomeworkSubmission();
            $submission->homework_id = $homeworkId;
            $submission->student_id = $student->id;
            $submission->student_name = $student->name;
            $submission->class_id = $student->class_id;
            $submission->submit_status = 0;
            $submission->correction_status = 0;
            $submission->created_at = time();
            $submission->updated_at = time();
            $submission->save();
        }
    }

    // ==================== 2. 作业提交 ====================

    /**
     * 提交作业
     * 
     * POST /api/v1/tutor/homework/submit
     * {
     *   "homework_id": 1,
     *   "submit_images": ["base64_string", ...],
     *   "submit_files": ["file_urls", ...],
     *   "submit_text": "文字答案内容"
     * }
     */
    public function actionSubmit()
    {
        $roleInfo = $this->getCurrentRole();
        if ($roleInfo['role'] !== 'student') {
            return ResultHelper::json(403, '只有学生可以提交作业');
        }

        $request = Yii::$app->request;
        if (!$request->isPost) {
            return ResultHelper::json(422, '请使用 POST 请求');
        }

        $data = $request->post();
        $studentId = $roleInfo['id'];
        $homeworkId = intval($data['homework_id'] ?? 0);

        if ($homeworkId <= 0) {
            return ResultHelper::json(422, '请提供作业ID');
        }

        // 检查作业是否存在且已发布
        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            return ResultHelper::json(404, '作业不存在');
        }

        if ($homework->status != 1 && $homework->status != 2) {
            return ResultHelper::json(400, '作业未发布或已关闭');
        }

        // 检查是否已截止
        if ($homework->isExpired()) {
            return ResultHelper::json(400, '作业已截止，无法提交');
        }

        // 检查是否已提交
        $existing = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId, 'student_id' => $studentId])
            ->one();
        if ($existing && $existing->submit_status == 1) {
            return ResultHelper::json(400, '您已提交过该作业');
        }

        try {
            // 处理图片上传
            $imageUrls = [];
            $files = \yii\web\UploadedFile::getInstancesByName('submit_images');
            if (!empty($files)) {
                foreach ($files as $file) {
                    $filename = 'homework_submit_' . $homeworkId . '_' . $studentId . '_' . time() . '.' . $file->extension;
                    $uploadDir = dirname(Yii::getAlias('@api')) . '/web/uploads/homework';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    $tempPath = $uploadDir . '/' . $filename;
                    if ($file->saveAs($tempPath)) {
                        $imageUrls[] = 'uploads/homework/' . $filename;
                    }
                }
            }

            // 处理 base64 图片
            $base64Images = $data['submit_images'] ?? [];
            if (is_array($base64Images)) {
                foreach ($base64Images as $idx => $base64) {
                    if (!empty($base64) && is_string($base64)) {
                        $filename = 'homework_submit_' . $homeworkId . '_' . $studentId . '_b64_' . $idx . '_' . time() . '.jpg';
                        $uploadDir = dirname(Yii::getAlias('@api')) . '/web/uploads/homework';
                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0755, true);
                        }
                        $tempPath = $uploadDir . '/' . $filename;

                        $imgData = $base64;
                        if (strpos($base64, 'data:') === 0) {
                            if (preg_match('/^data:image\/\w+;base64,(.+)$/', $base64, $matches)) {
                                $imgData = $matches[1];
                            }
                        }

                        $decoded = base64_decode($imgData);
                        if ($decoded !== false && file_put_contents($tempPath, $decoded) !== false) {
                            $imageUrls[] = 'uploads/homework/' . $filename;
                        }
                    }
                }
            }

            // 创建或更新提交记录
            if (!$existing) {
                $existing = new HomeworkSubmission();
                $existing->homework_id = $homeworkId;
                $existing->student_id = $studentId;
                $existing->student_name = '';
                $existing->class_id = $homework->class_id;
                $existing->created_at = time();
                $existing->updated_at = time();
            }

            $existing->submit_images = json_encode($imageUrls, JSON_UNESCAPED_UNICODE);
            $existing->submit_files = is_string($data['submit_files'] ?? null) 
                ? $data['submit_files'] 
                : json_encode($data['submit_files'] ?? [], JSON_UNESCAPED_UNICODE);
            $existing->submit_text = $data['submit_text'] ?? '';
            $existing->submit_status = 1;
            $existing->submit_at = time();
            $existing->correction_status = 0;
            $existing->correction_progress = '0/0';
            $existing->updated_at = time();

            if ($existing->save()) {
                // 更新作业统计
                $this->updateHomeworkStats($homeworkId);

                // 触发自动批改（如果配置了百度批改服务）
                if (!empty($imageUrls) && class_exists('\addons\TutorPro\common\services\BaiduCorrectionService')) {
                    $baiduService = new \addons\TutorPro\common\services\BaiduCorrectionService();
                    if ($baiduService->isConfigured()) {
                        // 异步触发批改
                        Yii::$app->queue->push(new \addons\TutorPro\common\jobs\ProcessCorrectionJob([
                            'taskId' => 'hw_' . $homeworkId . '_' . $studentId . '_' . time(),
                            'imagePaths' => $imageUrls,
                            'submissionId' => $existing->id,
                            'homeworkId' => $homeworkId,
                        ]));
                    }
                }

                return ResultHelper::json(200, '作业提交成功', [
                    'submission_id' => $existing->id,
                    'submit_at' => date('Y-m-d H:i:s', $existing->submit_at),
                    'image_count' => count($imageUrls),
                ]);
            }

            return ResultHelper::json(500, '提交失败: ' . json_encode($existing->errors));
        } catch (\Exception $e) {
            Yii::error('提交作业失败: ' . $e->getMessage(), 'homework');
            return ResultHelper::json(500, '提交作业失败: ' . $e->getMessage());
        }
    }

    // ==================== 3. 作业追踪 ====================

    /**
     * 获取作业列表
     * 
     * GET /api/v1/tutor/homework/list?role=teacher|student&class_id=1&page=1
     */
    public function actionList()
    {
        $roleInfo = $this->getCurrentRole();
        $request = Yii::$app->request;
        $page = intval($request->get('page', 1));
        $pageSize = intval($request->get('page_size', 20));

        if ($roleInfo['role'] === 'teacher') {
            return $this->actionTeacherList($page, $pageSize);
        } elseif ($roleInfo['role'] === 'student') {
            return $this->actionStudentList($page, $pageSize);
        }

        return ResultHelper::json(403, '未授权');
    }

    /**
     * 教师端作业列表
     */
    private function actionTeacherList($page, $pageSize)
    {
        $teacher = Teacher::findOne(['user_id' => Yii::$app->user->id, 'status' => 1]);
        if (!$teacher) {
            return ResultHelper::json(403, '教师信息不存在');
        }

        $request = Yii::$app->request;
        $classId = intval($request->get('class_id', 0));
        $subjectId = intval($request->get('subject_id', 0));
        $status = intval($request->get('status', -1));
        $type = $request->get('type', '');

        $query = Homework::find()
            ->where(['teacher_id' => $teacher->id])
            ->orderBy('id DESC');

        if ($classId > 0) {
            // 获取该班级的学生ID
            $studentIds = TutorStudent::find()
                ->where(['class_id' => $classId])
                ->column('id');
            if (!empty($studentIds)) {
                $query->andWhere(['student_id' => $studentIds]);
            }
        }

        if ($subjectId > 0) {
            $query->andWhere(['subject_id' => $subjectId]);
        }

        if ($status >= 0) {
            $query->andWhere(['status' => $status]);
        }

        if (!empty($type)) {
            $query->andWhere(['type' => $type]);
        }

        $totalCount = (clone $query)->count();
        $homeworks = $query
            ->offset(($page - 1) * $pageSize)
            ->limit($pageSize)
            ->all();

        $result = [];
        foreach ($homeworks as $hw) {
            $stats = $hw->getSubmissionStats();
            $scoreStats = $hw->getScoreStats();

            $result[] = [
                'id' => $hw->id,
                'title' => $hw->title,
                'type' => $hw->type,
                'type_name' => $hw->getTypeName(),
                'subject_id' => $hw->subject_id,
                'subject_name' => $hw->subject ? $hw->subject->name : '',
                'class_id' => $hw->class_id,
                'class_name' => $hw->class ? $hw->class->name : '',
                'status' => $hw->status,
                'status_name' => $hw->getStatusName(),
                'publish_mode' => $hw->publish_mode,
                'publish_mode_name' => $hw->getPublishModeName(),
                'deadline' => $hw->deadline ? date('Y-m-d H:i:s', $hw->deadline) : '',
                'published_at' => $hw->published_at ? date('Y-m-d H:i:s', $hw->published_at) : '',
                'created_at' => date('Y-m-d H:i:s', $hw->created_at),
                'stats' => [
                    'total_students' => $stats['total'],
                    'submitted' => $stats['submitted'],
                    'corrected' => $stats['corrected'],
                    'submit_rate' => $stats['total'] > 0 ? round($stats['submitted'] / $stats['total'] * 100, 1) : 0,
                    'correction_rate' => $stats['submitted'] > 0 ? round($stats['corrected'] / $stats['submitted'] * 100, 1) : 0,
                ],
                'score_stats' => $scoreStats,
            ];
        }

        return ResultHelper::json(200, '获取成功', [
            'list' => $result,
            'total' => $totalCount,
            'page' => $page,
            'page_size' => $pageSize,
            'page_count' => ceil($totalCount / $pageSize),
        ]);
    }

    /**
     * 学生端作业列表
     */
    private function actionStudentList($page, $pageSize)
    {
        $studentId = $this->getCurrentRole()['id'];
        $student = TutorStudent::findOne($studentId);
        if (!$student) {
            return ResultHelper::json(404, '学生信息不存在');
        }

        $request = Yii::$app->request;
        $classId = intval($request->get('class_id', $student->class_id));
        $subjectId = intval($request->get('subject_id', 0));
        $status = intval($request->get('status', -1));

        // 获取该学生被布置的作业（通过提交记录表关联，因为 homework.class_id 未填充）
        $subQuery = HomeworkSubmission::find()
            ->select('homework_id')
            ->where(['student_id' => $studentId]);

        $query = Homework::find()
            ->where(['id' => $subQuery])
            ->andWhere(['>', 'status', 0]) // 已发布的作业
            ->orderBy('id DESC');

        if ($subjectId > 0) {
            $query->andWhere(['subject_id' => $subjectId]);
        }

        if ($status >= 0) {
            $query->andWhere(['status' => $status]);
        }

        $totalCount = (clone $query)->count();
        $homeworks = $query
            ->offset(($page - 1) * $pageSize)
            ->limit($pageSize)
            ->all();

        $result = [];
        foreach ($homeworks as $hw) {
            // 获取该学生的提交状态
            $submission = HomeworkSubmission::find()
                ->where(['homework_id' => $hw->id, 'student_id' => $studentId])
                ->one();

            $result[] = [
                'id' => $hw->id,
                'title' => $hw->title,
                'type' => $hw->type,
                'type_name' => $hw->getTypeName(),
                'subject_id' => $hw->subject_id,
                'subject_name' => $hw->subject ? $hw->subject->name : '',
                'content' => $hw->content,
                'questions' => $hw->questions ? json_decode($hw->questions, true) : [],
                'attachments' => $hw->getAttachmentsArray(),
                'deadline' => $hw->deadline ? date('Y-m-d H:i:s', $hw->deadline) : '',
                'published_at' => $hw->published_at ? date('Y-m-d H:i:s', $hw->published_at) : '',
                'is_expired' => $hw->isExpired(),
                'submission' => $submission ? [
                    'id' => $submission->id,
                    'submit_status' => $submission->submit_status,
                    'submit_status_name' => $submission->getSubmitStatusName(),
                    'submit_at' => $submission->submit_at ? date('Y-m-d H:i:s', $submission->submit_at) : '',
                    'correction_status' => $submission->correction_status,
                    'correction_status_name' => $submission->getCorrectionStatusName(),
                    'correction_progress' => $submission->correction_progress,
                    'total_score' => $submission->total_score,
                    'max_score' => $submission->max_score,
                ] : [
                    'submit_status' => 0,
                    'submit_status_name' => '未提交',
                    'correction_status' => 0,
                    'correction_status_name' => '待批改',
                    'correction_progress' => '0/0',
                    'total_score' => 0,
                    'max_score' => 0,
                ],
            ];
        }

        return ResultHelper::json(200, '获取成功', [
            'list' => $result,
            'total' => $totalCount,
            'page' => $page,
            'page_size' => $pageSize,
            'page_count' => ceil($totalCount / $pageSize),
        ]);
    }

    // ==================== 4. 批改进度 ====================

    /**
     * 获取批改进度
     * 
     * GET /api/v1/tutor/homework/correction-progress?homework_id=1&student_id=1
     */
    public function actionCorrectionProgress()
    {
        $roleInfo = $this->getCurrentRole();
        $request = Yii::$app->request;
        $homeworkId = intval($request->get('homework_id', 0));
        $studentId = intval($request->get('student_id', 0));

        if ($homeworkId <= 0) {
            return ResultHelper::json(422, '请提供作业ID');
        }

        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            return ResultHelper::json(404, '作业不存在');
        }

        // 教师可以查看班级所有学生的批改进度
        if ($roleInfo['role'] === 'teacher') {
            if ($studentId > 0) {
                return $this->actionGetStudentProgress($homeworkId, $studentId);
            }
            return $this->actionGetClassProgress($homeworkId);
        }

        // 学生只能查看自己的
        if ($roleInfo['role'] === 'student' && $roleInfo['id'] == $studentId) {
            return $this->actionGetStudentProgress($homeworkId, $studentId);
        }

        return ResultHelper::json(403, '无权查看');
    }

    /**
     * 获取单个学生批改进度
     */
    private function actionGetStudentProgress($homeworkId, $studentId)
    {
        $submission = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId, 'student_id' => $studentId])
            ->one();

        if (!$submission) {
            return ResultHelper::json(404, '未找到提交记录');
        }

        $progress = HomeworkCorrectionProgress::find()
            ->where(['submission_id' => $submission->id])
            ->orderBy('question_num')
            ->all();

        $correctCount = 0;
        $totalQuestions = count($progress);
        $totalScore = 0;

        foreach ($progress as $p) {
            if ($p->is_correct == 1) {
                $correctCount++;
            }
            $totalScore += floatval($p->score ?? 0);
        }

        return ResultHelper::json(200, '获取成功', [
            'submission_id' => $submission->id,
            'student_id' => $studentId,
            'student_name' => $submission->student_name,
            'correction_status' => $submission->correction_status,
            'correction_status_name' => $submission->getCorrectionStatusName(),
            'correction_progress' => $submission->correction_progress,
            'total_score' => $totalScore,
            'max_score' => $submission->max_score,
            'correct_count' => $correctCount,
            'total_questions' => $totalQuestions,
            'questions' => array_map(function ($p) {
                return [
                    'question_num' => $p->question_num,
                    'question_type' => $p->question_type,
                    'student_answer' => $p->student_answer,
                    'correct_answer' => $p->correct_answer,
                    'is_correct' => $p->is_correct,
                    'score' => $p->score,
                    'correction_status' => $p->correction_status,
                    'correction_status_name' => $p->getCorrectionStatusName(),
                    'correction_comment' => $p->correction_comment,
                ];
            }, $progress),
        ]);
    }

    /**
     * 获取班级批改进度
     */
    private function actionGetClassProgress($homeworkId)
    {
        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            return ResultHelper::json(404, '作业不存在');
        }

        $submissions = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId])
            ->orderBy('student_id')
            ->all();

        $result = [];
        foreach ($submissions as $sub) {
            $progress = HomeworkCorrectionProgress::find()
                ->where(['submission_id' => $sub->id])
                ->count();

            $total = HomeworkCorrectionProgress::find()
                ->where(['homework_id' => $homeworkId])
                ->andWhere(['student_id' => $sub->student_id])
                ->count();

            $result[] = [
                'student_id' => $sub->student_id,
                'student_name' => $sub->student_name,
                'submit_status' => $sub->submit_status,
                'submit_status_name' => $sub->getSubmitStatusName(),
                'correction_status' => $sub->correction_status,
                'correction_status_name' => $sub->getCorrectionStatusName(),
                'correction_progress' => $total > 0 ? $sub->correction_progress : '0/0',
                'total_score' => $sub->total_score,
                'max_score' => $sub->max_score,
            ];
        }

        // 汇总统计
        $totalStudents = count($submissions);
        $submittedCount = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId, 'submit_status' => 1])
            ->count();
        $correctedCount = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId, 'correction_status' => 2])
            ->count();

        $scoreStats = $homework->getScoreStats();

        return ResultHelper::json(200, '获取成功', [
            'homework_id' => $homeworkId,
            'homework_title' => $homework->title,
            'summary' => [
                'total_students' => $totalStudents,
                'submitted_count' => $submittedCount,
                'corrected_count' => $correctedCount,
                'submit_rate' => $totalStudents > 0 ? round($submittedCount / $totalStudents * 100, 1) : 0,
                'correction_rate' => $submittedCount > 0 ? round($correctedCount / $submittedCount * 100, 1) : 0,
            ],
            'score_stats' => $scoreStats,
            'students' => $result,
        ]);
    }

    // ==================== 5. 成绩汇总 ====================

    /**
     * 获取成绩汇总
     * 
     * GET /api/v1/tutor/homework/score?homework_id=1
     */
    public function actionScore()
    {
        $roleInfo = $this->getCurrentRole();
        $request = Yii::$app->request;
        $homeworkId = intval($request->get('homework_id', 0));

        if ($homeworkId <= 0) {
            return ResultHelper::json(422, '请提供作业ID');
        }

        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            return ResultHelper::json(404, '作业不存在');
        }

        // 获取成绩统计
        $scoreStats = $homework->getScoreStats();

        // 计算分数分布
        $submissions = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId])
            ->andWhere(['>', 'total_score', 0])
            ->all();

        $distribution = [
            '100-90' => 0,  // 优秀
            '89-80' => 0,   // 良好
            '79-70' => 0,   // 中等
            '69-60' => 0,   // 及格
            '59-0' => 0,    // 不及格
        ];

        $scores = [];
        foreach ($submissions as $sub) {
            $score = floatval($sub->total_score ?? 0);
            $scores[] = $score;
            if ($score >= 90) {
                $distribution['100-90']++;
            } elseif ($score >= 80) {
                $distribution['89-80']++;
            } elseif ($score >= 70) {
                $distribution['79-70']++;
            } elseif ($score >= 60) {
                $distribution['69-60']++;
            } else {
                $distribution['59-0']++;
            }
        }

        // 计算中位数
        $median = 0;
        if (!empty($scores)) {
            sort($scores);
            $mid = intdiv(count($scores), 2);
            if (count($scores) % 2 == 0) {
                $median = round(($scores[$mid - 1] + $scores[$mid]) / 2, 2);
            } else {
                $median = $scores[$mid];
            }
        }

        // 保存成绩汇总
        $scoreRecord = HomeworkScore::findByHomeworkClass($homeworkId, $homework->class_id);
        if (!$scoreRecord) {
            $scoreRecord = new HomeworkScore();
            $scoreRecord->homework_id = $homeworkId;
            $scoreRecord->class_id = $homework->class_id;
            $scoreRecord->subject_id = $homework->subject_id;
            $scoreRecord->created_at = time();
        }
        $scoreRecord->total_students = $homework->total_submitted ?? 0;
        $scoreRecord->submitted_count = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId, 'submit_status' => 1])
            ->count();
        $scoreRecord->corrected_count = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId, 'correction_status' => 2])
            ->count();
        $scoreRecord->avg_score = $scoreStats['avg_score'];
        $scoreRecord->max_score = $scoreStats['max_score'];
        $scoreRecord->min_score = $scoreStats['min_score'];
        $scoreRecord->median_score = $median;
        $scoreRecord->score_distribution = json_encode($distribution, JSON_UNESCAPED_UNICODE);
        $scoreRecord->updated_at = time();
        $scoreRecord->save();

        // 获取学生成绩明细
        $studentScores = [];
        $submissionsDetail = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId])
            ->orderBy('total_score DESC')
            ->all();

        foreach ($submissionsDetail as $i => $sub) {
            $studentScores[] = [
                'rank' => $i + 1,
                'student_id' => $sub->student_id,
                'student_name' => $sub->student_name,
                'total_score' => $sub->total_score,
                'max_score' => $sub->max_score,
                'correction_status' => $sub->correction_status,
                'correction_status_name' => $sub->getCorrectionStatusName(),
            ];
        }

        return ResultHelper::json(200, '获取成功', [
            'homework_id' => $homeworkId,
            'homework_title' => $homework->title,
            'summary' => [
                'total_students' => $homework->total_submitted ?? 0,
                'submitted_count' => $scoreRecord->submitted_count,
                'corrected_count' => $scoreRecord->corrected_count,
                'avg_score' => $scoreStats['avg_score'],
                'max_score' => $scoreStats['max_score'],
                'min_score' => $scoreStats['min_score'],
                'median_score' => $median,
                'submit_rate' => ($homework->total_submitted ?? 0) > 0 
                    ? round($scoreRecord->submitted_count / ($homework->total_submitted ?? 1) * 100, 1) 
                    : 0,
                'correction_rate' => $scoreRecord->submitted_count > 0 
                    ? round($scoreRecord->corrected_count / $scoreRecord->submitted_count * 100, 1) 
                    : 0,
            ],
            'score_distribution' => $distribution,
            'student_scores' => $studentScores,
        ]);
    }

    /**
     * 更新作业统计
     */
    private function updateHomeworkStats($homeworkId)
    {
        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            return;
        }

        $stats = $homework->getSubmissionStats();
        Yii::$app->db->createCommand()->update('rf_addon_tutor_homework', [
            'total_submitted' => $stats['submitted'],
            'total_corrected' => $stats['corrected'],
            'updated_at' => time(),
        ], ['id' => $homeworkId])->execute();
    }

    /**
     * 获取作业详情
     */
    public function actionDetail()
    {
        $request = Yii::$app->request;
        $homeworkId = intval($request->get('id', 0));

        if ($homeworkId <= 0) {
            return ResultHelper::json(422, '请提供作业ID');
        }

        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            return ResultHelper::json(404, '作业不存在');
        }

        // 获取当前用户角色
        $roleInfo = $this->getCurrentRole();
        $userId = Yii::$app->user->id ?? 0;

        // 获取当前用户的提交状态
        $submissionData = null;
        if ($userId > 0) {
            $submission = HomeworkSubmission::find()
                ->where(['homework_id' => $homeworkId, 'student_id' => $userId])
                ->one();
            if ($submission) {
                $submissionData = [
                    'id' => $submission->id,
                    'submit_status' => $submission->submit_status,
                    'submit_status_name' => $submission->getSubmitStatusName(),
                    'submit_at' => $submission->submit_at ? date('Y-m-d H:i:s', $submission->submit_at) : '',
                    'correction_status' => $submission->correction_status,
                    'correction_status_name' => $submission->getCorrectionStatusName(),
                    'correction_progress' => $submission->correction_progress,
                    'total_score' => $submission->total_score,
                    'max_score' => $submission->max_score,
                ];
            } else {
                $submissionData = [
                    'submit_status' => 0,
                    'submit_status_name' => '未提交',
                    'correction_status' => 0,
                    'correction_status_name' => '待批改',
                    'correction_progress' => '0/0',
                    'total_score' => 0,
                    'max_score' => 0,
                ];
            }
        }

        $stats = $homework->getSubmissionStats();
        $scoreStats = $homework->getScoreStats();

        return ResultHelper::json(200, '获取成功', [
            'id' => $homework->id,
            'title' => $homework->title,
            'type' => $homework->type,
            'type_name' => $homework->getTypeName(),
            'content' => $homework->content,
            'subject_id' => $homework->subject_id,
            'subject_name' => $homework->subject ? $homework->subject->name : '',
            'class_id' => $homework->class_id,
            'class_name' => $homework->class ? $homework->class->name : '',
            'publish_mode' => $homework->publish_mode,
            'publish_mode_name' => $homework->getPublishModeName(),
            'status' => $homework->status,
            'status_name' => $homework->getStatusName(),
            'questions' => $homework->questions ? json_decode($homework->questions, true) : [],
            'attachments' => $homework->getAttachmentsArray(),
            'deadline' => $homework->deadline ? date('Y-m-d H:i:s', $homework->deadline) : '',
            'published_at' => $homework->published_at ? date('Y-m-d H:i:s', $homework->published_at) : '',
            'created_at' => date('Y-m-d H:i:s', $homework->created_at),
            'is_expired' => $homework->isExpired(),
            'submission' => $submissionData,
            'stats' => [
                'total_students' => $stats['total'],
                'submitted' => $stats['submitted'],
                'corrected' => $stats['corrected'],
                'submit_rate' => $stats['total'] > 0 ? round($stats['submitted'] / $stats['total'] * 100, 1) : 0,
                'correction_rate' => $stats['submitted'] > 0 ? round($stats['corrected'] / $stats['submitted'] * 100, 1) : 0,
            ],
            'score_stats' => $scoreStats,
        ]);
    }

    /**
     * 获取教师学生列表
     * GET /api/v1/tutor/homework/students
     */
    public function actionStudents()
    {
        $teacher = Teacher::findOne(['user_id' => Yii::$app->user->id, 'status' => 1]);
        if (!$teacher) {
            return ResultHelper::json(404, '教师信息不存在');
        }

        $students = TutorStudent::find()
            ->where(['teacher_id' => $teacher->id, 'status' => 1])
            ->orderBy('id')
            ->all();

        $list = array_map(function ($s) {
            return [
                'id' => $s->id,
                'name' => $s->name,
                'class_id' => $s->class_id,
                'class_name' => $s->class ? $s->class->name : '',
            ];
        }, $students);

        return ResultHelper::json(200, '获取成功', ['list' => $list]);
    }

    /**
     * 更新作业
     * POST /api/v1/tutor/homework/update
     * { id, title, type, content, subject_id, publish_mode, class_ids, student_ids, deadline, status, questions }
     */
    public function actionUpdate($id = null)
    {
        $request = Yii::$app->request;
        $homeworkId = intval($request->post('id', 0));

        if ($homeworkId <= 0) {
            return ResultHelper::json(422, '请提供作业ID');
        }

        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            return ResultHelper::json(404, '作业不存在');
        }

        // 验证教师权限
        $teacher = Teacher::findOne(['user_id' => Yii::$app->user->id, 'status' => 1]);
        if (!$teacher || $homework->teacher_id != $teacher->id) {
            return ResultHelper::json(403, '无权编辑此作业');
        }

        $title = trim($request->post('title', ''));
        if (empty($title)) {
            return ResultHelper::json(422, '请输入作业标题');
        }

        $homework->title = $title;
        $homework->type = $request->post('type', $homework->type);
        $homework->content = $request->post('content', $homework->content);
        $homework->subject_id = intval($request->post('subject_id', $homework->subject_id));
        $homework->publish_mode = intval($request->post('publish_mode', $homework->publish_mode));
        $homework->class_id = $request->post('class_id', $homework->class_id);
        $homework->deadline = !empty($request->post('deadline')) ? strtotime($request->post('deadline')) : $homework->deadline;
        $homework->status = intval($request->post('status', $homework->status));
        
        // 更新题目
        $questions = $request->post('questions');
        if ($questions !== null && is_array($questions)) {
            $homework->questions = json_encode($questions, JSON_UNESCAPED_UNICODE);
        }
        
        // 更新截止时间
        $deadlineStr = $request->post('deadline');
        if ($deadlineStr) {
            $homework->deadline = strtotime($deadlineStr);
        }

        if ($homework->save()) {
            return ResultHelper::json(200, '更新成功', ['id' => $homework->id]);
        }

        return ResultHelper::json(500, '更新失败: ' . json_encode($homework->getErrors()));
    }
}
