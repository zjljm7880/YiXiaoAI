<?php

namespace addons\TutorPro\common\models;

use Yii;
use common\models\base\BaseModel;

/**
 * 作业批改进度模型
 *
 * @property int $id
 * @property int $submission_id 提交ID
 * @property int $homework_id 作业ID
 * @property int $student_id 学生ID
 * @property int $question_num 题号
 * @property string $question_type 题型
 * @property string $student_answer 学生答案
 * @property string $correct_answer 参考答案
 * @property int $is_correct 是否正确
 * @property float $score 得分
 * @property int $correction_status 批改状态: 0=待批改 1=批改中 2=已完成
 * @property string $correction_comment 批改评语
 * @property int $created_at 创建时间
 * @property int $updated_at 更新时间
 */
class HomeworkCorrectionProgress extends BaseModel
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%addon_tutor_homework_correction_progress}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['submission_id', 'homework_id', 'student_id', 'question_num'], 'required'],
            [['submission_id', 'homework_id', 'student_id', 'question_num', 'is_correct', 'correction_status', 'created_at', 'updated_at'], 'integer'],
            [['student_answer', 'correct_answer', 'correction_comment'], 'string'],
            [['question_type'], 'string', 'max' => 20],
            [['score', 'total_score', 'max_score'], 'number'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'submission_id' => '提交ID',
            'homework_id' => '作业ID',
            'student_id' => '学生ID',
            'question_num' => '题号',
            'question_type' => '题型',
            'student_answer' => '学生答案',
            'correct_answer' => '参考答案',
            'is_correct' => '是否正确',
            'score' => '得分',
            'correction_status' => '批改状态',
            'correction_comment' => '批改评语',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
        ];
    }

    /**
     * 获取提交
     */
    public function getSubmission()
    {
        return $this->hasOne(HomeworkSubmission::class, ['id' => 'submission_id']);
    }

    /**
     * 获取批改状态名称
     */
    public function getCorrectionStatusName()
    {
        $map = self::getCorrectionStatusOptions();
        return $map[$this->correction_status] ?? '未知';
    }

    /**
     * 获取是否正确名称
     */
    public function getIsCorrectName()
    {
        return $this->is_correct ? '正确' : '错误';
    }

    /**
     * 批改状态选项
     */
    public static function getCorrectionStatusOptions()
    {
        return [
            0 => '待批改',
            1 => '批改中',
            2 => '已完成',
        ];
    }

    /**
     * 获取批改进度百分比
     */
    public static function getProgressPercent($homeworkId, $studentId)
    {
        $total = self::find()
            ->where(['homework_id' => $homeworkId])
            ->count();
        
        if ($total === 0) {
            return '0%';
        }
        
        $completed = self::find()
            ->where(['homework_id' => $homeworkId, 'student_id' => $studentId, 'correction_status' => 2])
            ->count();
        
        return $completed . '/' . $total;
    }
}
