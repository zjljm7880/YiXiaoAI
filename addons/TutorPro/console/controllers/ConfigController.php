<?php

namespace addons\TutorPro\console\controllers;

use Yii;
use addons\TutorPro\common\helpers\ConfigHelper;

/**
 * 配置管理命令
 *
 * 运行方式：php yii tutor-pro/config/set
 */
class ConfigController extends \yii\console\Controller
{
    /**
     * 设置配置
     *
     * @param string $key 配置键
     * @param string $value 配置值
     */
    public function actionSet($key, $value)
    {
        ConfigHelper::set($key, $value);
        echo "配置已保存: {$key} = {$value}\n";
    }

    /**
     * 获取配置
     *
     * @param string $key 配置键
     */
    public function actionGet($key)
    {
        $value = ConfigHelper::get($key);
        echo "{$key} = {$value}\n";
    }

    /**
     * 列出所有配置
     */
    public function actionList()
    {
        $configs = ConfigHelper::getAll();
        foreach ($configs as $key => $value) {
            echo "{$key} = {$value}\n";
        }
    }

    /**
     * 批量设置 EduTutor 配置
     *
     * @param string $accessKeyId AccessKey ID
     * @param string $accessKeySecret AccessKey Secret
     * @param string $workspaceId Workspace ID
     */
    public function actionSetupEduTutor($accessKeyId, $accessKeySecret, $workspaceId)
    {
        ConfigHelper::set([
            'access_key_id' => $accessKeyId,
            'access_key_secret' => $accessKeySecret,
            'workspace_id' => $workspaceId,
        ]);

        echo "EduTutor 配置已保存:\n";
        echo "  access_key_id: {$accessKeyId}\n";
        echo "  access_key_secret: ********\n";
        echo "  workspace_id: {$workspaceId}\n";
    }
}
