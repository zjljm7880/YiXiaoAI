<?php

namespace api\modules\v1\models\tutor;

use Yii;

/**
 * 学生模型（API用）
 */
class Student extends \yii\db\ActiveRecord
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
            [['username'], 'string', 'max' => 50],
            [['password_hash'], 'string', 'max' => 255],
            [['student_no', 'bind_code'], 'string', 'max' => 30],
            [['phone'], 'string', 'max' => 20],
            [['avatar'], 'string', 'max' => 255],
            [['grade_name', 'subject_name'], 'string', 'max' => 20],
            [['subject'], 'string', 'max' => 20],
        ];
    }
}
