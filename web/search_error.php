<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$dsn = 'mysql:host=localhost;dbname=yixiaoai;charset=utf8mb4';
$user = 'root';
$pass = '402203';

try {
    $pdo = new PDO($dsn, $user, $pass);
    
    // 搜索包含 image format 的错误
    $stmt = $pdo->query("SELECT task_id, user_id, student_name, subject, status, result_status, error_message, created_at FROM rf_addon_tutor_task WHERE error_message LIKE '%image format%' OR error_message LIKE '%format error%' ORDER BY id DESC LIMIT 10");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "=== 包含 'image format' 错误的记录 ===\n";
    if (count($rows) > 0) {
        foreach ($rows as $row) {
            echo "任务: {$row['task_id']}, 学生: {$row['student_name']}\n";
            echo "错误: {$row['error_message']}\n";
            echo "状态: {$row['status']}, result_status: {$row['result_status']}\n";
            echo "\n";
        }
    } else {
        echo "没有找到包含 'image format' 的错误记录\n\n";
    }
    
    // 搜索最近20个任务的错误消息
    echo "=== 最近20个任务的错误消息 ===\n";
    $stmt2 = $pdo->query("SELECT task_id, user_id, student_name, error_message, status, result_status FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 20");
    $rows2 = $stmt2->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows2 as $row) {
        if ($row['error_message']) {
            echo "任务 {$row['task_id']}: {$row['error_message']}\n";
        }
    }
    
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
