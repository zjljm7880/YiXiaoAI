<?php

namespace addons\TutorPro\common\helpers;

use Yii;
use yii\helpers\Json;

/**
 * Class ConfigHelper
 * @package addons\TutorPro\common\helpers
 */
class ConfigHelper
{
    /**
     * 获取配置
     *
     * @param string $key
     * @param mixed $default
     * @param string $prefix
     * @return mixed
     */
    public static function get($key, $default = null, $prefix = 'tutor-pro')
    {
        $config = Yii::$app->services->addonsConfig->getConfig($prefix . '-' . $key);
        return $config ?? $default;
    }

    /**
     * 设置配置
     *
     * @param string $key
     * @param mixed $value
     * @param string $prefix
     */
    public static function set($key, $value = null, $prefix = 'tutor-pro')
    {
        if (is_array($key)) {
            $configs = [];
            foreach ($key as $k => $v) {
                $configs[$prefix . '-' . $k] = $v;
            }
            Yii::$app->services->addonsConfig->setConfig($configs);
        } else {
            Yii::$app->services->addonsConfig->setConfig([$prefix . '-' . $key => $value]);
        }
    }

    /**
     * 获取所有配置
     *
     * @param string $prefix
     * @return array
     */
    public static function getAll($prefix = 'tutor-pro')
    {
        $all = Yii::$app->services->addonsConfig->getConfig();
        $configs = [];
        
        if (is_array($all)) {
            foreach ($all as $key => $value) {
                if (strpos($key, $prefix . '-') === 0) {
                    $configKey = substr($key, strlen($prefix) + 1);
                    $configs[$configKey] = $value;
                }
            }
        }
        
        return $configs;
    }
}
