<?php

namespace addons\TutorPro\common\models;

use Yii;
use common\models\base\BaseModel;

/**
 * 作业提交模型
 *
 * @property int $id
 * @property int $homework_id 作业ID
 * @property int $student_id 学生ID
 * @property string $student_name 学生姓名
 * @property int $class_id 班级ID
 * @property string $submit_images 提交图片 JSON
 * @property string $submit_files 提交文件 JSON
 * @property string $submit_text 文字提交内容
 * @property int $submit_status 提交状态: 0=未提交 1=已提交
 * @property int $submit_at 提交时间
 * @property int $correction_status 批改状态: 0=待批改 1=批改中 2=已完成
 * @property string $correction_progress 批改进度 如 3/10 或 30%
 * @property float $total_score 总分
 * @property float $max_score 满分
 * @property int $created_at 创建时间
 * @property int $updated_at 更新时间
 * @property string $correction_comment 批改备注
 * @property string $question_num 题号
 * @property string $question_type 题型
 * @property float $score 得分
 */
class HomeworkSubmission extends BaseModel
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%addon_tutor_homework_submission}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['homework_id', 'student_id', 'class_id'], 'required'],
            [['homework_id', 'student_id', 'class_id', 'submit_status', 'submit_at', 'correction_status', 'created_at', 'updated_at'], 'integer'],
            [['submit_images', 'submit_files', 'submit_text', 'correction_comment'], 'string'],
            [['student_name'], 'string', 'max' => 50],
            [['correction_progress'], 'string', 'max' => 50],
            [['question_num', 'question_type'], 'string', 'max' => 20],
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
            'homework_id' => '作业ID',
            'student_id' => '学生ID',
            'student_name' => '学生姓名',
            'class_id' => '班级ID',
            'submit_images' => '提交图片',
            'submit_files' => '提交文件',
            'submit_text' => '文字内容',
            'submit_status' => '提交状态',
            'submit_at' => '提交时间',
            'correction_status' => '批改状态',
            'correction_progress' => '批改进度',
            'total_score' => '总分',
            'max_score' => '满分',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
            'correction_comment' => '批改备注',
            'question_num' => '题号',
            'question_type' => '题型',
            'score' => '得分',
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
     * 获取批改进度记录
     */
    public function getCorrectionProgress()
    {
        return $this->hasMany(HomeworkCorrectionProgress::class, ['submission_id' => 'id']);
    }

    /**
     * 获取提交图片数组
     */
    public function getSubmitImagesArray()
    {
        return $this->parseJson($this->submit_images);
    }

    /**
     * 获取提交文件数组
     */
    public function getSubmitFilesArray()
    {
        return $this->parseJson($this->submit_files);
    }

    /**
     * 获取提交状态名称
     */
    public function getSubmitStatusName()
    {
        $map = self::getSubmitStatusOptions();
        return $map[$this->submit_status] ?? '未知';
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
     * 提交状态选项
     */
    public static function getSubmitStatusOptions()
    {
        return [
            0 => '未提交',
            1 => '已提交',
        ];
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
}
