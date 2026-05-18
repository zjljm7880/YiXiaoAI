<?php

namespace addons\TutorPro\common\models;

use Yii;
use common\models\base\BaseModel;

/**
 * 学生作答记录模型
 *
 * @property int $id
 * @property int $user_id
 * @property int $question_id
 * @property string $image_url
 * @property string $answer_text
 * @property int $is_correct
 * @property float $confidence
 * @property string $batch_id
 * @property int $submitted_at
 * @property int $created_at
 */
class StudentAnswer extends \common\models\base\BaseModel
{
    /**
     * 表名
     */
    public static function tableName()
    {
        return '{{%addon_tutor_answer}}';
    }

    /**
     * 验证规则
     */
    public function rules()
    {
        return [
            [['user_id', 'question_id'], 'required'],
            [['user_id', 'question_id', 'is_correct', 'submitted_at'], 'integer'],
            [['confidence'], 'number'],
            [['image_url'], 'string', 'max' => 500],
            [['answer_text'], 'string'],
            [['batch_id'], 'string', 'max' => 50],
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
            'image_url' => '作答图片',
            'answer_text' => '答案文本',
            'is_correct' => '是否正确',
            'confidence' => '置信度',
            'batch_id' => '批次ID',
            'submitted_at' => '提交时间',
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
     * 获取用户关联
     */
    public function getUser()
    {
        return $this->hasOne(Yii::$app->user->identityClass, ['id' => 'user_id']);
    }

    /**
     * 获取错题记录关联
     */
    public function getMistake()
    {
        return $this->hasOne(MistakeRecord::class, ['answer_id' => 'id']);
    }

    /**
     * 保存作答记录并自动创建错题
     */
    public function saveAndCreateMistake()
    {
        $transaction = Yii::$app->db->beginTransaction();
        try {
            $this->submitted_at = time();
            $this->created_at = time();

            if (!$this->save()) {
                throw new \Exception('保存作答记录失败');
            }

            // 如果答错，自动创建错题记录
            if (!$this->is_correct) {
                $mistake = new MistakeRecord();
                $mistake->user_id = $this->user_id;
                $mistake->question_id = $this->question_id;
                $mistake->answer_id = $this->id;
                $mistake->next_review_at = time() + 86400; // 1天后复习
                $mistake->created_at = time();

                if (!$mistake->save()) {
                    throw new \Exception('创建错题记录失败');
                }
            }

            $transaction->commit();
            return true;
        } catch (\Exception $e) {
            $transaction->rollBack();
            throw $e;
        }
    }
}
