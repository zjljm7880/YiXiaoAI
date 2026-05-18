<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use addons\TutorPro\common\models\Teacher;
use addons\TutorPro\common\models\Subject;
use addons\TutorPro\common\models\ClassTeacher;
use addons\TutorPro\common\models\Homework;
use addons\TutorPro\common\models\HomeworkSubmission;
use addons\TutorPro\common\models\HomeworkScore;
use addons\TutorPro\common\models\TutorStudent;
use addons\TutorPro\common\models\TutorClass;
use common\components\BackendController;
use yii\data\ActiveDataProvider;

/**
 * 作业管理控制器（教师端后台）
 * 
 * 功能:
 * 1. 作业发布 - 创建/编辑作业
 * 2. 作业列表 - 查看所有作业及统计
 * 3. 作业详情 - 查看作业内容及提交统计
 * 4. 提交管理 - 查看学生提交情况
 * 5. 成绩汇总 - 查看成绩统计
 */
class HomeworkController extends BaseController
{
    /**
     * 作业列表
     */
    public function actionIndex()
    {
        $teacher = $this->getTeacher();
        $request = Yii::$app->request;
        
        $classId = intval($request->get('class_id', 0));
        $subjectId = intval($request->get('subject_id', 0));
        $status = intval($request->get('status', -1));
        $type = $request->get('type', '');

        $query = Homework::find()
            ->where(['teacher_id' => $teacher->id])
            ->orderBy('id DESC');

        if ($classId > 0) {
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
        
        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => ['pageSize' => 20],
        ]);

        // 统计概览
        $publishedCount = Homework::find()
            ->where(['teacher_id' => $teacher->id, 'status' => 1])
            ->count();
        $ongoingCount = Homework::find()
            ->where(['teacher_id' => $teacher->id, 'status' => 2])
            ->count();
        $expiredCount = Homework::find()
            ->where(['teacher_id' => $teacher->id, 'status' => 3])
            ->count();

        $classList = $this->getTeacherClasses($teacher);
        $subjects = $this->getTeacherSubjects($teacher);

        return $this->render('index', [
            'dataProvider' => $dataProvider,
            'totalCount' => $totalCount,
            'publishedCount' => $publishedCount,
            'ongoingCount' => $ongoingCount,
            'expiredCount' => $expiredCount,
            'classList' => $classList,
            'subjects' => $subjects,
            'classId' => $classId,
            'subjectId' => $subjectId,
            'status' => $status,
            'type' => $type,
        ]);
    }

    /**
     * 发布作业
     */
    public function actionCreate()
    {
        $teacher = $this->getTeacher();
        $request = Yii::$app->request;

        if ($request->isPost) {
            $data = $request->post();
            $title = trim($data['title'] ?? '');
            $type = $data['type'] ?? 'homework';
            $content = $data['content'] ?? '';
            $subjectId = intval($data['subject_id'] ?? 0);
            $publishMode = intval($data['publish_mode'] ?? 2);
            $deadline = !empty($data['deadline']) ? strtotime($data['deadline']) : null;
            $status = intval($data['status'] ?? 1);
            $questions = $data['questions'] ?? null;

            if (empty($title)) {
                Yii::$app->session->setFlash('error', '作业标题不能为空');
                return $this->redirect(['create']);
            }

            if ($subjectId <= 0) {
                Yii::$app->session->setFlash('error', '请选择科目');
                return $this->redirect(['create']);
            }

            $homework = new Homework();
            $homework->title = $title;
            $homework->type = $type;
            $homework->content = $content;
            $homework->subject_id = $subjectId;
            $homework->teacher_id = $teacher->id;
            $homework->publish_mode = $publishMode;
            $homework->status = $status;
            $homework->deadline = $deadline;
            $homework->questions = is_array($questions) ? json_encode($questions, JSON_UNESCAPED_UNICODE) : ($questions ?? null);
            $homework->created_at = time();

            if ($status == 1) {
                $homework->published_at = time();
            }

            if ($homework->save()) {
                // 根据发布方式处理
                if ($publishMode == 2) {
                    $classIds = $data['class_ids'] ?? [];
                    if (!empty($classIds)) {
                        $this->publishToClass($homework->id, $classIds);
                    }
                } else {
                    $studentIds = $data['student_ids'] ?? [];
                    if (!empty($studentIds)) {
                        $this->publishToStudents($homework->id, $studentIds);
                    }
                }

                Yii::$app->session->setFlash('success', '作业发布成功');
                return $this->redirect(['index']);
            } else {
                Yii::$app->session->setFlash('error', '保存失败: ' . json_encode($homework->errors));
            }
        }

        $subjects = $this->getTeacherSubjects($teacher);
        $classList = $this->getTeacherClasses($teacher);
        $students = $this->getTeacherStudents($teacher);

        return $this->render('create', [
            'subjects' => $subjects,
            'classList' => $classList,
            'students' => $students,
        ]);
    }

    /**
     * 发布到班级
     */
    private function publishToClass($homeworkId, $classIds)
    {
        foreach ($classIds as $classId) {
            $students = TutorStudent::find()
                ->where(['class_id' => $classId, 'status' => 1])
                ->all();

            foreach ($students as $student) {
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
    private function publishToStudents($homeworkId, $studentIds)
    {
        foreach ($studentIds as $studentId) {
            $student = TutorStudent::findOne($studentId);
            if (!$student) continue;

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

    /**
     * 作业详情
     */
    public function actionView()
    {
        $id = Yii::$app->request->get('id');
        $homework = Homework::findOne($id);
        
        if (!$homework) {
            Yii::$app->session->setFlash('error', '作业不存在');
            return $this->redirect(['index']);
        }

        $teacher = $this->getTeacher();
        if ($homework->teacher_id != $teacher->id) {
            Yii::$app->session->setFlash('error', '无权查看该作业');
            return $this->redirect(['index']);
        }

        return $this->render('view', [
            'homework' => $homework,
        ]);
    }

    /**
     * 提交管理
     */
    public function actionSubmissions()
    {
        $homeworkId = intval(Yii::$app->request->get('homework_id', 0));
        if ($homeworkId <= 0) {
            return $this->redirect(['index']);
        }

        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            Yii::$app->session->setFlash('error', '作业不存在');
            return $this->redirect(['index']);
        }

        $teacher = $this->getTeacher();
        if ($homework->teacher_id != $teacher->id) {
            Yii::$app->session->setFlash('error', '无权查看该作业');
            return $this->redirect(['index']);
        }

        $request = Yii::$app->request;
        $submitStatus = intval($request->get('submit_status', -1));
        $correctionStatus = intval($request->get('correction_status', -1));
        $search = trim($request->get('search', ''));

        $query = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId]);

        if ($submitStatus >= 0) {
            $query->andWhere(['submit_status' => $submitStatus]);
        }
        if ($correctionStatus >= 0) {
            $query->andWhere(['correction_status' => $correctionStatus]);
        }
        if (!empty($search)) {
            $query->andWhere(['like', 'student_name', $search]);
        }

        $totalCount = (clone $query)->count();
        $pagination = new \yii\data\Pagination([
            'totalCount' => $totalCount,
            'pageSize' => 20,
        ]);

        $submissions = $query
            ->offset($pagination->offset)
            ->limit($pagination->limit)
            ->orderBy('id DESC')
            ->all();

        // 汇总
        $summary = [
            'total' => HomeworkSubmission::find()->where(['homework_id' => $homeworkId])->count(),
            'submitted' => HomeworkSubmission::find()->where(['homework_id' => $homeworkId, 'submit_status' => 1])->count(),
            'corrected' => HomeworkSubmission::find()->where(['homework_id' => $homeworkId, 'correction_status' => 2])->count(),
            'not_submitted' => HomeworkSubmission::find()->where(['homework_id' => $homeworkId, 'submit_status' => 0])->count(),
        ];

        return $this->render('submissions', [
            'homework' => $homework,
            'submissions' => $submissions,
            'page' => $pagination->currentPage + 1,
            'pageSize' => $pagination->pageSize,
            'totalCount' => $totalCount,
            'pageCount' => ceil($totalCount / $pagination->pageSize),
            'pagination' => $pagination,
            'summary' => $summary,
            'submitStatus' => $submitStatus,
            'correctionStatus' => $correctionStatus,
            'search' => $search,
        ]);
    }

    /**
     * 成绩汇总
     */
    public function actionScores()
    {
        $homeworkId = intval(Yii::$app->request->get('homework_id', 0));
        if ($homeworkId <= 0) {
            return $this->redirect(['index']);
        }

        $homework = Homework::findOne($homeworkId);
        if (!$homework) {
            Yii::$app->session->setFlash('error', '作业不存在');
            return $this->redirect(['index']);
        }

        $teacher = $this->getTeacher();
        if ($homework->teacher_id != $teacher->id) {
            Yii::$app->session->setFlash('error', '无权查看该作业');
            return $this->redirect(['index']);
        }

        $scoreStats = $homework->getScoreStats();

        // 计算分数分布
        $submissions = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId])
            ->andWhere(['>', 'total_score', 0])
            ->all();

        $distribution = [
            '100-90' => 0,
            '89-80' => 0,
            '79-70' => 0,
            '69-60' => 0,
            '59-0' => 0,
        ];

        $scores = [];
        foreach ($submissions as $sub) {
            $score = floatval($sub->total_score ?? 0);
            $scores[] = $score;
            if ($score >= 90) $distribution['100-90']++;
            elseif ($score >= 80) $distribution['89-80']++;
            elseif ($score >= 70) $distribution['79-70']++;
            elseif ($score >= 60) $distribution['69-60']++;
            else $distribution['59-0']++;
        }

        // 学生成绩明细
        $studentScores = [];
        $details = HomeworkSubmission::find()
            ->where(['homework_id' => $homeworkId])
            ->orderBy('total_score DESC')
            ->all();

        foreach ($details as $i => $sub) {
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

        // 汇总
        $totalStudents = HomeworkSubmission::find()->where(['homework_id' => $homeworkId])->count();
        $submittedCount = HomeworkSubmission::find()->where(['homework_id' => $homeworkId, 'submit_status' => 1])->count();
        $correctedCount = HomeworkSubmission::find()->where(['homework_id' => $homeworkId, 'correction_status' => 2])->count();

        $summary = [
            'total_students' => $totalStudents,
            'submitted_count' => $submittedCount,
            'corrected_count' => $correctedCount,
            'submit_rate' => $totalStudents > 0 ? round($submittedCount / $totalStudents * 100, 1) : 0,
            'correction_rate' => $submittedCount > 0 ? round($correctedCount / $submittedCount * 100, 1) : 0,
        ];

        return $this->render('scores', [
            'homework' => $homework,
            'scoreStats' => $scoreStats,
            'distribution' => $distribution,
            'studentScores' => $studentScores,
            'summary' => $summary,
        ]);
    }

    /**
     * 删除作业
     */
    public function actionDelete()
    {
        $id = Yii::$app->request->get('id');
        $teacher = $this->getTeacher();
        
        $homework = Homework::findOne(['id' => $id, 'teacher_id' => $teacher->id]);
        
        if ($homework) {
            // 删除关联数据
            HomeworkSubmission::deleteAll(['homework_id' => $id]);
            HomeworkScore::deleteAll(['homework_id' => $id]);
            $homework->delete();
            Yii::$app->session->setFlash('success', '删除成功');
        }

        return $this->redirect(['index']);
    }

    /**
     * 获取当前登录的教师
     */
    private function getTeacher()
    {
        $userId = Yii::$app->user->id ?? 0;
        $teacher = Teacher::findOne(['user_id' => $userId, 'status' => 1]);
        
        if (!$teacher) {
            $teacher = new Teacher();
            $teacher->id = 0;
        }
        
        return $teacher;
    }

    /**
     * 获取教师可教的科目
     */
    private function getTeacherSubjects($teacher)
    {
        if (empty($teacher->subjects)) {
            return Subject::find()->where(['status' => 1])->orderBy('sort')->all();
        }
        
        $codes = explode(',', $teacher->subjects);
        return Subject::find()
            ->where(['status' => 1, 'code' => $codes])
            ->orderBy('sort')
            ->all();
    }

    /**
     * 获取教师教授班级的学生
     */
    private function getTeacherStudents($teacher)
    {
        $classTeachers = ClassTeacher::find()
            ->where(['teacher_id' => $teacher->id])
            ->all();
        
        $classIds = array_unique(array_column($classTeachers, 'class_id'));
        
        if (empty($classIds)) {
            return [];
        }
        
        return TutorStudent::find()
            ->where(['class_id' => $classIds, 'status' => 1])
            ->with('class')
            ->orderBy('class_id, name')
            ->asArray()
            ->all();
    }

    /**
     * 获取教师教授的班级
     */
    private function getTeacherClasses($teacher)
    {
        $classTeachers = ClassTeacher::find()
            ->where(['teacher_id' => $teacher->id])
            ->all();
        
        $classIds = array_unique(array_column($classTeachers, 'class_id'));
        
        if (empty($classIds)) {
            return [];
        }
        
        return TutorClass::find()
            ->where(['id' => $classIds])
            ->orderBy('name')
            ->asArray()
            ->all();
    }
}
