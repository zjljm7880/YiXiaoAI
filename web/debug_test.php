<?php
/**
 * 诊断测试脚本
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<pre>";
echo "=== 1. 测试 autoload ===\n";
try {
    require __DIR__ . '/../vendor/autoload.php';
    echo "✅ autoload.php 加载成功\n";
} catch (Exception $e) {
    echo "❌ autoload.php 加载失败: " . $e->getMessage() . "\n";
    exit;
}

echo "\n=== 2. 测试 Yii 配置 ===\n";
try {
    $config = require __DIR__ . '/../api/config/main.php';
    echo "✅ 配置文件加载成功\n";
    echo "Yii class exists: " . (class_exists('yii\web\Application') ? "是" : "否") . "\n";
} catch (Exception $e) {
    echo "❌ 配置文件加载失败: " . $e->getMessage() . "\n";
    exit;
}

echo "\n=== 3. 测试 EduTutorService ===\n";
try {
    // 手动引入需要的类
    require_once __DIR__ . '/../addons/TutorPro/common/services/EduTutorService.php';
    require_once __DIR__ . '/../addons/TutorPro/common/services/QianfanService.php';
    require_once __DIR__ . '/../addons/TutorPro/common/models/Task.php';
    echo "✅ 类文件引入成功\n";
} catch (Exception $e) {
    echo "❌ 类文件引入失败: " . $e->getMessage() . "\n";
    exit;
}

echo "\n=== 4. 测试 EduTutorService::analyzeHomework 方法存在 ===\n";
try {
    $ref = new ReflectionMethod('addons\TutorPro\common\services\EduTutorService', 'analyzeHomework');
    echo "✅ analyzeHomework 方法存在，参数数量: " . $ref->getNumberOfParameters() . "\n";
} catch (Exception $e) {
    echo "❌ analyzeHomework 方法不存在: " . $e->getMessage() . "\n";
}

echo "\n=== 5. 测试 QianfanService::chat 方法存在 ===\n";
try {
    $ref = new ReflectionMethod('addons\TutorPro\common\services\QianfanService', 'chat');
    echo "✅ QianfanService::chat 方法存在\n";
} catch (Exception $e) {
    echo "❌ QianfanService::chat 方法不存在: " . $e->getMessage() . "\n";
}

echo "\n=== 诊断完成 ===\n";
echo "</pre>";
