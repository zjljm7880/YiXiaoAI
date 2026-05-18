<?php
/**
 * 纯 SQL 重置任务 - 不依赖 Yii2
 * 用法：php reset_task_simple.php task_1777510630_8419
 */

if (PHP_SAPI !== 'cli') {
    die("请在命令行中运行此脚本\n");
}

$taskId = $argv[1] ?? '';
if (empty($taskId)) {
    die("用法：php reset_task_simple.php <task_id>\n");
}

echo "=== 重置任务：{$taskId} ===\n\n";

// 连接数据库
try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "✅ 数据库连接成功\n";
} catch (Exception $e) {
    die("❌ 数据库连接失败: " . $e->getMessage() . "\n");
}

// 检查任务是否存在
$stmt = $pdo->prepare('SELECT task_id, status, result_status, retry_count FROM rf_addon_tutor_task WHERE task_id = ?');
$stmt->execute([$taskId]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    die("❌ 任务不存在: {$taskId}\n");
}

echo "当前状态：\n";
echo "  - status: {$task['status']}\n";
echo "  - result_status: {$task['result_status']}\n";
echo "  - retry_count: {$task['retry_count']}\n\n";

// 重置任务
echo "正在重置任务...\n";
try {
    $sql = "UPDATE rf_addon_tutor_task SET 
            status = 'pending', 
            result_status = 'pending', 
            submit_status = 'pending', 
            retry_count = 0, 
            error_msg = NULL, 
            updated_at = UNIX_TIMESTAMP() 
            WHERE task_id = ?";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$taskId]);
    
    $affectedRows = $stmt->rowCount();
    echo "✅ 任务已重置 (影响行数: {$affectedRows})\n\n";
    
    // 验证重置结果
    $stmt = $pdo->prepare('SELECT status, result_status, submit_status, retry_count FROM rf_addon_tutor_task WHERE task_id = ?');
    $stmt->execute([$taskId]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo "重置后状态：\n";
    echo "  - status: {$task['status']}\n";
    echo "  - result_status: {$task['result_status']}\n";
    echo "  - submit_status: {$task['submit_status']}\n";
    echo "  - retry_count: {$task['retry_count']}\n";
    
} catch (Exception $e) {
    die("❌ 重置失败: " . $e->getMessage() . "\n");
}

echo "\n=== 下一步 ===\n";
echo "请运行以下命令手动处理任务：\n";
echo "cd H:/phpstudy_pro/WWW/YiXiaoAi\n";
echo "php yii tutor-pro/execute {$taskId} 1\n";
