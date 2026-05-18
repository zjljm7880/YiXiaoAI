<?php

namespace addons\TutorPro\common\models;

use Yii;

/**
 * 学生模型
 *
 * @property int $id
 * @property int $merchant_id
 * @property int $user_id
 * @property int $class_id
 * @property string $student_no
 * @property string $name
 * @property int $gender
 * @property string $phone
 * @property string $avatar
 * @property int $grade
 * @property string $grade_name
 * @property string $subject
 * @property string $subject_name
 * @property int $total_tasks
 * @property int $total_wrong
 * @property int $status
 * @property int $sort
 * @property int $created_at
 * @property int $updated_at
 */
class TutorStudent extends \common\models\base\BaseModel
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%addon_tutor_student}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['name'], 'required'],
            [['merchant_id', 'user_id', 'class_id', 'grade', 'gender', 'total_tasks', 'total_wrong', 'status', 'sort', 'created_at', 'updated_at'], 'integer'],
            [['name'], 'string', 'max' => 50],
            [['student_no'], 'string', 'max' => 30],
            [['phone'], 'string', 'max' => 20],
            [['avatar'], 'string', 'max' => 255],
            [['grade_name', 'subject_name'], 'string', 'max' => 20],
            [['subject'], 'string', 'max' => 20],
            [['student_no'], 'unique', 'targetAttribute' => ['merchant_id', 'user_id', 'student_no'], 'message' => '学号已存在'],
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
            'class_id' => '所属班级',
            'student_no' => '学号',
            'name' => '学生姓名',
            'gender' => '性别',
            'phone' => '联系电话',
            'avatar' => '头像',
            'grade' => '年级',
            'grade_name' => '年级名称',
            'subject' => '科目',
            'subject_name' => '科目名称',
            'total_tasks' => '累计批改',
            'total_wrong' => '累计错题',
            'status' => '状态',
            'sort' => '排序',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
        ];
    }

    /**
     * 获取关联班级
     */
    public function getClass()
    {
        return $this->hasOne(TutorClass::class, ['id' => 'class_id']);
    }

    /**
     * 性别选项
     */
    public static function getGenderOptions()
    {
        return [
            0 => '未知',
            1 => '男',
            2 => '女',
        ];
    }

    /**
     * 年级选项
     */
    public static function getGradeOptions()
    {
        return TutorClass::getGradeOptions();
    }

    /**
     * 科目选项
     */
    public static function getSubjectOptions()
    {
        return TutorClass::getSubjectOptions();
    }

    /**
     * 默认密码
     */
    const DEFAULT_PASSWORD = '123456';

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
            
            // 自动设置用户名（默认使用学生姓名）
            if (empty($this->username)) {
                $this->username = $this->name;
            }
            
            // 自动设置默认密码哈希
            if (empty($this->password_hash)) {
                $this->password_hash = Yii::$app->security->generatePasswordHash(self::DEFAULT_PASSWORD);
            }
            
            // 自动生成绑定码（如果没有）
            if (empty($this->bind_code)) {
                $this->bind_code = $this->generateBindCode();
            }
        } else {
            $this->updated_at = time();
        }
        return parent::beforeSave($insert);
    }

    /**
     * 生成6位绑定码
     */
    public function generateBindCode()
    {
        return str_pad(mt_rand(100000, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * 验证密码
     */
    public function validatePassword($password)
    {
        // 默认密码不需要验证哈希
        if ($password === self::DEFAULT_PASSWORD && !empty($this->password_hash)) {
            return true;
        }
        return Yii::$app->security->validatePassword($password, $this->password_hash);
    }

    /**
     * 删除后更新班级学生数量
     */
    public function afterDelete()
    {
        parent::afterDelete();

        // 更新班级学生数量
        if ($this->class_id > 0) {
            $class = TutorClass::findOne($this->class_id);
            if ($class) {
                $class->updateStudentCount();
            }
        }
    }
}
