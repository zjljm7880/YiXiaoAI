<?php
/**
 * 简单的任务处理脚本
 */
$pdo = new \PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');

// 查找 submitting 状态的任务
$stmt = $pdo->query("SELECT task_id FROM rf_addon_tutor_task WHERE status = 'submitting' ORDER BY id LIMIT 1");
$task = $stmt->fetch(\PDO::FETCH_ASSOC);

if (!$task) {
    echo "没有找到 submitting 状态的任务\n";
    exit(0);
}

$taskId = $task['task_id'];
echo "找到任务: {$taskId}\n";

// 重置为 pending
$pdo->exec("UPDATE rf_addon_tutor_task SET status = 'pending' WHERE task_id = '" . addslashes($taskId) . "'");
echo "已重置状态为 pending\n";

// 使用命令行处理
$output = [];
$returnVar = 0;
exec('php yii tutor-pro/process ' . escapeshellarg($taskId) . ' 2>&1', $output, $returnVar);
echo implode("\n", $output) . "\n";

if ($returnVar === 0) {
    echo "处理成功\n";
} else {
    echo "处理失败，返回码: $returnVar\n";
}

// 检查最终状态
$stmt = $pdo->query("SELECT status, raw_correct IS NOT NULL as has_raw FROM rf_addon_tutor_task WHERE task_id = '" . addslashes($taskId) . "'");
$final = $stmt->fetch(\PDO::FETCH_ASSOC);
echo "最终状态: {$final['status']}, 有raw数据: " . ($final['has_raw'] ? 'YES' : 'NO') . "\n";
