<?php

namespace addons\TutorPro\common\models;

use Yii;
use common\models\base\BaseModel;

/**
 * 教师模型
 *
 * @property int $id
 * @property int $user_id 关联用户ID
 * @property string $name 姓名
 * @property int $gender 性别 1男2女
 * @property string $phone 手机
 * @property string $subjects 可教科目（多个逗号分隔）
 * @property int $is_head_teacher 是否可担任班主任
 * @property int $status 状态
 * @property int $created_at 创建时间
 * @property int $updated_at 更新时间
 */
class Teacher extends BaseModel
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%addon_tutor_teacher}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['name'], 'required'],
            [['user_id', 'gender', 'is_head_teacher', 'status', 'created_at', 'updated_at'], 'integer'],
            [['name'], 'string', 'max' => 50],
            [['phone'], 'string', 'max' => 20],
            [['subjects'], 'safe'],
        ];
    }

    /**
     * 加载数据时处理 subjects 字段
     */
    public function load($data, $formName = null)
    {
        $loaded = parent::load($data, $formName);
        
        // subjects 现在是单个值，直接使用
        return $loaded;
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'user_id' => '关联用户',
            'name' => '姓名',
            'gender' => '性别',
            'phone' => '手机',
            'subjects' => '可教科目',
            'is_head_teacher' => '可担任班主任',
            'status' => '状态',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
        ];
    }

    /**
     * 获取性别选项
     */
    public static function getGenderMap()
    {
        return [
            1 => '男',
            2 => '女',
        ];
    }

    /**
     * 获取科目列表（单选）
     */
    public static function getSubjectOptions()
    {
        $subjects = Subject::find()
            ->where(['status' => 1])
            ->orderBy('sort')
            ->asArray()
            ->all();
        
        return array_column($subjects, 'name', 'code');
    }
    
    /**
     * 获取科目名称
     */
    public function getSubjectName()
    {
        if (empty($this->subjects)) {
            return '-';
        }
        
        $subject = Subject::findOne(['code' => $this->subjects, 'status' => 1]);
        return $subject ? $subject->name : '-';
    }

    /**
     * 获取科目名称
     */
    public function getSubjectsName()
    {
        if (empty($this->subjects)) {
            return '-';
        }
        
        $subjects = Subject::find()
            ->where(['status' => 1])
            ->asArray()
            ->all();
        $subjectMap = array_column($subjects, 'name', 'code');
        
        $codes = explode(',', $this->subjects);
        $names = [];
        foreach ($codes as $code) {
            if (isset($subjectMap[$code])) {
                $names[] = $subjectMap[$code];
            }
        }
        
        return implode(', ', $names);
    }

    /**
     * 是否教授某科目
     */
    public function teachesSubject($subjectCode)
    {
        if (empty($this->subjects)) {
            return false;
        }
        
        $subjects = explode(',', $this->subjects);
        return in_array($subjectCode, $subjects);
    }

    /**
     * 获取关联用户
     */
    public function getUser()
    {
        return $this->hasOne(\common\models\backend\Member::class, ['id' => 'user_id']);
    }

    /**
     * 保存前
     */
    public function beforeSave($insert)
    {
        if ($insert) {
            $this->created_at = time();
        }
        $this->updated_at = time();
        
        return parent::beforeSave($insert);
    }
}
