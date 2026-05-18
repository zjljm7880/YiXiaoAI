<?php

namespace addons\TutorPro\common\models;

use Yii;
use common\models\base\BaseModel;

/**
 * 学生分析报告模型
 *
 * @property int $id
 * @property int $student_id 学生ID
 * @property int $class_id 班级ID
 * @property int $subject_id 科目ID
 * @property int $teacher_id 分析教师ID
 * @property string $period 统计周期
 * @property int $total_tasks 完成作业数
 * @property string $correct_rate 正确率
 * @property string $weak_points 薄弱知识点
 * @property string $strong_points 擅长知识点
 * @property string $suggestions 学习建议
 * @property string $ai_analysis AI分析详情
 * @property string $report_date 报告日期
 * @property int $created_at 创建时间
 */
class StudentReport extends BaseModel
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%addon_tutor_student_report}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['student_id', 'class_id', 'subject_id', 'teacher_id', 'period', 'report_date'], 'required'],
            [['student_id', 'class_id', 'subject_id', 'teacher_id', 'total_tasks', 'created_at', 'completed_at'], 'integer'],
            [['correct_rate'], 'number'],
            [['weak_points', 'strong_points', 'suggestions', 'ai_analysis'], 'string'],
            [['period'], 'string', 'max' => 20],
            [['report_date'], 'string', 'max' => 10],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'student_id' => '学生',
            'class_id' => '班级',
            'subject_id' => '科目',
            'teacher_id' => '分析教师',
            'period' => '统计周期',
            'total_tasks' => '完成作业数',
            'correct_rate' => '正确率',
            'weak_points' => '薄弱知识点',
            'strong_points' => '擅长知识点',
            'suggestions' => '学习建议',
            'ai_analysis' => 'AI分析',
            'report_date' => '报告日期',
            'created_at' => '创建时间',
        ];
    }

    /**
     * 获取学生
     */
    public function getStudent()
    {
        return $this->hasOne(TutorStudent::class, ['id' => 'student_id']);
    }

    /**
     * 获取班级
     */
    public function getClass()
    {
        return $this->hasOne(TutorClass::class, ['id' => 'class_id']);
    }

    /**
     * 获取科目
     */
    public function getSubject()
    {
        return $this->hasOne(Subject::class, ['id' => 'subject_id']);
    }

    /**
     * 获取教师
     */
    public function getTeacher()
    {
        return $this->hasOne(Teacher::class, ['id' => 'teacher_id']);
    }

    /**
     * 周期选项
     */
    public static function getPeriodOptions()
    {
        return [
            'week' => '本周',
            'month' => '本月',
            'term' => '本学期',
        ];
    }
}
