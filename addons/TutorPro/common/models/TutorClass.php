<?php

namespace addons\TutorPro\common\models;

use Yii;

/**
 * 班级模型
 *
 * @property int $id
 * @property int $merchant_id
 * @property int $user_id
 * @property int $teacher_id 班主任ID
 * @property string $name
 * @property int $grade
 * @property string $grade_name
 * @property string $subject
 * @property string $subject_name
 * @property int $student_count
 * @property string $description
 * @property int $status
 * @property int $sort
 * @property int $created_at
 * @property int $updated_at
 */
class TutorClass extends \common\models\base\BaseModel
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%addon_tutor_class}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['name', 'grade'], 'required'],
            [['merchant_id', 'user_id', 'teacher_id', 'grade', 'student_count', 'status', 'sort', 'created_at', 'updated_at'], 'integer'],
            [['name'], 'string', 'max' => 50],
            [['grade_name', 'subject', 'subject_name'], 'string', 'max' => 255],
            [['description'], 'string', 'max' => 255],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'merchant_id' => '商户ID',
            'user_id' => '创建者',
            'teacher_id' => '班主任',
            'name' => '班级名称',
            'grade' => '年级',
            'grade_name' => '年级名称',
            'subject' => '科目',
            'subject_name' => '科目名称',
            'student_count' => '学生人数',
            'description' => '班级描述',
            'status' => '状态',
            'sort' => '排序',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
        ];
    }

    /**
     * 获取关联学生
     */
    public function getStudents()
    {
        return $this->hasMany(TutorStudent::class, ['class_id' => 'id']);
    }

    /**
     * 获取班主任
     */
    public function getTeacher()
    {
        return $this->hasOne(Teacher::class, ['id' => 'teacher_id']);
    }

    /**
     * 获取学生数量
     */
    public function getStudentCount()
    {
        return $this->hasMany(TutorStudent::class, ['class_id' => 'id'])->count();
    }

    /**
     * 更新学生数量
     */
    public function updateStudentCount()
    {
        $count = TutorStudent::find()->where(['class_id' => $this->id, 'status' => 1])->count();
        $this->student_count = $count;
        $this->save(false);
    }

    /**
     * 年级选项
     */
    public static function getGradeOptions()
    {
        return [
            1 => '一年级', 2 => '二年级', 3 => '三年级',
            4 => '四年级', 5 => '五年级', 6 => '六年级',
            7 => '初一', 8 => '初二', 9 => '初三',
            10 => '高一', 11 => '高二', 12 => '高三',
        ];
    }

    /**
     * 科目选项
     */
    public static function getSubjectOptions()
    {
        return [
            'chinese' => '语文',
            'math' => '数学',
            'english' => '英语',
            'physics' => '物理',
            'chemistry' => '化学',
            'biology' => '生物',
            'history' => '历史',
            'geography' => '地理',
            'politics' => '道德与法治',
        ];
    }

    /**
     * @param bool $insert
     * @return bool
     */
    public function beforeSave($insert)
    {
        if ($this->isNewRecord) {
            $this->created_at = time();
            $this->updated_at = time();
            $this->user_id = Yii::$app->user->id ?? 0;
            $this->merchant_id = Yii::$app->user->identity->merchant_id ?? 0;
        } else {
            $this->updated_at = time();
        }
        return parent::beforeSave($insert);
    }
}
