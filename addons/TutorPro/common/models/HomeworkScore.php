<?php

namespace addons\TutorPro\common\models;

use Yii;
use common\models\base\BaseModel;

/**
 * 作业成绩汇总模型
 *
 * @property int $id
 * @property int $homework_id 作业ID
 * @property int $class_id 班级ID
 * @property int $subject_id 科目ID
 * @property int $total_students 应交人数
 * @property int $submitted_count 已交人数
 * @property int $corrected_count 已批人数
 * @property float $avg_score 平均分
 * @property float $max_score 最高分
 * @property float $min_score 最低分
 * @property float $median_score 中位数
 * @property string $score_distribution 分数分布 JSON
 * @property int $created_at 创建时间
 * @property int $updated_at 更新时间
 */
class HomeworkScore extends BaseModel
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%addon_tutor_homework_score}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['homework_id', 'class_id', 'subject_id'], 'required'],
            [['homework_id', 'class_id', 'subject_id', 'total_students', 'submitted_count', 'corrected_count', 'created_at', 'updated_at'], 'integer'],
            [['score_distribution'], 'string'],
            [['avg_score', 'max_score', 'min_score', 'median_score'], 'number'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'homework_id' => '作业ID',
            'class_id' => '班级ID',
            'subject_id' => '科目ID',
            'total_students' => '应交人数',
            'submitted_count' => '已交人数',
            'corrected_count' => '已批人数',
            'avg_score' => '平均分',
            'max_score' => '最高分',
            'min_score' => '最低分',
            'median_score' => '中位数',
            'score_distribution' => '分数分布',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
        ];
    }

    /**
     * 获取作业
     */
    public function getHomework()
    {
        return $this->hasOne(Homework::class, ['id' => 'homework_id']);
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
     * 获取分数分布数组
     */
    public function getScoreDistributionArray()
    {
        return $this->parseJson($this->score_distribution);
    }

    /**
     * 获取提交率
     */
    public function getSubmitRate()
    {
        if ($this->total_students === 0) {
            return '0%';
        }
        return round($this->submitted_count / $this->total_students * 100) . '%';
    }

    /**
     * 获取批改率
     */
    public function getCorrectionRate()
    {
        if ($this->submitted_count === 0) {
            return '0%';
        }
        return round($this->corrected_count / $this->submitted_count * 100) . '%';
    }

    /**
     * 解析 JSON 字段
     */
    private function parseJson($value)
    {
        if (empty($value)) {
            return [];
        }
        $result = json_decode($value, true);
        return is_array($result) ? $result : [];
    }

    /**
     * 设置 JSON 字段
     */
    public function setJsonField($field, $data)
    {
        $this->$field = is_array($data) ? json_encode($data, JSON_UNESCAPED_UNICODE) : $data;
    }

    /**
     * 根据作业和班级获取成绩汇总
     */
    public static function findByHomeworkClass($homeworkId, $classId)
    {
        return self::find()
            ->where(['homework_id' => $homeworkId, 'class_id' => $classId])
            ->one();
    }
}
