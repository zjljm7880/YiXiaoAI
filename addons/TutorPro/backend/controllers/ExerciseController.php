<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use addons\TutorPro\common\models\Teacher;
use addons\TutorPro\common\models\Subject;
use addons\TutorPro\common\models\TutorClass;
use addons\TutorPro\common\models\ClassTeacher;
use addons\TutorPro\common\models\Homework;
use addons\TutorPro\common\models\StudentReport;
use common\components\BackendController;

/**
 * 个性化练习控制器（科任教师使用）
 */
class ExerciseController extends BaseController
{
    /**
     * 练习列表
     */
    public function actionIndex()
    {
        $request = Yii::$app->request;
        $subjectId = $request->get('subject_id');
        
        // 获取当前登录教师
        $teacher = $this->getTeacher();
        
        $query = Homework::find()
            ->where(['teacher_id' => $teacher->id, 'type' => ['homework', 'custom']])
            ->orderBy('id DESC');
        
        if ($subjectId) {
            $query->andWhere(['subject_id' => $subjectId]);
        }
        
        $dataProvider = new \yii\data\ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        // 获取教师可教的科目
        $subjects = $this->getTeacherSubjects($teacher);
        
        return $this->render('index', [
            'dataProvider' => $dataProvider,
            'subjects' => $subjects,
            'currentSubject' => $subjectId,
        ]);
    }

    /**
     * 创建个性化练习
     */
    public function actionCreate()
    {
        $request = Yii::$app->request;
        $studentId = $request->get('student_id');
        
        $teacher = $this->getTeacher();
        $subjects = $this->getTeacherSubjects($teacher);
        
        if ($request->isPost) {
            $data = $request->post();
            
            // 获取学生信息
            $studentModel = \addons\TutorPro\common\models\TutorStudent::findOne($data['student_id']);
            if (!$studentModel) {
                Yii::$app->session->setFlash('error', '学生不存在');
                return $this->redirect(['create']);
            }
            
            // 创建作业记录
            $homework = new Homework();
            $homework->student_id = $data['student_id'];
            $homework->class_id = $studentModel->class_id;
            $homework->subject_id = $data['subject_id'];
            $homework->teacher_id = $teacher->id;
            $homework->type = $data['type'] ?? 'custom';
            $homework->title = $data['title'];
            $homework->content = $data['content'];
            $homework->questions = json_encode($data['questions'] ?? [], JSON_UNESCAPED_UNICODE);
            $homework->deadline = strtotime($data['deadline']);
            
            if ($homework->save()) {
                Yii::$app->session->setFlash('success', '练习已创建并发送给学生');
                return $this->redirect(['index']);
            }
        }
        
        // 获取教师教授班级的学生
        $students = $this->getTeacherStudents($teacher);
        
        // 如果指定了学生
        $selectedStudent = $studentId ? \addons\TutorPro\common\models\TutorStudent::findOne($studentId) : null;
        
        // 获取该学生的分析报告（如果有）
        $report = null;
        if ($selectedStudent) {
            $report = StudentReport::find()
                ->where(['student_id' => $selectedStudent->id])
                ->orderBy('id DESC')
                ->one();
        }
        
        return $this->render('create', [
            'subjects' => $subjects,
            'students' => $students,
            'selectedStudent' => $selectedStudent,
            'report' => $report,
        ]);
    }

    /**
     * 查看作业详情
     */
    public function actionView()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        
        $homework = Homework::findOne($id);
        if (!$homework) {
            return $this->redirect(['index']);
        }
        
        $questions = json_decode($homework->questions, true) ?? [];
        
        return $this->render('view', [
            'homework' => $homework,
            'questions' => $questions,
        ]);
    }

    /**
     * 删除练习
     */
    public function actionDelete()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        
        $teacher = $this->getTeacher();
        $homework = Homework::findOne(['id' => $id, 'teacher_id' => $teacher->id]);
        
        if ($homework) {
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
        
        // 查找对应的教师记录
        $teacher = Teacher::findOne(['user_id' => $userId, 'status' => 1]);
        
        if (!$teacher) {
            // 如果没有找到，返回一个空模型
            $teacher = new Teacher();
            $teacher->id = 0;
            $teacher->name = '未绑定教师';
        }
        
        return $teacher;
    }

    /**
     * 获取教师可教的科目
     */
    private function getTeacherSubjects($teacher)
    {
        if (empty($teacher->subjects)) {
            return Subject::getOptions();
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
        // 获取教师教授的班级
        $classTeachers = ClassTeacher::find()
            ->where(['teacher_id' => $teacher->id])
            ->all();
        
        $classIds = array_unique(array_column($classTeachers, 'class_id'));
        
        if (empty($classIds)) {
            return [];
        }
        
        // 获取这些班级的学生
        return \addons\TutorPro\common\models\TutorStudent::find()
            ->where(['class_id' => $classIds, 'status' => 1])
            ->with('class')
            ->orderBy('class_id, name')
            ->asArray()
            ->all();
    }
}
