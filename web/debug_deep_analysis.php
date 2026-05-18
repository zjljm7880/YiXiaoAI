<?php
/**
 * 深度分析任务数据
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');

echo "=== 检查 rf_tutor_task 表 ===\n";
$stmt = $pdo->query("DESCRIBE rf_tutor_task");
$fields = $stmt->fetchAll(PDO::FETCH_COLUMN);
echo "字段: " . implode(', ', $fields) . "\n";

echo "\n=== rf_tutor_task 最新数据 ===\n";
$stmt = $pdo->query("
    SELECT task_id, student_name, status, submit_status, result_status,
           LENGTH(images) as images_len,
           LENGTH(results) as results_len,
           LENGTH(standard_result) as standard_len,
           created_at, submit_at
    FROM rf_tutor_task 
    ORDER BY created_at DESC 
    LIMIT 5
");
while ($row = $stmt->fetch()) {
    echo "\n--- task_id: {$row['task_id']} ---\n";
    echo "学生: {$row['student_name']}\n";
    echo "status: {$row['status']} | submit: {$row['submit_status']} | result: {$row['result_status']}\n";
    echo "images: {$row['images_len']} bytes | results: {$row['results_len']} | standard: {$row['standard_len']}\n";
    
    // 解析 images
    $stmt2 = $pdo->query("SELECT images FROM rf_tutor_task WHERE task_id = '{$row['task_id']}'");
    $imgData = $stmt2->fetchColumn();
    $images = json_decode($imgData, true);
    echo "图片数量: " . count($images ?? []) . "\n";
    
    // 解析 results
    $stmt3 = $pdo->query("SELECT results FROM rf_tutor_task WHERE task_id = '{$row['task_id']}'");
    $resultsData = $stmt3->fetchColumn();
    $results = json_decode($resultsData, true);
    if ($results) {
        echo "results.success: " . ($results['success'] ?? 'N/A') . "\n";
        echo "questions count: " . count($results['questions'] ?? []) . "\n";
        
        foreach ($results['questions'] ?? [] as $idx => $q) {
            echo "  " . ($idx+1) . ". slot_id={$q['slot_id']} type={$q['type']} correct={$q['correct']}\n";
            echo "     question: " . mb_substr($q['question'] ?? '', 0, 80) . "\n";
        }
    }
}

echo "\n\n=== rf_addon_tutor_task 最新数据 ===\n";
$stmt = $pdo->query("
    SELECT task_id, student_name, status,
           LENGTH(images) as images_len,
           LENGTH(results) as results_len,
           LENGTH(raw_correct) as raw_len,
           created_at
    FROM rf_addon_tutor_task 
    ORDER BY created_at DESC 
    LIMIT 3
");
while ($row = $stmt->fetch()) {
    echo "\n--- task_id: {$row['task_id']} ---\n";
    echo "学生: {$row['student_name']} | status: {$row['status']}\n";
    echo "images: {$row['images_len']} | results: {$row['results_len']} | raw: {$row['raw_len']}\n";
}
