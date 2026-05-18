<?php
// 快速查询任务详情
defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'dev');

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';
require __DIR__ . '/../common/config/bootstrap.php';
require __DIR__ . '/../frontend/config/bootstrap.php';

$config = yii\helpers\ArrayHelper::merge(
    require __DIR__ . '/../common/config/main.php',
    require __DIR__ . '/../common/config/main-local.php',
    require __DIR__ . '/../frontend/config/main.php',
    require __DIR__ . '/../frontend/config/main-local.php'
);

$app = new yii\web\Application($config);

$taskId = 'task_1777270494_1792';

$row = $app->db->createCommand("SELECT task_id, status, result_status, submit_status, retry_count, error_message, images, created_at, submit_at FROM rf_tutor_task WHERE task_id = :id")
    ->bindValue(':id', $taskId)
    ->queryOne();

if ($row) {
    echo "=== 任务详情 ===\n";
    echo "task_id: {$row['task_id']}\n";
    echo "status: {$row['status']}\n";
    echo "result_status: {$row['result_status']}\n";
    echo "submit_status: {$row['submit_status']}\n";
    echo "retry_count: {$row['retry_count']}\n";
    echo "error_message: {$row['error_message']}\n";
    echo "images: {$row['images']}\n";
    echo "created_at: {$row['created_at']}\n";
    echo "submit_at: {$row['submit_at']}\n";
} else {
    echo "任务不存在: $taskId\n";
}
