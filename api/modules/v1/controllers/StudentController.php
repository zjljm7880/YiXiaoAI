<?php

namespace api\modules\v1\controllers;

use api\controllers\OnAuthController;
use Yii;
use common\helpers\ResultHelper;
use addons\TutorPro\common\models\TutorClass;
use addons\TutorPro\common\models\TutorStudent;

/**
 * 学生管理 API
 *
 * Class StudentController
 * @package api\modules\v1\controllers
 */
class StudentController extends OnAuthController
{
    public $modelClass = '';

    /**
     * 不用进行登录验证的方法
     * @var array
     */
    protected $authOptional = ['list', 'class-list', 'info', 'select'];

    /**
     * 获取学生列表（按班级筛选）
     *
     * GET /v1/student/list?class_id=1
     */
    public function actionList()
    {
        $classId = (int) Yii::$app->request->get('class_id', 0);
        $grade = Yii::$app->request->get('grade', '');
        $subject = Yii::$app->request->get('subject', '');
        $keyword = Yii::$app->request->get('keyword', '');

        $query = TutorStudent::find()
            ->where(['status' => 1]);

        if ($classId > 0) {
            $query->andWhere(['class_id' => $classId]);
        }

        if ($grade) {
            $query->andWhere(['grade' => $grade]);
        }

        if ($subject) {
            $query->andWhere(['subject' => $subject]);
        }

        if ($keyword) {
            $query->andWhere(['like', 'name', $keyword]);
        }

        $students = $query->orderBy('sort ASC, id DESC')->all();

        return ResultHelper::json(200, 'ok', [
            'list' => array_map(function ($student) {
                return [
                    'id' => $student->id,
                    'student_no' => $student->student_no,
                    'name' => $student->name,
                    'class_id' => $student->class_id,
                    'class_name' => $student->class ? $student->class->name : '',
                    'grade' => $student->grade,
                    'grade_name' => $student->grade_name,
                    'subject' => $student->subject,
                    'subject_name' => $student->subject_name,
                    'gender' => $student->gender,
                    'phone' => $student->phone,
                ];
            }, $students),
            'total' => count($students),
        ]);
    }

    /**
     * 获取班级列表（包含学生数量）
     *
     * GET /v1/student/class-list
     */
    public function actionClassList()
    {
        $grade = Yii::$app->request->get('grade', '');
        $subject = Yii::$app->request->get('subject', '');

        $query = TutorClass::find()
            ->where(['status' => 1]);

        if ($grade) {
            $query->andWhere(['grade' => $grade]);
        }

        if ($subject) {
            $query->andWhere(['subject' => $subject]);
        }

        $classes = $query->orderBy('grade ASC, sort ASC')->all();

        return ResultHelper::json(200, 'ok', [
            'list' => array_map(function ($class) {
                return [
                    'id' => $class->id,
                    'name' => $class->name,
                    'grade' => $class->grade,
                    'grade_name' => $class->grade_name,
                    'subject' => $class->subject,
                    'subject_name' => $class->subject_name,
                    'student_count' => $class->student_count,
                    'description' => $class->description,
                ];
            }, $classes),
            'total' => count($classes),
        ]);
    }

    /**
     * 获取学生详情
     *
     * GET /v1/student/info?id=1
     */
    public function actionInfo()
    {
        $id = (int) Yii::$app->request->get('id', 0);

        $student = TutorStudent::findOne(['id' => $id, 'status' => 1]);

        if (!$student) {
            return ResultHelper::json(404, '学生不存在');
        }

        return ResultHelper::json(200, 'ok', [
            'id' => $student->id,
            'student_no' => $student->student_no,
            'name' => $student->name,
            'class_id' => $student->class_id,
            'class_name' => $student->class ? $student->class->name : '',
            'grade' => $student->grade,
            'grade_name' => $student->grade_name,
            'subject' => $student->subject,
            'subject_name' => $student->subject_name,
            'gender' => $student->gender,
            'gender_name' => TutorStudent::getGenderOptions()[$student->gender] ?? '未知',
            'phone' => $student->phone,
            'total_tasks' => $student->total_tasks,
            'total_wrong' => $student->total_wrong,
            'created_at' => date('Y-m-d H:i', $student->created_at),
        ]);
    }

    /**
     * 获取学生可选列表（用于下拉框）
     *
     * GET /v1/student/select?class_id=1
     */
    public function actionSelect()
    {
        $classId = (int) Yii::$app->request->get('class_id', 0);

        $query = TutorStudent::find()
            ->where(['status' => 1])
            ->orderBy('name ASC');

        if ($classId > 0) {
            $query->andWhere(['class_id' => $classId]);
        }

        $students = $query->all();

        return ResultHelper::json(200, 'ok', [
            'options' => array_map(function ($student) {
                return [
                    'label' => $student->name . ($student->student_no ? " ({$student->student_no})" : ''),
                    'value' => $student->id,
                    'grade' => $student->grade,
                    'grade_name' => $student->grade_name,
                ];
            }, $students),
        ]);
    }
}
