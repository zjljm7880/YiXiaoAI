<?php

namespace addons\TutorPro\common\models;

use Yii;
use common\models\base\BaseModel;

/**
 * 题目模型
 *
 * @property int $id
 * @property string $subject
 * @property int $grade_level
 * @property string $chapter
 * @property int $knowledge_point_id
 * @property int $difficulty
 * @property string $question_text
 * @property string $answer
 * @property string $solution
 * @property string $source
 * @property int $created_at
 * @property int $updated_at
 */
class Question extends \common\models\base\BaseModel
{
    /**
     * 科目常量
     */
    const SUBJECT_CHINESE = 'chinese';
    const SUBJECT_MATH = 'math';
    const SUBJECT_ENGLISH = 'english';
    const SUBJECT_PHYSICS = 'physics';
    const SUBJECT_CHEMISTRY = 'chemistry';

    /**
     * 科目映射
     */
    public static $subjectMap = [
        self::SUBJECT_CHINESE => '语文',
        self::SUBJECT_MATH => '数学',
        self::SUBJECT_ENGLISH => '英语',
        self::SUBJECT_PHYSICS => '物理',
        self::SUBJECT_CHEMISTRY => '化学',
    ];

    /**
     * 难度等级映射
     */
    public static $difficultyMap = [
        1 => '简单',
        2 => '较易',
        3 => '中等',
        4 => '较难',
        5 => '困难',
    ];

    /**
     * 表名
     */
    public static function tableName()
    {
        return '{{%addon_tutor_question}}';
    }

    /**
     * 题型常量
     */
    const TYPE_CHOICE = 'choice';
    const TYPE_FILL = 'fill';
    const TYPE_ESSAY = 'essay';
    const TYPE_SUBJECTIVE = 'subjective';
    const TYPE_JUDGE = 'judge';

    /**
     * 题型映射
     */
    public static $typeMap = [
        self::TYPE_CHOICE => '选择题',
        self::TYPE_FILL => '填空题',
        self::TYPE_ESSAY => '作文题',
        self::TYPE_SUBJECTIVE => '主观题',
        self::TYPE_JUDGE => '判断题',
    ];

    /**
     * 验证规则
     */
    public function rules()
    {
        return [
            [['subject', 'grade_level', 'question_text', 'answer'], 'required'],
            [['grade_level', 'knowledge_point_id', 'difficulty'], 'integer'],
            [['subject'], 'string', 'max' => 20],
            [['chapter', 'source'], 'string', 'max' => 100],
            [['difficulty'], 'default', 'value' => 3],
            [['difficulty'], 'in', 'range' => [1, 2, 3, 4, 5]],
            [['question_type'], 'default', 'value' => self::TYPE_CHOICE],
            [['options'], 'safe'],
        ];
    }

    /**
     * 属性标签
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'subject' => '科目',
            'grade_level' => '年级',
            'chapter' => '章节',
            'knowledge_point_id' => '知识点',
            'difficulty' => '难度',
            'question_text' => '题目',
            'answer' => '答案',
            'solution' => '解析',
            'source' => '来源',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
        ];
    }

    /**
     * 获取科目名称
     */
    public function getSubjectName()
    {
        return self::$subjectMap[$this->subject] ?? $this->subject;
    }

    /**
     * 获取难度名称
     */
    public function getDifficultyName()
    {
        return self::$difficultyMap[$this->difficulty] ?? '未知';
    }

    /**
     * 获取知识点关联
     */
    public function getKnowledgePoint()
    {
        return $this->hasOne(KnowledgePoint::class, ['id' => 'knowledge_point_id']);
    }

    /**
     * 获取作答记录关联
     */
    public function getAnswers()
    {
        return $this->hasMany(StudentAnswer::class, ['question_id' => 'id']);
    }

    /**
     * 获取错题记录关联
     */
    public function getMistakes()
    {
        return $this->hasMany(MistakeRecord::class, ['question_id' => 'id']);
    }

    /**
     * 获取年级范围选项
     */
    public static function getGradeOptions()
    {
        return [
            1 => '一年级',
            2 => '二年级',
            3 => '三年级',
            4 => '四年级',
            5 => '五年级',
            6 => '六年级',
            7 => '初一',
            8 => '初二',
            9 => '初三',
            10 => '高一',
            11 => '高二',
            12 => '高三',
        ];
    }

    /**
     * 获取题型名称
     */
    public function getTypeName()
    {
        return self::$typeMap[$this->question_type] ?? $this->question_type;
    }

    /**
     * 获取题型别名（兼容API返回type字段）
     */
    public function getType()
    {
        return $this->question_type ?? self::TYPE_CHOICE;
    }

    /**
     * 获取选项数据（兼容 JSON 字符串和数组）
     */
    public function getOptionsArray()
    {
        if (!$this->options) return [];
        if (is_string($this->options)) {
            try {
                return json_decode($this->options, true) ?: [];
            } catch (\Exception $e) {
                return [];
            }
        }
        return is_array($this->options) ? $this->options : [];
    }

    /**
     * 设置选项数据
     */
    public function setOptionsArray($value)
    {
        $this->options = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
    }
}
