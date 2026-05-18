<?php
/**
 * 命令行修复脚本 - 重置任务并手动执行
 * 
 * 使用方法：
 * cd H:/phpstudy_pro/WWW/YiXiaoAi
 * php fix_task_cli.php task_1777510630_8419
 */

if (PHP_SAPI !== 'cli') {
    die("此脚本只能在命令行中运行\n");
}

$taskId = $argv[1] ?? 'task_1777510630_8419';

echo "=== 修复任务：{$taskId} ===\n\n";

// 1. 检查任务状态
$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$stmt = $pdo->prepare('SELECT * FROM rf_addon_tutor_task WHERE task_id = ?');
$stmt->execute([$taskId]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    die("❌ 任务不存在: {$taskId}\n");
}

echo "当前状态：\n";
echo "  - status: {$task['status']}\n";
echo "  - result_status: {$task['result_status']}\n";
echo "  - retry_count: {$task['retry_count']}\n\n";

// 2. 重置任务状态
echo "正在重置任务状态...\n";
$pdo->prepare("UPDATE rf_addon_tutor_task SET status='pending', result_status='pending', submit_status='pending', retry_count=0, error_msg=NULL, updated_at=UNIX_TIMESTAMP() WHERE task_id=?")
    ->execute([$taskId]);
echo "✅ 任务已重置为 pending 状态\n\n";

// 3. 检查图片是否存在
$images = json_decode($task['images'] ?? '[]', true);
$webroot = 'H:/phpstudy_pro/WWW/YiXiaoAi/web';

echo "检查图片文件：\n";
foreach ($images as $img) {
    $fullPath = $webroot . '/' . ltrim($img, '/');
    if (file_exists($fullPath)) {
        echo "  ✅ {$img} (" . round(filesize($fullPath)/1024, 2) . " KB)\n";
    } else {
        echo "  ❌ {$img} (文件不存在)\n";
    }
}
echo "\n";

// 4. 手动执行任务
echo "正在执行任务...\n";
echo "提示：请确保已修复 ProcessCorrectionJob.php 中的 callPaddleVL() 方法\n";
echo "如果 callPaddleVL() 还在使用 http://yixiaoai/ URL，任务会继续卡住\n\n";

// 加载 Yii2 应用
require_once __DIR__ . '/web/index.php';

$job = new \addons\TutorPro\common\jobs\ProcessCorrectionJob();
$job->taskId = $taskId;

try {
    echo "开始执行任务...\n";
    $job->executeDirectly();
    echo "✅ 任务执行完成\n";
    
    // 检查最终结果
    $stmt->execute([$taskId]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo "\n最终状态：\n";
    echo "  - status: {$task['status']}\n";
    echo "  - result_status: {$task['result_status']}\n";
    echo "  - raw_correct: " . (empty($task['raw_correct']) ? 'EMPTY' : strlen($task['raw_correct']) . ' bytes') . "\n";
    echo "  - raw_paper_cut: " . (empty($task['raw_paper_cut']) ? 'EMPTY' : strlen($task['raw_paper_cut']) . ' bytes') . "\n";
    echo "  - results: " . (empty($task['results']) ? 'EMPTY' : strlen($task['results']) . ' bytes') . "\n";
    
} catch (\Exception $e) {
    echo "❌ 任务执行失败: " . $e->getMessage() . "\n";
    echo "错误跟踪：\n";
    echo $e->getTraceAsString() . "\n";
}
