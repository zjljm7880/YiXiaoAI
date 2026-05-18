<?php

namespace addons\TutorPro\common\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * Class Config
 * @package addons\TutorPro\common\models
 */
class Config extends ActiveRecord
{
    /**
     * 表名
     */
    public static function tableName()
    {
        return '{{%addon_tutor_config}}';
    }

    /**
     * 规则
     */
    public function rules()
    {
        return [
            [['key'], 'required'],
            [['key'], 'unique'],
            [['value', 'description'], 'string'],
            [['type'], 'string', 'max' => 20],
        ];
    }

    /**
     * 获取配置值
     *
     * @param string $key 配置键
     * @param mixed $default 默认值
     * @return mixed
     */
    public static function getValue($key, $default = null)
    {
        $model = self::findOne(['key' => $key]);
        return $model ? $model->value : $default;
    }

    /**
     * 设置配置值
     *
     * @param string $key 配置键
     * @param string $value 配置值
     * @param string $description 描述
     * @param string $type 类型
     * @return bool
     */
    public static function setValue($key, $value, $description = '', $type = 'string')
    {
        $model = self::findOne(['key' => $key]);
        
        if (!$model) {
            $model = new self();
            $model->key = $key;
        }
        
        $model->value = $value;
        $model->type = $type;
        $model->description = $description;
        
        return $model->save();
    }

    /**
     * 获取所有配置
     *
     * @return array
     */
    public static function getAllValues()
    {
        $configs = self::find()->all();
        $result = [];
        
        foreach ($configs as $config) {
            $result[$config->key] = $config->value;
        }
        
        return $result;
    }
}
