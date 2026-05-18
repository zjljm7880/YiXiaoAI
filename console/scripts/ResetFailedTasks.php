<?php
/**
 * 重置失败任务脚本
 * 用法: php ResetFailedTasks.php
 * 或直接: cd 项目根目录 && php yii tutor-pro/reset-failed (如果实现了对应命令)
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../common/config/bootstrap.php';

// 使用 console 配置，而非 api/web 配置
$config = require __DIR__ . '/../../console/config/main.php';
// 合并 main-local 如果存在
$localConfig = __DIR__ . '/../../console/config/main-local.php';
if (file_exists($localConfig)) {
    $config = yii\helpers\ArrayHelper::merge($config, require $localConfig);
}

$application = new yii\console\Application($config);

$pdo = Yii::$app->db->pdo;

// 查询失败任务
$stmt = $pdo->query("SELECT task_id, retry_count FROM rf_addon_tutor_task
    WHERE (result_status = 'failed' OR submit_status = 'failed')
    AND submit_status != 'completed'");
$failedTasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "找到 " . count($failedTasks) . " 个失败任务\n\n";

foreach ($failedTasks as $task) {
    $taskId = $task['task_id'];
    $retryCount = $task['retry_count'] ?? 0;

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

    // 重新入队
    $job = new \addons\TutorPro\common\jobs\ProcessCorrectionJob(['taskId' => $taskId]);
    Yii::$app->queue->push($job);

    echo "已重置并重新入队: {$taskId} (重试第{$newRetryCount}次)\n";
}

echo "\n完成！共重置 " . count($failedTasks) . " 个任务\n";
