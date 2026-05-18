<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use addons\TutorPro\common\models\Teacher;
use addons\TutorPro\common\models\Subject;
use addons\TutorPro\common\models\ClassTeacher;
use addons\TutorPro\common\models\StudentReport;
use addons\TutorPro\common\models\TutorStudent;
use common\components\BackendController;

/**
 * 学生分析报告控制器
 */
class ReportController extends BaseController
{
    /**
     * 报告列表
     */
    public function actionIndex()
    {
        $teacher = $this->getTeacher();
        
        $query = StudentReport::find()
            ->where(['teacher_id' => $teacher->id])
            ->orderBy('id DESC');
        
        $dataProvider = new \yii\data\ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        return $this->render('index', [
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * 生成报告
     */
    public function actionCreate()
    {
        $request = Yii::$app->request;
        $teacher = $this->getTeacher();
        
        if ($request->isPost) {
            $data = $request->post();
            
            $report = new StudentReport();
            $report->student_id = $data['student_id'];
            $report->class_id = $data['class_id'];
            $report->subject_id = $data['subject_id'];
            $report->teacher_id = $teacher->id;
            $report->period = $data['period'];
            $report->total_tasks = $data['total_tasks'] ?? 0;
            $report->correct_rate = $data['correct_rate'] ?? 0;
            $report->weak_points = $data['weak_points'] ?? '';
            $report->strong_points = $data['strong_points'] ?? '';
            $report->suggestions = $data['suggestions'] ?? '';
            $report->ai_analysis = $data['ai_analysis'] ?? '';
            $report->report_date = date('Y-m-d');
            
            if ($report->save()) {
                Yii::$app->session->setFlash('success', '报告已生成');
                return $this->redirect(['index']);
            }
        }
        
        $students = $this->getTeacherStudents($teacher);
        $subjects = $this->getTeacherSubjects($teacher);
        
        return $this->render('create', [
            'students' => $students,
            'subjects' => $subjects,
        ]);
    }

    /**
     * 查看报告
     */
    public function actionView()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        
        $report = StudentReport::findOne($id);
        if (!$report) {
            return $this->redirect(['index']);
        }
        
        return $this->render('view', [
            'report' => $report,
        ]);
    }

    /**
     * 删除报告
     */
    public function actionDelete()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        
        $teacher = $this->getTeacher();
        $report = StudentReport::findOne(['id' => $id, 'teacher_id' => $teacher->id]);
        
        if ($report) {
            $report->delete();
            Yii::$app->session->setFlash('success', '删除成功');
        }
        
        return $this->redirect(['index']);
    }

    /**
     * 获取学生的报告历史
     */
    public function actionStudentHistory()
    {
        $request = Yii::$app->request;
        $studentId = $request->get('student_id');
        
        $reports = StudentReport::find()
            ->where(['student_id' => $studentId])
            ->orderBy('report_date DESC')
            ->all();
        
        return $this->render('student-history', [
            'reports' => $reports,
            'student' => TutorStudent::findOne($studentId),
        ]);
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
}
