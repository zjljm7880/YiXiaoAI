<?php
/**
 * 处理 submitting 状态的任务
 */
define('YII_DEBUG', true);
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/yiisoft/yii2/Yii.php';
require __DIR__ . '/addons/TutorPro/vendor/autoload.php';

$config = [
    'id' => 'process-submitting',
    'basePath' => __DIR__,
    'components' => [
        'db' => [
            'class' => 'yii\db\Connection',
            'dsn' => 'mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4',
            'username' => 'yixiao',
            'password' => '402203',
        ],
        'redis' => [
            'class' => 'yii\redis\Connection',
            'hostname' => '127.0.0.1',
            'port' => 6379,
            'database' => 0,
        ],
    ],
];

$app = new yii\console\Application($config);

// 加载 addon 配置
$addonConfig = require __DIR__ . '/addons/TutorPro/api/config/main-local.php';
if (isset($addonConfig['components'])) {
    foreach ($addonConfig['components'] as $name => $component) {
        if (is_array($component) && !isset($component['class'])) {
            continue;
        }
        $app->set($name, $component);
    }
}

use addons\TutorPro\common\models\Task;
use addons\TutorPro\common\jobs\ProcessCorrectionJob;

echo "=== 处理 submitting 状态的任务 ===\n\n";

$pdo = new \PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');

// 查找 submitting 状态的任务
$stmt = $pdo->query("SELECT task_id, created_at FROM rf_addon_tutor_task WHERE status = 'submitting' ORDER BY id LIMIT 5");
$tasks = $stmt->fetchAll(\PDO::FETCH_ASSOC);

if (empty($tasks)) {
    echo "没有找到 submitting 状态的任务\n";
    exit(0);
}

echo "找到 " . count($tasks) . " 个 submitting 状态的任务\n\n";

foreach ($tasks as $task) {
    $taskId = $task['task_id'];
    echo "处理任务: {$taskId}\n";
    
    try {
        // 重置为 pending
        $pdo->exec("UPDATE rf_addon_tutor_task SET status = 'pending' WHERE task_id = '" . addslashes($taskId) . "'");
        
        // 创建并执行 Job
        $job = new ProcessCorrectionJob(['taskId' => $taskId]);
        $job->executeDirectly();
        
        echo "  ✓ 处理完成\n";
    } catch (\Exception $e) {
        echo "  ✗ 处理失败: " . $e->getMessage() . "\n";
        
        // 标记为失败
        $pdo->exec("UPDATE rf_addon_tutor_task SET status = 'failed' WHERE task_id = '" . addslashes($taskId) . "'");
    }
    
    echo "\n";
}

echo "处理完成\n";
