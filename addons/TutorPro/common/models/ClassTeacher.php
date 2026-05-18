<?php

namespace addons\TutorPro\common\models;

use Yii;
use common\models\base\BaseModel;

/**
 * 班级科目教师关联模型
 *
 * @property int $id
 * @property int $class_id 班级ID
 * @property int $teacher_id 教师ID
 * @property int $subject_id 科目ID
 * @property int $is_class_teacher 是否班主任
 * @property int $created_at 创建时间
 */
class ClassTeacher extends BaseModel
{
    /**
     * 不使用时间戳自动更新
     */
    public function behaviors()
    {
        return [];
    }
    
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%addon_tutor_class_teacher}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['class_id', 'teacher_id', 'subject_id'], 'required'],
            [['class_id', 'teacher_id', 'subject_id', 'is_class_teacher', 'created_at'], 'integer'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'class_id' => '班级',
            'teacher_id' => '教师',
            'subject_id' => '科目',
            'is_class_teacher' => '班主任',
            'created_at' => '创建时间',
        ];
    }

    /**
     * 获取班级
     */
    public function getClass()
    {
        return $this->hasOne(TutorClass::class, ['id' => 'class_id']);
    }

    /**
     * 获取教师
     */
    public function getTeacher()
    {
        return $this->hasOne(Teacher::class, ['id' => 'teacher_id']);
    }

    /**
     * 获取科目
     */
    public function getSubject()
    {
        return $this->hasOne(Subject::class, ['id' => 'subject_id']);
    }

    /**
     * 保存前
     */
    public function beforeSave($insert)
    {
        if ($insert) {
            $this->created_at = time();
        }
        
        return parent::beforeSave($insert);
    }

    /**
     * 为班级设置科目教师
     */
    public static function setClassTeachers($classId, $teachers, $classTeacherId = null)
    {
        // 删除旧的关联
        self::deleteAll(['class_id' => $classId]);
        
        foreach ($teachers as $teacherId => $subjectId) {
            $model = new self();
            $model->class_id = $classId;
            $model->teacher_id = $teacherId;
            $model->subject_id = $subjectId;
            $model->is_class_teacher = ($teacherId == $classTeacherId) ? 1 : 0;
            $model->save();
        }
    }

    /**
     * 获取班级的科目教师
     */
    public static function getClassTeachers($classId)
    {
        return self::find()
            ->with(['teacher', 'subject'])
            ->where(['class_id' => $classId])
            ->asArray()
            ->all();
    }

    /**
     * 获取班级的班主任
     */
    public static function getClassHeadTeacher($classId)
    {
        return self::find()
            ->with('teacher')
            ->where(['class_id' => $classId, 'is_class_teacher' => 1])
            ->one();
    }

    /**
     * 获取班级的各科教师
     */
    public static function getSubjectTeachers($classId, $subjectId)
    {
        return self::find()
            ->with('teacher')
            ->where(['class_id' => $classId, 'subject_id' => $subjectId])
            ->one();
    }
}
