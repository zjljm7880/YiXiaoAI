<?php
/**
 * 重新安装 TutorPro 插件的菜单
 * 运行: php yii tutor-pro/menu-refresh
 */

namespace addons\TutorPro\commands;

use Yii;
use yii\console\Controller;
use common\helpers\AddonHelper;
use common\enums\AppEnum;

class MenuRefreshController extends Controller
{
    /**
     * 刷新插件菜单
     */
    public function actionIndex()
    {
        $name = 'TutorPro';
        
        echo "=== 开始刷新 {$name} 插件菜单 ===\n";
        
        // 获取插件配置类
        if (!($class = AddonHelper::getAddonConfig($name))) {
            echo "错误: 实例化失败,插件不存在或检查插件名称\n";
            return 1;
        }
        
        $config = new $class;
        $rootPath = AddonHelper::getAddonRootPath($name);
        
        echo "插件信息:\n";
        echo "  - 名称: {$config->info['title']}\n";
        echo "  - 版本: {$config->info['version']}\n";
        echo "  - 根路径: {$rootPath}\n";
        
        // 获取已安装的插件信息
        $addon = Yii::$app->services->addons->findByName($name);
        if (!$addon) {
            echo "错误: 插件 {$name} 尚未安装\n";
            echo "请先在后台「应用管理」中安装插件\n";
            return 1;
        }
        
        echo "\n已安装版本: {$addon->version}\n";
        
        // 获取应用配置
        foreach ($config->appsConfig as $appId => $item) {
            if (!in_array($appId, array_keys(AppEnum::getMap()))) {
                echo "跳过应用 {$appId}: 不在允许的应用列表中\n";
                continue;
            }
            
            $file = $rootPath . $item;
            if (!file_exists($file)) {
                echo "跳过应用 {$appId}: 配置文件不存在\n";
                continue;
            }
            
            $appConfig = require $file;
            
            // 菜单配置
            if (isset($appConfig['config']['menu'])) {
                $menuConfig = $appConfig['config']['menu'];
                
                echo "\n处理应用 {$appId} 的菜单:\n";
                echo "  - 位置: " . ($menuConfig['location'] ?? 'default') . "\n";
                echo "  - 图标: " . ($menuConfig['icon'] ?? '无') . "\n";
                
                // 创建菜单分类
                $cate = Yii::$app->services->menuCate->createByAddon(
                    $appId,
                    $config->info,
                    $menuConfig['icon'] ?? 'fa fa-puzzle-piece',
                    $menuConfig['location'] ?? 'default',
                    $menuConfig['sort'] ?? 999,
                    $menuConfig['pattern'] ?? []
                );
                
                echo "  - 菜单分类ID: {$cate}\n";
                
                // 删除旧菜单
                Yii::$app->services->menu->delByCate($cate);
                echo "  - 已删除旧菜单\n";
                
                // 创建新菜单
                if (isset($appConfig['menu']) && !empty($appConfig['menu'])) {
                    $count = Yii::$app->services->menu->createByAddon($appConfig['menu'], $cate);
                    echo "  - 已创建 {$count} 个菜单项\n";
                    
                    // 列出所有菜单
                    $menus = Yii::$app->services->menu->findAll($appId, $name);
                    echo "\n当前菜单列表:\n";
                    foreach ($menus as $menu) {
                        $indent = $menu['pid'] == $cate ? '  ' : '    ';
                        echo "{$indent}- {$menu['title']} ({$menu['name']})\n";
                    }
                }
            }
        }
        
        echo "\n=== 菜单刷新完成 ===\n";
        echo "请刷新后台页面查看新菜单\n";
        
        return 0;
    }
}
