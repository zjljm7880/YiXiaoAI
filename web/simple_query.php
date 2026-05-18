<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$dsn = 'mysql:host=localhost;dbname=yixiaoai;charset=utf8mb4';
$user = 'root';
$pass = '402203';

try {
    $pdo = new PDO($dsn, $user, $pass);
    $stmt = $pdo->query('SELECT task_id, user_id, student_name, subject, status, result_status, error_message, created_at FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 10');
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "=== 最近10个任务 ===\n\n";
    foreach ($rows as $row) {
        echo "=== 任务 {$row['task_id']} ===\n";
        echo "学生: {$row['student_name']}, 科目: {$row['subject']}\n";
        echo "状态: {$row['status']}, result_status: " . ($row['result_status'] ?: 'NULL') . "\n";
        echo "错误: " . ($row['error_message'] ?: '无') . "\n";
        echo "创建时间: {$row['created_at']}\n";
        echo "\n";
    }
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
