<?php

namespace addons\TutorPro\frontend\controllers;

use Yii;
use addons\TutorPro\common\models\Homework;
use addons\TutorPro\common\models\HomeworkSubmission;
use addons\TutorPro\common\models\HomeworkCorrectionProgress;
use addons\TutorPro\common\models\TutorStudent;
use yii\web\Controller;
use yii\web\UploadedFile;

/**
 * 学生端作业控制器
 */
class HomeworkController extends Controller
{
    /**
     * 我的作业列表
     */
    public function actionIndex()
    {
        $student = $this->getStudent();
        if (!$student) {
            return $this->redirect(['../site/login']);
        }

        $classId = $student->class_id;
        $request = Yii::$app->request;
        $subjectId = intval($request->get('subject_id', 0));

        $query = Homework::find()
            ->where(['class_id' => $classId])
            ->andWhere(['>', 'status', 0])
            ->orderBy('id DESC');

        if ($subjectId > 0) {
            $query->andWhere(['subject_id' => $subjectId]);
        }

        $totalCount = (clone $query)->count();
        $pagination = new \yii\data\Pagination([
            'totalCount' => $totalCount,
            'pageSize' => 15,
        ]);

        $homeworks = $query
            ->offset($pagination->offset)
            ->limit($pagination->limit)
            ->all();

        // 获取科目列表
        $subjects = \addons\TutorPro\common\models\Subject::find()
            ->where(['status' => 1])
            ->orderBy('sort')
            ->all();

        return $this->render('index', [
            'homeworks' => $homeworks,
            'pagination' => $pagination,
            'totalCount' => $totalCount,
            'subjects' => $subjects,
            'subjectId' => $subjectId,
            'student' => $student,
        ]);
    }

    /**
     * 作业详情
     */
    public function actionView()
    {
        $student = $this->getStudent();
        if (!$student) {
            return $this->redirect(['../site/login']);
        }

        $homeworkId = intval(Yii::$app->request->get('id', 0));
        if ($homeworkId <= 0) {
            return $this->redirect(['index']);
        }

        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            Yii::$app->session->setFlash('error', '作业不存在');
            return $this->redirect(['index']);
        }

        // 获取提交状态
        $submission = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId, 'student_id' => $student->id])
            ->one();

        return $this->render('view', [
            'homework' => $homework,
            'submission' => $submission,
            'student' => $student,
        ]);
    }

    /**
     * 提交作业
     */
    public function actionSubmit()
    {
        $student = $this->getStudent();
        if (!$student) {
            return $this->redirect(['../site/login']);
        }

        $request = Yii::$app->request;
        if (!$request->isPost) {
            return $this->redirect(['index']);
        }

        $homeworkId = intval($request->post('homework_id', 0));
        if ($homeworkId <= 0) {
            Yii::$app->session->setFlash('error', '请提供作业ID');
            return $this->redirect(['index']);
        }

        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            Yii::$app->session->setFlash('error', '作业不存在');
            return $this->redirect(['index']);
        }

        // 检查是否已提交
        $existing = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId, 'student_id' => $student->id])
            ->one();
        if ($existing && $existing->submit_status == 1) {
            Yii::$app->session->setFlash('error', '您已提交过该作业');
            return $this->redirect(['view', 'id' => $homeworkId]);
        }

        // 处理图片上传
        $imageUrls = [];
        $files = UploadedFile::getInstancesByName('submit_images');
        foreach ($files as $file) {
            $filename = 'homework_submit_' . $homeworkId . '_' . $student->id . '_' . time() . '.' . $file->extension;
            $uploadDir = dirname(Yii::getAlias('@frontend')) . '/web/uploads/homework';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $tempPath = $uploadDir . '/' . $filename;
            if ($file->saveAs($tempPath)) {
                $imageUrls[] = 'uploads/homework/' . $filename;
            }
        }

        $submitText = $request->post('submit_text', '');

        try {
            if (!$existing) {
                $existing = new HomeworkSubmission();
                $existing->homework_id = $homeworkId;
                $existing->student_id = $student->id;
                $existing->student_name = $student->name;
                $existing->class_id = $student->class_id;
                $existing->created_at = time();
                $existing->updated_at = time();
            }

            $existing->submit_images = json_encode($imageUrls, JSON_UNESCAPED_UNICODE);
            $existing->submit_text = $submitText;
            $existing->submit_status = 1;
            $existing->submit_at = time();
            $existing->correction_status = 0;
            $existing->correction_progress = '0/0';
            $existing->updated_at = time();

            if ($existing->save()) {
                // 触发自动批改
                if (!empty($imageUrls) && class_exists('\addons\TutorPro\common\services\BaiduCorrectionService')) {
                    $baiduService = new \addons\TutorPro\common\services\BaiduCorrectionService();
                    if ($baiduService->isConfigured()) {
                        Yii::$app->queue->push(new \addons\TutorPro\common\jobs\ProcessCorrectionJob([
                            'taskId' => 'hw_' . $homeworkId . '_' . $student->id . '_' . time(),
                            'imagePaths' => $imageUrls,
                            'submissionId' => $existing->id,
                            'homeworkId' => $homeworkId,
                        ]));
                    }
                }

                Yii::$app->session->setFlash('success', '作业提交成功！');
                return $this->redirect(['view', 'id' => $homeworkId]);
            } else {
                Yii::$app->session->setFlash('error', '提交失败: ' . json_encode($existing->errors));
            }
        } catch (\Exception $e) {
            Yii::$app->session->setFlash('error', '提交失败: ' . $e->getMessage());
        }

        return $this->redirect(['view', 'id' => $homeworkId]);
    }

    /**
     * 获取批改结果
     */
    public function actionGetResult()
    {
        $student = $this->getStudent();
        if (!$student) {
            return json_encode(['code' => 403, 'message' => '未登录']);
        }

        $homeworkId = intval(Yii::$app->request->get('homework_id', 0));
        if ($homeworkId <= 0) {
            return json_encode(['code' => 422, 'message' => '请提供作业ID']);
        }

        $submission = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId, 'student_id' => $student->id])
            ->one();

        if (!$submission) {
            return json_encode(['code' => 404, 'message' => '未找到提交记录']);
        }

        $progress = HomeworkCorrectionProgress::find()
            ->where(['submission_id' => $submission->id])
            ->orderBy('question_num')
            ->all();

        $correctCount = 0;
        $totalScore = 0;
        $questions = [];

        foreach ($progress as $p) {
            if ($p->is_correct == 1) $correctCount++;
            $totalScore += floatval($p->score ?? 0);
            $questions[] = [
                'question_num' => $p->question_num,
                'question_type' => $p->question_type,
                'student_answer' => $p->student_answer,
                'correct_answer' => $p->correct_answer,
                'is_correct' => $p->is_correct,
                'score' => $p->score,
                'correction_comment' => $p->correction_comment,
            ];
        }

        return json_encode([
            'code' => 200,
            'message' => 'success',
            'data' => [
                'correction_status' => $submission->correction_status,
                'correction_status_name' => $submission->getCorrectionStatusName(),
                'correction_progress' => $submission->correction_progress,
                'total_score' => $totalScore,
                'max_score' => $submission->max_score,
                'correct_count' => $correctCount,
                'total_questions' => count($questions),
                'questions' => $questions,
            ],
        ]);
    }

    /**
     * 获取当前学生
     */
    private function getStudent()
    {
        $userId = Yii::$app->user->id ?? 0;
        if (empty($userId)) {
            return null;
        }
        return TutorStudent::find()
            ->where(['user_id' => $userId, 'status' => 1])
            ->one();
    }
}
