<?php

namespace addons\TutorPro\common\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * 错题本模型
 *
 * @property int $id
 * @property string $task_id 关联的批改任务ID
 * @property int $user_id 用户ID
 * @property int $student_id 学生ID
 * @property string $student_name 学生姓名
 * @property string $subject 科目
 * @property int $grade_level 年级
 * @property string $question_id 题目ID
 * @property string $question_content 题目内容
 * @property string $student_answer 学生答案
 * @property string $correct_answer 正确答案
 * @property string $reason 解题思路/错误原因
 * @property string $image_url 裁剪图片URL
 * @property string $location 题目位置信息
 * @property int $mistake_count 错误次数
 * @property int $mastered 是否已掌握
 * @property string $notes 老师备注
 * @property int $created_at 创建时间
 * @property int $updated_at 更新时间
 */
class Mistake extends ActiveRecord
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%addon_tutor_mistake}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['user_id', 'student_id', 'question_id'], 'required'],
            [['user_id', 'student_id', 'grade_level', 'mistake_count', 'mastered'], 'integer'],
            [['question_content', 'reason', 'location', 'notes'], 'string'],
            [['task_id', 'student_name', 'subject', 'student_answer', 'correct_answer', 'image_url'], 'string', 'max' => 500],
            [['question_id'], 'string', 'max' => 100],
            [['created_at', 'updated_at'], 'safe'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'task_id' => '任务ID',
            'user_id' => '用户ID',
            'student_id' => '学生ID',
            'student_name' => '学生姓名',
            'subject' => '科目',
            'grade_level' => '年级',
            'question_id' => '题目ID',
            'question_content' => '题目内容',
            'student_answer' => '学生答案',
            'correct_answer' => '正确答案',
            'reason' => '解题思路',
            'image_url' => '图片',
            'mistake_count' => '错误次数',
            'mastered' => '已掌握',
            'notes' => '备注',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
        ];
    }

    /**
     * 获取年级名称
     */
    public function getGradeName()
    {
        $grades = [
            1 => '一年级', 2 => '二年级', 3 => '三年级',
            4 => '四年级', 5 => '五年级', 6 => '六年级',
            7 => '七年级', 8 => '八年级', 9 => '九年级',
        ];
        return $grades[$this->grade_level] ?? '未知';
    }

    /**
     * 科目名称映射
     */
    public static $subjectNames = [
        'chinese' => '语文',
        'math' => '数学',
        'english' => '英语',
        'physics' => '物理',
        'chemistry' => '化学',
        'biology' => '生物',
        'history' => '历史',
        'politics' => '道法',
        'geography' => '地理',
    ];

    /**
     * 获取科目名称
     */
    public function getSubjectName()
    {
        return self::$subjectNames[$this->subject] ?? $this->subject;
    }
}
