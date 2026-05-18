<?php
/**
 * 显示指定任务的详细信息
 */
try {
    $pdo = new PDO(
        "mysql:host=127.0.0.1;port=3306;dbname=yixiaoai;charset=utf8mb4",
        "yixiao",
        "402203"
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("DB连接失败: " . $e->getMessage());
}

$taskId = $_GET['task_id'] ?? 'task_1745722989_4787';

$stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_task WHERE task_id = :tid");
$stmt->execute([':tid' => $taskId]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    echo "任务不存在: $taskId\n";
    exit;
}

echo "=== 任务详情 ===\n";
echo "Task ID: {$task['task_id']}\n";
echo "创建时间: {$task['created_at']}\n";
echo "图片路径: {$task['image_urls']}\n";
echo "批改图片: {$task['corrected_image_url']}\n";
echo "Status: {$task['status']}\n";
echo "Submit Status: {$task['submit_status']}\n";
echo "Result Status: {$task['result_status']}\n";
echo "Submit Error: {$task['submit_error']}\n";
echo "Result Error: {$task['result_error']}\n";

// 检查图片是否存在
$basePath = 'H:/phpstudy_pro/WWW/';
$imgPath = $basePath . ltrim($task['image_urls'], '/');
echo "\n图片完整路径: $imgPath\n";
echo "图片存在: " . (file_exists($imgPath) ? '是' : '否') . "\n";

// 列出 uploads 目录中最近的 10 个文件
echo "\n=== uploads 目录中最新的10个原图 ===\n";
$files = glob('H:/phpstudy_pro/WWW/uploads/correction_*.jpg');
$files = array_merge($files, glob('H:/phpstudy_pro/WWW/uploads/correction_*.jpeg'));
usort($files, function($a, $b) { return filemtime($b) - filemtime($a); });
$latest = array_slice($files, 0, 10);
foreach ($latest as $f) {
    echo basename($f) . " (" . date('Y-m-d H:i:s', filemtime($f)) . ")\n";
}
