<?php
/**
 * 处理所有 pending 任务
 */
$pdo = new \PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');

echo "=== 检查待处理任务 ===\n\n";

// 查找所有 pending 和 submitting 状态的任务
$stmt = $pdo->query("SELECT task_id, status FROM rf_addon_tutor_task WHERE status IN ('pending', 'submitting') ORDER BY id DESC LIMIT 10");
$tasks = $stmt->fetchAll(\PDO::FETCH_ASSOC);

if (empty($tasks)) {
    echo "没有找到待处理的任务\n";
} else {
    echo "找到 " . count($tasks) . " 个待处理任务:\n";
    foreach ($tasks as $t) {
        echo "  - {$t['task_id']} ({$t['status']})\n";
    }
    echo "\n";
}

// 重置所有为 pending
echo "重置 submitting 状态为 pending...\n";
$pdo->exec("UPDATE rf_addon_tutor_task SET status = 'pending' WHERE status = 'submitting'");
echo "完成\n\n";

// 处理所有 pending 任务
echo "开始处理...\n";
$output = [];
$returnVar = 0;
exec('php yii tutor-pro/process 2>&1', $output, $returnVar);
echo implode("\n", $output) . "\n";

echo "\n=== 处理后状态 ===\n\n";

// 检查最新任务状态
$stmt = $pdo->query("SELECT task_id, status, 
    CASE WHEN raw_correct IS NOT NULL AND raw_correct != '' THEN 'YES' ELSE 'NO' END as has_raw,
    LENGTH(raw_correct) as raw_len
    FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 5");
$tasks = $stmt->fetchAll(\PDO::FETCH_ASSOC);

echo "最近5条任务:\n";
foreach ($tasks as $t) {
    echo "  {$t['task_id']}: status={$t['status']}, has_raw={$t['has_raw']}, raw_len={$t['raw_len']}\n";
}
