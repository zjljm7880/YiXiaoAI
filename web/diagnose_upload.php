<?php
/**
 * 诊断：为什么页面上传没反应？
 * 访问：http://yixiaoai/diagnose_upload.php
 */

// 1. 检查最新的任务
$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "<h2>🔍 诊断：页面上传无响应</h2>";

// 2. 检查队列配置
echo "<h3>1. 队列配置检查</h3>";
$queueFile = __DIR__ . '/config/queue.php';
if (file_exists($queueFile)) {
    echo "✅ 队列配置文件存在：{$queueFile}<br>";
    $queueConfig = include $queueFile;
    echo "队列驱动：" . ($queueConfig['class'] ?? '未知') . "<br>";
} else {
    echo "❌ 队列配置文件不存在<br>";
}

// 3. 检查是否有正在运行的队列 worker 进程
echo "<h3>2. 队列 Worker 进程检查</h3>";
if (function_exists('exec')) {
    $workers = [];
    exec('tasklist /FI "IMAGENAME eq php.exe" 2>&1', $workers);
    $hasWorker = false;
    foreach ($workers as $line) {
        if (stripos($line, 'php.exe') !== false) {
            echo $line . "<br>";
            $hasWorker = true;
        }
    }
    if (!$hasWorker) {
        echo "❌ <strong>没有运行中的 PHP 进程（队列 worker 未启动）</strong><br>";
    }
} else {
    echo "无法检查进程（exec 被禁用）<br>";
}

// 4. 检查最近的 pending 任务
echo "<h3>3. 最近的任务（最多10个）</h3>";
$stmt = $pdo->query('SELECT task_id, status, result_status, retry_count, created_at, updated_at FROM rf_addon_tutor_task ORDER BY created_at DESC LIMIT 10');
$tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($tasks)) {
    echo "没有任务记录<br>";
} else {
    echo "<table border='1' cellpadding='5' cellspacing='0'>";
    echo "<tr><th>Task ID</th><th>Status</th><th>Result</th><th>Retry</th><th>Created</th></tr>";
    foreach ($tasks as $task) {
        $statusColor = $task['status'] === 'pending' ? 'orange' : ($task['status'] === 'completed' ? 'green' : 'black');
        echo "<tr>";
        echo "<td>{$task['task_id']}</td>";
        echo "<td style='color:{$statusColor}'><strong>{$task['status']}</strong></td>";
        echo "<td>{$task['result_status']}</td>";
        echo "<td>{$task['retry_count']}</td>";
        echo "<td>{$task['created_at']}</td>";
        echo "</tr>";
    }
    echo "</table>";
}

// 5. 提供解决方案
echo "<h3>4. 解决方案</h3>";
echo "<p><strong>问题原因</strong>：页面上传的任务被推送到队列，但队列 worker 没有运行，所以任务一直卡在 pending 状态。</p>";
echo "<p><strong>解决方法</strong>：启动队列 worker</p>";
echo "<pre style='background:#f5f5f5; padding:10px;'>";
echo "cd H:/phpstudy_pro/WWW/YiXiaoAi\n";
echo "php yii queue/listen   # 持续监听队列（推荐）\n";
echo "# 或者\n";
echo "php yii queue/run      # 执行一次就退出\n";
echo "</pre>";

echo "<hr>";
echo "<p><strong>临时方案</strong>：如果不想启动队列 worker，可以修改上传逻辑，改为同步执行（不推荐，会导致页面超时）</p>";
