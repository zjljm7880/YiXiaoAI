<?php
/**
 * 逐步测试批改API调用链
 * Task: task_1777452337_4363
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

define('YII_DEBUG', true);
require __DIR__ . '/../../vendor/autoload.php';
require __DIR__ . '/../../vendor/yiisoft/yii2/Yii.php';
require __DIR__ . '/../../api/config/main.php';

$config['components']['db']['dsn'] = 'mysql:host=127.0.0.1;dbname=yixiaoai';
$config['components']['db']['username'] = 'yixiao';
$config['components']['db']['password'] = '402203';

$app = new yii\db\Connection($config['components']['db']);
$app->open();

echo "=== Test API Chain ===\n\n";

// 1. Get task info
$taskId = 'task_1777452337_4363';
$row = $app->createCommand("SELECT * FROM rf_addon_tutor_task WHERE task_id = :task_id")
    ->bindValue(':task_id', $taskId)
    ->queryOne();

if (!$row) {
    die("Task not found\n");
}

echo "[1] Task: {$row['task_id']}, Status: {$row['status']}\n";

$images = json_decode($row['images'], true);
$imagePath = $images[0] ?? null;
$fullPath = 'H:/phpstudy_pro/WWW/YiXiaoAi/' . $imagePath;

echo "[2] Image: {$fullPath}\n";
echo "    Exists: " . (file_exists($fullPath) ? "YES" : "NO") . "\n";
if (file_exists($fullPath)) {
    echo "    Size: " . filesize($fullPath) . " bytes\n";
}

// 3. Test PaddleVL
echo "[3] Testing PaddleVL...\n";
try {
    $paddleVL = new \addons\TutorPro\common\services\PaddleVLService();
    $paddleResult = $paddleVL->parseDocument($fullPath);

    if ($paddleResult && !empty($paddleResult['raw_result'])) {
        echo "    [OK] raw_result size: " . strlen($paddleResult['raw_result']) . " bytes\n";
    } else {
        echo "    [FAIL] Empty result\n";
    }
} catch (\Exception $e) {
    echo "    [ERROR] " . $e->getMessage() . "\n";
    echo "    File: " . basename($e->getFile()) . ":" . $e->getLine() . "\n";
}

echo "\nDone.\n";
