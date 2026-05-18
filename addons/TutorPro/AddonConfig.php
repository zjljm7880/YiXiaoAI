<?php

namespace addons\TutorPro;

use common\components\BaseAddonConfig;
use addons\TutorPro\services\Application;
use addons\TutorPro\common\components\Bootstrap;

/**
 * Class Addon
 * @package addons\TutorPro
 */
class AddonConfig extends BaseAddonConfig
{
    /**
     * 基础信息
     *
     * @var array
     */
    public $info = [
        'name' => 'TutorPro',
        'title' => '教师辅助系统',
        'brief_introduction' => '基于阿里云通义千问的作业批改、错题管理和备课辅助工具',
        'description' => '支持拍照批改作业、智能错题本、个性化学习报告、教师备课辅助等功能',
        'author' => '佳明',
        'version' => '1.0.0',
    ];

    /**
     * 应用配置
     *
     * 例如：菜单设置/权限设置/快捷入口
     *
     * @var array
     */
    public $appsConfig = [
        'backend' => 'common/config/backend.php',
        'frontend' => 'common/config/frontend.php',
        'html5' => 'common/config/html5.php',
        'merchant' => 'common/config/merchant.php',
        'api' => 'common/config/api.php',
    ];

    /**
     * 引导文件
     *
     * 设置后系统会在执行插件控制器前执行
     *
     * @var Bootstrap
     */
    public $bootstrap = Bootstrap::class;

    /**
     * 服务层
     *
     * 设置后系统会自动注册
     *
     * 调用方式
     *
     * Yii::$app->插件名称 + Services
     *
     * @var Application
     */
    public $service = Application::class;

    /**
     * 类别
     *
     * @var string
     * [
     *      'plug'      => "功能插件",
     *      'business'  => "主要业务",
     *      'customer'  => "客户关系",
     *      'activity'  => "营销及活动",
     *      'services'  => "常用服务及工具",
     *      'biz'       => "行业解决方案",
     *      'h5game'    => "小游戏",
     *      'other'     => "其他",
     * ]
     */
    public $group = 'business';

    /**
     * 保存在当前模块的根目录下面
     *
     * 例如 $install = 'Install';
     * 安装类
     * @var string
     */
    public $install = 'Install';

    /**
     * 卸载SQL类
     *
     * @var string
     */
    public $uninstall = 'UnInstall';

    /**
     * 更新SQL类
     *
     * @var string
     */
    public $upgrade = 'Upgrade';
}
