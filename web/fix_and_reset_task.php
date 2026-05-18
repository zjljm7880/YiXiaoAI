<?php
/**
 * 修复并重置任务
 * 访问方式：http://yixiaoai/fix_and_reset_task.php?task_id=task_1777510630_8419
 */

// 1. 检查 ProcessCorrectionJob.php 语法
$file = __DIR__ . '/../addons/TutorPro/common/jobs/ProcessCorrectionJob.php';
$output = [];
$ret = 0;
exec('php -l ' . escapeshellarg($file), $output, $ret);

echo "<h2>PHP 语法检查</h2>";
echo "<pre>" . implode("\n", $output) . "</pre>";

if ($ret !== 0) {
    echo '<p style="color:red">❌ ProcessCorrectionJob.php 存在语法错误，请先修复</p>';
    echo "<p>错误信息：<br>";
    echo implode("<br>", array_slice($output, 1));
    echo "</p>";
    exit;
}

echo '<p style="color:green">✅ ProcessCorrectionJob.php 语法检查通过</p>';

// 2. 重置任务
$taskId = $_GET['task_id'] ?? 'task_1777510630_8419';
$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$stmt = $pdo->prepare('SELECT * FROM rf_addon_tutor_task WHERE task_id = ?');
$stmt->execute([$taskId]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    die("<h2 style='color:red'>任务不存在: {$taskId}</h2>");
}

echo "<h2>任务状态（重置前）</h2>";
echo "状态: {$task['status']}<br>";
echo "重试次数: {$task['retry_count']}<br>";

// 重置任务
$pdo->prepare("UPDATE rf_addon_tutor_task SET status='pending', result_status='pending', submit_status='pending', retry_count=0, error_msg=NULL, updated_at=UNIX_TIMESTAMP() WHERE task_id=?")
    ->execute([$taskId]);

echo "<h2 style='color:green'>✅ 任务已重置为 pending 状态</h2>";

// 3. 提供手动执行命令
echo "<h2>下一步操作</h2>";
echo "<p>请在命令行中执行以下命令来手动处理任务：</p>";
echo "<pre style='background:#f5f5f5; padding:10px;'>cd " . __DIR__ . "\nphp yii tutor-pro/execute {$taskId} 1</pre>";

echo "<hr>";
echo "<p><a href='?task_id={$taskId}&action=run' style='padding:10px 20px; background:green; color:white; text-decoration:none;'>点击这里自动执行任务</a> (实验性)</p>";

// 4. 实验性：直接执行任务
if (isset($_GET['action']) && $_GET['action'] === 'run') {
    echo "<h2>执行任务中...</h2>";
    
    // 加载 Yii2 应用
    require_once __DIR__ . '/index.php';
    
    // 创建 Job 实例并执行
    $job = new \addons\TutorPro\common\jobs\ProcessCorrectionJob();
    $job->taskId = $taskId;
    
    try {
        $job->executeDirectly();
        echo '<p style="color:green">✅ 任务执行完成</p>';
    } catch (\Exception $e) {
        echo '<p style="color:red">❌ 任务执行失败: ' . $e->getMessage() . '</p>';
        echo "<pre>" . $e->getTraceAsString() . "</pre>";
    }
}
