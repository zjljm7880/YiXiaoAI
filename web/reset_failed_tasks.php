<?php
/**
 * 重置失败任务脚本
 * 访问: http://yixiaoai/reset_failed_tasks.php
 */
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../common/config/bootstrap.php';

$config = require __DIR__ . '/../api/config/main.php';
new yii\web\Application($config);

$pdo = Yii::$app->db->pdo;

// 查询失败任务（排除已完成的）
$stmt = $pdo->query("SELECT task_id, retry_count, submit_error, result_error 
    FROM rf_addon_tutor_task 
    WHERE (result_status = 'failed' OR submit_status = 'failed') 
    AND (submit_status != 'completed' OR submit_status IS NULL)
    ORDER BY created_at DESC");
$failedTasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "<pre>";
echo "=== 重置失败任务 ===\n\n";
echo "找到 " . count($failedTasks) . " 个失败任务\n\n";

$resetCount = 0;
$queueCount = 0;

foreach ($failedTasks as $task) {
    $taskId = $task['task_id'];
    $retryCount = $task['retry_count'] ?? 0;
    $reason = $task['result_error'] ?: $task['submit_error'] ?: '未知';
    
    // 限制重试次数，避免无限循环
    if ($retryCount >= 10) {
        echo "跳过 (已达最大重试): {$taskId} (重试{$retryCount}次)\n";
        continue;
    }
    
    // 重置状态
    $newRetryCount = $retryCount + 1;
    $stmt = $pdo->prepare("UPDATE rf_addon_tutor_task SET 
        submit_status = 'pending', 
        submit_error = NULL, 
        result_status = 'pending', 
        result_error = NULL, 
        retry_count = ? 
        WHERE task_id = ?");
    $stmt->execute([$newRetryCount, $taskId]);
    $resetCount++;
    
    // 重新入队
    try {
        $job = new \addons\TutorPro\common\jobs\ProcessCorrectionJob(['taskId' => $taskId]);
        Yii::$app->queue->push($job);
        $queueCount++;
        echo "✓ 已重置并入队: {$taskId} (重试{$newRetryCount}次, 原因: {$reason})\n";
    } catch (\Exception $e) {
        echo "✗ 入队失败: {$taskId} - " . $e->getMessage() . "\n";
    }
}

echo "\n完成！共重置 {$resetCount} 个任务，入队 {$queueCount} 个\n";
echo "</pre>";
echo "<p><a href='debug_correction.php'>返回监控页面</a></p>";
