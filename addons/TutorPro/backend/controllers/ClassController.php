<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use addons\TutorPro\common\models\TutorClass;
use addons\TutorPro\common\models\Teacher;
use addons\TutorPro\common\models\Subject;
use addons\TutorPro\common\models\ClassTeacher;
use addons\TutorPro\common\models\TutorStudent;
use common\components\BackendController;

/**
 * 班级管理控制器（班主任使用）
 */
class ClassController extends BaseController
{
    /**
     * 班级列表
     */
    public function actionIndex()
    {
        $dataProvider = new \yii\data\ActiveDataProvider([
            'query' => TutorClass::find()->orderBy('id DESC'),
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        return $this->render('index', [
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * 添加/编辑班级
     */
    public function actionEdit()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        
        $model = $id ? TutorClass::findOne($id) : new TutorClass();
        
        if ($request->isPost) {
            $data = $request->post();
            if ($model->load($data)) {
                // 设置班主任
                $headTeacherId = $request->post('head_teacher_id');
                if ($headTeacherId) {
                    $model->teacher_id = $headTeacherId;
                }
                
                if ($model->save()) {
                    // 保存科目教师关联
                    $teacherSubjects = $request->post('teacher_subject', []);
                    ClassTeacher::setClassTeachers($model->id, $teacherSubjects, $headTeacherId);
                    
                    Yii::$app->session->setFlash('success', '保存成功');
                    return $this->redirect(['index']);
                }
            }
        }
        
        // 获取可担任班主任的教师
        $headTeachers = Teacher::find()
            ->where(['is_head_teacher' => 1, 'status' => 1])
            ->asArray()
            ->all();
        $headTeacherOptions = array_column($headTeachers, 'name', 'id');
        
        // 获取所有教师（按科目分组）
        $teachers = Teacher::find()
            ->where(['status' => 1])
            ->orderBy('subjects')
            ->asArray()
            ->all();
        
        // 获取所有科目
        $subjects = Subject::getOptions();
        
        // 获取班级当前的教师科目关联
        $classTeachers = ClassTeacher::getClassTeachers($model->id);
        
        return $this->render('edit', [
            'model' => $model,
            'headTeacherOptions' => $headTeacherOptions,
            'teachers' => $teachers,
            'subjects' => $subjects,
            'classTeachers' => $classTeachers,
        ]);
    }

    /**
     * 删除班级
     */
    public function actionDelete()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        
        $model = TutorClass::findOne($id);
        if (!$model) {
            return $this->redirect(['index']);
        }
        
        // 检查是否有学生
        $studentCount = TutorStudent::find()->where(['class_id' => $id])->count();
        if ($studentCount > 0) {
            Yii::$app->session->setFlash('error', "该班级有 {$studentCount} 名学生，无法删除");
            return $this->redirect(['index']);
        }
        
        // 删除班级教师关联
        ClassTeacher::deleteAll(['class_id' => $id]);
        
        $model->delete();
        Yii::$app->session->setFlash('success', '删除成功');
        return $this->redirect(['index']);
    }

    /**
     * 班级学生管理
     */
    public function actionStudents()
    {
        $request = Yii::$app->request;
        $classId = $request->get('class_id');
        
        $class = TutorClass::findOne($classId);
        if (!$class) {
            return $this->redirect(['index']);
        }
        
        $dataProvider = new \yii\data\ActiveDataProvider([
            'query' => TutorStudent::find()->where(['class_id' => $classId])->orderBy('id DESC'),
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        return $this->render('students', [
            'classModel' => $class,
            'classId' => $classId,
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * 添加/编辑学生
     */
    public function actionStudentEdit()
    {
        $request = Yii::$app->request;
        // 编辑时 id 在 POST 中，GET 也可能携带
        $id = $request->get('id') ?? $request->post('id');
        $classId = $request->get('class_id') ?? $request->post('class_id');
        
        $model = $id ? TutorStudent::findOne($id) : new TutorStudent();
        
        if ($request->isPost) {
            $postData = $request->post();
            // 优先从POST获取class_id
            $classId = $postData['class_id'] ?? $classId;
            
            // 手动设置class_id（必须在load之前设置，因为load可能会清空未在POST中的字段）
            $model->class_id = $classId;
            
            // 使用空字符串加载所有裸字段名（表单未使用模型前缀）
            if ($model->load($postData, '')) {
                // 再次确保class_id正确
                $model->class_id = $classId;
                
                // 验证并保存
                if ($model->validate() && $model->save()) {
                    // 更新班级学生数
                    if ($classId) {
                        $class = TutorClass::findOne($classId);
                        if ($class) {
                            $class->updateStudentCount();
                        }
                    }
                    
                    Yii::$app->session->setFlash('success', '保存成功');
                    return $this->redirect(['students', 'class_id' => $classId]);
                } else {
                    // 保存失败
                    $errors = $model->getFirstErrors();
                    if (!empty($errors)) {
                        Yii::$app->session->setFlash('error', '保存失败：' . current($errors));
                    } else {
                        Yii::$app->session->setFlash('error', '保存失败：数据验证或保存出错');
                    }
                }
            } else {
                // load失败
                if ($model->hasErrors()) {
                    Yii::$app->session->setFlash('error', '数据加载失败：' . current($model->getFirstErrors()));
                } else {
                    Yii::$app->session->setFlash('error', '数据加载失败：未知错误');
                }
            }
        } else {
            // GET请求，优先从POST获取class_id（防止URL中没有）
            $classId = $request->post('class_id') ?? $classId;
            $model->class_id = $classId;
        }
        
        return $this->render('student-edit', [
            'model' => $model,
            'classId' => $classId,
        ]);
    }

    /**
     * 删除学生
     */
    public function actionStudentDelete()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        $classId = $request->get('class_id');
        
        $model = TutorStudent::findOne($id);
        if ($model) {
            $model->delete();
            // 更新班级学生数
            $class = TutorClass::findOne($classId);
            if ($class) {
                $class->updateStudentCount();
            }
        }
        
        return $this->redirect(['students', 'class_id' => $classId]);
    }

    /**
     * 批量导入学生
     */
    public function actionImportStudents()
    {
        $request = Yii::$app->request;
        $classId = $request->get('class_id');
        
        if ($request->isPost) {
            $file = $_FILES['csv_file'] ?? null;
            if ($file && $file['error'] == 0) {
                $handle = fopen($file['tmp_name'], 'r');
                $imported = 0;
                
                while (($data = fgetcsv($handle)) !== false) {
                    if (count($data) >= 1 && !empty(trim($data[0]))) {
                        $student = new TutorStudent();
                        $student->class_id = $classId;
                        $student->name = trim($data[0]);
                        $student->student_no = isset($data[1]) ? trim($data[1]) : '';
                        $student->gender = isset($data[2]) ? intval($data[2]) : 1;
                        $student->phone = isset($data[3]) ? trim($data[3]) : '';
                        if ($student->save()) {
                            $imported++;
                        }
                    }
                }
                fclose($handle);
                
                // 更新班级学生数
                $class = TutorClass::findOne($classId);
                if ($class) {
                    $class->updateStudentCount();
                }
                
                Yii::$app->session->setFlash('success', "成功导入 {$imported} 名学生");
                return $this->redirect(['students', 'class_id' => $classId]);
            }
        }
        
        return $this->render('import-students', [
            'classId' => $classId,
        ]);
    }

    /**
     * 查看班级详情（包含各科教师）
     */
    public function actionView()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        
        $class = TutorClass::findOne($id);
        if (!$class) {
            return $this->redirect(['index']);
        }
        
        // 获取班级教师科目关联
        $classTeachers = ClassTeacher::getClassTeachers($id);
        
        // 获取班主任
        $headTeacher = ClassTeacher::getClassHeadTeacher($id);
        
        // 获取学生列表
        $students = TutorStudent::find()
            ->where(['class_id' => $id])
            ->orderBy('id')
            ->all();
        
        return $this->render('view', [
            'class' => $class,
            'classTeachers' => $classTeachers,
            'headTeacher' => $headTeacher,
            'students' => $students,
        ]);
    }
}
