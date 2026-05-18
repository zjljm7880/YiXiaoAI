<?php
// 快速检查队列状态
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../common/config/bootstrap.php';
$config = require __DIR__ . '/api/config/main.php';
new yii\web\Application($config);

$pdo = Yii::$app->db->pdo;

// 检查队列配置
echo "=== 队列配置 ===\n";
$queueConfig = Yii::$app->params['queue'] ?? [];
echo "Queue config: " . json_encode($queueConfig, JSON_UNESCAPED_UNICODE) . "\n\n";

// 检查最新任务状态
echo "=== 最新5个任务 ===\n";
$stmt = $pdo->query("SELECT task_id, status, submit_status, result_status, 
    DATE_FORMAT(created_at, '%Y-%m-%d %H:%i') as created,
    DATE_FORMAT(completed_at, '%Y-%m-%d %H:%i') as completed
    FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 5");
while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
    echo implode(" | ", $row) . "\n";
}

// 检查有多少 pending 任务
echo "\n=== 待处理任务 ===\n";
$stmt = $pdo->query("SELECT COUNT(*) FROM rf_addon_tutor_task WHERE status='pending' OR submit_status='pending'");
echo "待提交: " . $stmt->fetchColumn() . "\n";

$stmt = $pdo->query("SELECT COUNT(*) FROM rf_addon_tutor_task WHERE status='processing'");
echo "处理中: " . $stmt->fetchColumn() . "\n";

// 检查是否有完成但没有结果数据的任务
echo "\n=== 可能的问题任务 ===\n";
$stmt = $pdo->query("SELECT task_id, status, result_status, submit_error, result_error 
    FROM rf_addon_tutor_task 
    WHERE (status='completed' OR result_status='success') 
    AND (submit_error IS NOT NULL OR result_error IS NOT NULL)
    LIMIT 5");
while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
    echo implode(" | ", $row) . "\n";
}
