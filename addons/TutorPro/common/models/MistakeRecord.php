<?php

namespace addons\TutorPro\common\models;

use Yii;
use common\models\base\BaseModel;

/**
 * 错题记录模型
 *
 * @property int $id
 * @property int $user_id
 * @property int $question_id
 * @property int $answer_id
 * @property string $mistake_type
 * @property int $is_mastered
 * @property int $review_count
 * @property int $last_review_at
 * @property int $next_review_at
 * @property int $created_at
 */
class MistakeRecord extends \common\models\base\BaseModel
{
    /**
     * 错误类型常量
     */
    const TYPE_CALCULATION = 'calculation';   // 计算错误
    const TYPE_CONCEPT = 'concept';             // 概念错误
    const TYPE_READING = 'reading';             // 审题错误
    const TYPE_CARELESS = 'careless';          // 粗心大意
    const TYPE_UNKNOWN = 'unknown';             // 未知原因

    /**
     * 错误类型映射
     */
    public static $mistakeTypeMap = [
        self::TYPE_CALCULATION => '计算错误',
        self::TYPE_CONCEPT => '概念错误',
        self::TYPE_READING => '审题错误',
        self::TYPE_CARELESS => '粗心大意',
        self::TYPE_UNKNOWN => '未知原因',
    ];

    /**
     * 艾宾浩斯复习间隔（天）
     */
    public static $reviewIntervals = [1, 2, 4, 7, 15, 30];

    /**
     * 表名
     */
    public static function tableName()
    {
        return '{{%addon_tutor_mistake}}';
    }

    /**
     * 验证规则
     */
    public function rules()
    {
        return [
            [['user_id', 'question_id', 'answer_id'], 'required'],
            [['user_id', 'question_id', 'answer_id', 'is_mastered', 'review_count', 'last_review_at', 'next_review_at'], 'integer'],
            [['mistake_type'], 'string', 'max' => 50],
        ];
    }

    /**
     * 属性标签
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'user_id' => '用户ID',
            'question_id' => '题目ID',
            'answer_id' => '作答ID',
            'mistake_type' => '错误类型',
            'is_mastered' => '是否掌握',
            'review_count' => '复习次数',
            'last_review_at' => '最后复习时间',
            'next_review_at' => '下次复习时间',
            'created_at' => '创建时间',
        ];
    }

    /**
     * 获取题目关联
     */
    public function getQuestion()
    {
        return $this->hasOne(Question::class, ['id' => 'question_id']);
    }

    /**
     * 获取作答记录关联
     */
    public function getAnswer()
    {
        return $this->hasOne(StudentAnswer::class, ['id' => 'answer_id']);
    }

    /**
     * 记录复习结果
     *
     * @param bool $isCorrect 本次是否做对
     * @param int $timeSpent 耗时（秒）
     * @return bool
     */
    public function recordReview($isCorrect, $timeSpent = 0)
    {
        $this->review_count++;
        $this->last_review_at = time();

        if ($isCorrect) {
            // 做对了，计算下次复习时间
            $intervalIndex = min($this->review_count, count(self::$reviewIntervals) - 1);
            $days = self::$reviewIntervals[$intervalIndex];
            $this->next_review_at = time() + ($days * 86400);

            // 达到最大复习次数认为已掌握
            if ($this->review_count >= count(self::$reviewIntervals)) {
                $this->is_mastered = 1;
            }
        } else {
            // 做错了，重新从第一天开始
            $this->next_review_at = time() + 86400;
            $this->is_mastered = 0;
        }

        return $this->save();
    }

    /**
     * 获取待复习的错题
     *
     * @param int $userId 用户ID
     * @param string|null $subject 科目筛选
     * @param int $limit 限制数量
     * @return array
     */
    public static function getPendingMistakes($userId, $subject = null, $limit = 20)
    {
        $query = self::find()
            ->where(['user_id' => $userId, 'is_mastered' => 0])
            ->andWhere(['<=', 'next_review_at', time()])
            ->with('question');

        if ($subject) {
            $query->joinWith('question q')
                ->andWhere(['q.subject' => $subject]);
        }

        return $query
            ->orderBy(['next_review_at' => SORT_ASC])
            ->limit($limit)
            ->all();
    }

    /**
     * 获取错误类型选项
     */
    public static function getMistakeTypeOptions()
    {
        return self::$mistakeTypeMap;
    }
}
