<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use yii\web\Controller;
use common\helpers\AddonHelper;
use common\enums\AppEnum;
use common\helpers\ResultHelper;

/**
 * 菜单刷新控制器
 * 用于在后台刷新插件菜单
 * 
 * 访问地址: /tutor/admin/menu-refresh
 */
class MenuRefreshController extends Controller
{
    /**
     * 刷新菜单
     */
    public function actionIndex()
    {
        $name = 'TutorPro';
        
        try {
            // 获取插件配置类
            if (!($class = AddonHelper::getAddonConfig($name))) {
                return ResultHelper::json(422, '实例化失败,插件不存在或检查插件名称');
            }
            
            $config = new $class;
            $rootPath = AddonHelper::getAddonRootPath($name);
            
            // 获取应用配置
            foreach ($config->appsConfig as $appId => $item) {
                if (!in_array($appId, array_keys(AppEnum::getMap()))) {
                    continue;
                }
                
                $file = $rootPath . $item;
                if (!file_exists($file)) {
                    continue;
                }
                
                $appConfig = require $file;
                
                // 菜单配置
                if (isset($appConfig['config']['menu'])) {
                    $menuConfig = $appConfig['config']['menu'];
                    
                    // 创建菜单分类
                    $cate = Yii::$app->services->menuCate->createByAddon(
                        $appId,
                        $config->info,
                        $menuConfig['icon'] ?? 'fa fa-puzzle-piece',
                        $menuConfig['location'] ?? 'default',
                        $menuConfig['sort'] ?? 999,
                        $menuConfig['pattern'] ?? []
                    );
                    
                    // 删除旧菜单
                    Yii::$app->services->menu->delByCate($cate);
                    
                    // 创建新菜单
                    if (isset($appConfig['menu']) && !empty($appConfig['menu'])) {
                        $count = Yii::$app->services->menu->createByAddon($appConfig['menu'], $cate);
                    }
                }
            }
            
            return ResultHelper::json(200, '菜单刷新成功，请刷新页面');
            
        } catch (\Exception $e) {
            return ResultHelper::json(422, '刷新失败: ' . $e->getMessage());
        }
    }
}
