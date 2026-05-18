<?php

namespace addons\TutorPro\common\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * 教案模型
 *
 * @property int $id
 * @property int $teacher_id
 * @property string $topic
 * @property string $subject
 * @property string $grade_level
 * @property int $duration
 * @property string $content
 * @property int $status
 * @property int $created_at
 * @property int $updated_at
 */
class LessonPlan extends ActiveRecord
{
    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return '{{%addon_tutor_lesson_plan}}';
    }

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['teacher_id', 'topic'], 'required'],
            [['teacher_id', 'duration', 'status', 'created_at', 'updated_at'], 'integer'],
            [['content'], 'string'],
            [['topic'], 'string', 'max' => 255],
            [['subject', 'grade_level'], 'string', 'max' => 50],
        ];
    }

    /**
     * @inheritdoc
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'teacher_id' => '教师 ID',
            'topic' => '课题名称',
            'subject' => '科目',
            'grade_level' => '年级',
            'duration' => '课时',
            'content' => '教案内容',
            'status' => '状态',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
        ];
    }
}
