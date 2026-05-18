<?php

namespace addons\TutorPro\common\models;

use Yii;
use common\models\base\BaseModel;

/**
 * 作业管理模型
 *
 * @property int $id
 * @property int $student_id 学生ID
 * @property int $class_id 班级ID
 * @property int $subject_id 科目ID
 * @property int $teacher_id 发送教师ID
 * @property string $type 类型
 * @property string $title 标题
 * @property string $content 内容
 * @property string $questions 题目列表
 * @property int $is_read 是否已读
 * @property int $is_completed 是否完成
 * @property int $completed_at 完成时间
 * @property int $deadline 截止时间
 * @property int $created_at 创建时间
 * @property int $updated_at 更新时间
 * @property int $publish_mode 发布方式: 1=单发 2=班级
 * @property string $attachments 附件列表 JSON
 * @property int $status 状态: 0=草稿 1=已发布 2=进行中 3=已截止 4=已关闭
 * @property int $published_at 发布时间
 * @property int $total_submitted 总提交数
 * @property int $total_corrected 总批改数
 */
class Homework extends BaseModel
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%addon_tutor_homework}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['subject_id', 'teacher_id', 'type', 'title'], 'required'],
            [['student_id', 'class_id', 'subject_id', 'teacher_id', 'is_read', 'is_completed', 'completed_at', 'deadline', 'created_at', 'updated_at', 'publish_mode', 'status', 'published_at', 'total_submitted', 'total_corrected'], 'integer'],
            [['content', 'questions', 'attachments'], 'string'],
            [['type'], 'string', 'max' => 20],
            [['title'], 'string', 'max' => 200],
            [['publish_mode'], 'in', 'range' => [1, 2]],
            [['status'], 'in', 'range' => [0, 1, 2, 3, 4]],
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
            'teacher_id' => '发送教师',
            'type' => '类型',
            'title' => '标题',
            'content' => '内容',
            'questions' => '题目',
            'is_read' => '已读',
            'is_completed' => '已完成',
            'completed_at' => '完成时间',
            'deadline' => '截止时间',
            'created_at' => '创建时间',
            'publish_mode' => '发布方式',
            'attachments' => '附件',
            'status' => '状态',
            'published_at' => '发布时间',
            'total_submitted' => '总提交数',
            'total_corrected' => '总批改数',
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
     * 类型选项
     */
    public static function getTypeOptions()
    {
        return [
            'homework' => '课后作业',
            'mistake' => '错题巩固',
            'exam' => '考试卷子',
            'custom' => '自定义练习',
        ];
    }

    /**
     * 获取类型名称
     */
    public function getTypeName()
    {
        $map = self::getTypeOptions();
        return $map[$this->type] ?? $this->type;
    }

    /**
     * 发布方式选项
     */
    public static function getPublishModeOptions()
    {
        return [
            1 => '单发',
            2 => '班级',
        ];
    }

    /**
     * 获取发布方式名称
     */
    public function getPublishModeName()
    {
        $map = self::getPublishModeOptions();
        return $map[$this->publish_mode] ?? '未知';
    }

    /**
     * 状态选项
     */
    public static function getStatusOptions()
    {
        return [
            0 => '草稿',
            1 => '已发布',
            2 => '进行中',
            3 => '已截止',
            4 => '已关闭',
        ];
    }

    /**
     * 获取状态名称
     */
    public function getStatusName()
    {
        $map = self::getStatusOptions();
        return $map[$this->status] ?? '未知';
    }

    /**
     * 解析附件数组
     */
    public function getAttachmentsArray()
    {
        return $this->parseJson($this->attachments);
    }

    /**
     * 设置附件数组
     */
    public function setAttachmentsArray($data)
    {
        $this->attachments = is_array($data) ? json_encode($data, JSON_UNESCAPED_UNICODE) : $data;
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
     * 检查是否已截止
     */
    public function isExpired()
    {
        if (!$this->deadline) {
            return false;
        }
        return time() > $this->deadline;
    }

    /**
     * 获取提交统计
     */
    public function getSubmissionStats()
    {
        $stats = HomeworkSubmission::find()
            ->where(['homework_id' => $this->id])
            ->select([
                'COUNT(*) as total',
                'SUM(CASE WHEN submit_status = 1 THEN 1 ELSE 0 END) as submitted',
                'SUM(CASE WHEN correction_status = 2 THEN 1 ELSE 0 END) as corrected',
            ])
            ->one();
        
        return [
            'total' => (int)($stats['total'] ?? 0),
            'submitted' => (int)($stats['submitted'] ?? 0),
            'corrected' => (int)($stats['corrected'] ?? 0),
        ];
    }

    /**
     * 获取成绩统计
     */
    public function getScoreStats()
    {
        $stats = HomeworkSubmission::find()
            ->where(['homework_id' => $this->id])
            ->andWhere(['>', 'total_score', 0])
            ->select([
                'AVG(total_score) as avg_score',
                'MAX(total_score) as max_score',
                'MIN(total_score) as min_score',
            ])
            ->one();
        
        return [
            'avg_score' => round((float)($stats['avg_score'] ?? 0), 2),
            'max_score' => round((float)($stats['max_score'] ?? 0), 2),
            'min_score' => round((float)($stats['min_score'] ?? 0), 2),
        ];
    }

    /**
     * 保存前
     */
    public function beforeSave($insert)
    {
        if ($insert) {
            $this->created_at = time();
        }
        
        return parent::beforeSave($insert);
    }
}
