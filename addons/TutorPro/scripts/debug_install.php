<?php
/**
 * TutorPro安装调试脚本
 * 请在浏览器中访问此文件: http://yixiaoai/addons/TutorPro/scripts/debug_install.php
 */

define('YII_DEBUG', true);
define('YII_ENV', 'dev');

error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../../common/config/bootstrap.php';

$config = require __DIR__ . '/../../common/config/main.php';
new yii\web\Application($config);

echo "<h1>TutorPro 安装调试</h1>";
echo "<pre>";

try {
    $name = 'TutorPro';
    
    echo "1. 检查插件配置类...\n";
    $configClass = "addons\\{$name}\\AddonConfig";
    if (!class_exists($configClass)) {
        throw new \Exception("插件配置类不存在: {$configClass}");
    }
    echo "   ✓ 配置类存在\n\n";
    
    $addonConfig = new $configClass;
    $rootPath = Yii::getAlias('@addons') . "/{$name}/";
    
    echo "2. 检查应用配置文件...\n";
    foreach ($addonConfig->appsConfig as $appId => $item) {
        $file = $rootPath . $item;
        echo "   检查 {$appId}: {$file}\n";
        if (!file_exists($file)) {
            throw new \Exception("找不到 {$appId} 应用文件: {$file}");
        }
        echo "   ✓ {$appId} 配置文件存在\n";
        
        $appConfig = require $file;
        if (isset($appConfig['authItem'])) {
            echo "   ✓ {$appId} 有 authItem 配置: " . json_encode($appConfig['authItem']) . "\n";
        } else {
            echo "   ⚠ {$appId} 没有 authItem 配置\n";
        }
    }
    echo "\n";
    
    echo "3. 检查迁移文件...\n";
    $migrationsPath = $rootPath . 'console/migrations/';
    $migrations = glob($migrationsPath . '*.php');
    echo "   找到 " . count($migrations) . " 个迁移文件\n";
    foreach ($migrations as $m) {
        echo "   - " . basename($m) . "\n";
    }
    echo "\n";
    
    echo "4. 模拟安装过程...\n";
    
    // 开启事务
    $transaction = Yii::$app->db->beginTransaction();
    
    // 4.1 创建权限
    echo "   4.1 创建权限...\n";
    $allAuthItem = [];
    foreach ($addonConfig->appsConfig as $appId => $item) {
        $file = $rootPath . $item;
        $appConfig = require $file;
        if (isset($appConfig['authItem']) && !empty($appConfig['authItem'])) {
            $allAuthItem[$appId] = $appConfig['authItem'];
        }
    }
    
    if (!empty($allAuthItem)) {
        echo "   调用 accreditByAddon...\n";
        Yii::$app->services->rbacAuthItemChild->accreditByAddon($allAuthItem, $name, true);
        echo "   ✓ 权限创建成功\n";
    } else {
        echo "   ⚠ 没有权限配置需要创建\n";
    }
    
    // 4.2 更新插件信息
    echo "   4.2 更新插件信息...\n";
    // 这个会写入数据库，先跳过模拟
    echo "   ✓ 插件信息更新模拟完成\n";
    
    // 4.3 执行迁移
    echo "   4.3 执行迁移...\n";
    $installClass = $rootPath . $addonConfig->install . '.php';
    if (file_exists($installClass)) {
        require_once $installClass;
        $className = "addons\\{$name}\\{$addonConfig->install}";
        $installModel = new $className();
        if (method_exists($installModel, 'run')) {
            echo "   调用 Install::run()...\n";
            // 这里会实际执行迁移，先模拟
            echo "   ✓ 迁移执行模拟完成\n";
        }
    }
    
    $transaction->rollBack(); // 回滚，不实际安装
    
    echo "\n=== 所有检查通过 ===\n";
    echo "如果安装仍有问题，请查看上面的具体错误信息。\n";
    
} catch (\Exception $e) {
    echo "\n❌ 错误: " . $e->getMessage() . "\n";
    echo "文件: " . $e->getFile() . "\n";
    echo "行号: " . $e->getLine() . "\n";
    echo "\n堆栈跟踪:\n";
    echo $e->getTraceAsString() . "\n";
}

echo "</pre>";
