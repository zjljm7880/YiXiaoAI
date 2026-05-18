<?php

namespace addons\TutorPro\common\models;

use Yii;
use common\models\base\BaseModel;

/**
 * 科目模型
 *
 * @property int $id
 * @property string $name 科目名称
 * @property string $code 科目代码
 * @property int $sort 排序
 * @property int $status 状态
 * @property int $created_at 创建时间
 */
class Subject extends BaseModel
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%addon_tutor_subject}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['name', 'code'], 'required'],
            [['sort', 'status', 'created_at'], 'integer'],
            [['name'], 'string', 'max' => 50],
            [['code'], 'string', 'max' => 20],
            [['code'], 'unique'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'name' => '科目名称',
            'code' => '科目代码',
            'sort' => '排序',
            'status' => '状态',
            'created_at' => '创建时间',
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

    /**
     * 获取所有科目
     */
    public static function getOptions()
    {
        $subjects = self::find()
            ->where(['status' => 1])
            ->orderBy('sort')
            ->asArray()
            ->all();
        
        return array_column($subjects, 'name', 'id');
    }

    /**
     * 获取科目Map (code => name)
     */
    public static function getMap()
    {
        $subjects = self::find()
            ->where(['status' => 1])
            ->orderBy('sort')
            ->asArray()
            ->all();
        
        return array_column($subjects, 'name', 'code');
    }
}
