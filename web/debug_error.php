<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    require __DIR__ . '/../vendor/autoload.php';
    require __DIR__ . '/../common/config/bootstrap.php';
    require __DIR__ . '/../frontend/config/bootstrap.php';

    $config = array_merge(
        require __DIR__ . '/../common/config/main.php',
        require __DIR__ . '/../common/config/main-local.php',
        require __DIR__ . '/../frontend/config/main.php',
        require __DIR__ . '/../frontend/config/main-local.php'
    );

    $app = new yii\web\Application($config);

    // 查询最近10个任务
    $rows = $app->db->createCommand('SELECT task_id, user_id, student_name, subject, status, result_status, error_message, created_at, submit_at FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 10')->queryAll();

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
    echo "文件: " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo $e->getTraceAsString();
}
