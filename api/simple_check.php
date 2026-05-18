<?php
// 直接连接数据库检查
$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');

$stmt = $pdo->query("SELECT task_id, images, results, raw_result, status FROM rf_addon_tutor_task WHERE task_id = 'task_1776778826_3490'");
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    echo "任务未找到\n";
    exit;
}

echo "Task ID: {$task['task_id']}\n";
echo "Status: {$task['status']}\n";
echo "\nImages: " . ($task['images'] ?: '空') . "\n";

$results = json_decode($task['results'] ?? '{}', true);
echo "\nResults Keys: " . implode(', ', array_keys($results)) . "\n";
echo "corrected_image_url in results: " . ($results['corrected_image_url'] ?? '不存在') . "\n";

$rawResult = json_decode($task['raw_result'] ?? '{}', true);
echo "\nRaw Result Keys: " . implode(', ', array_keys($rawResult)) . "\n";
echo "corrected_image_url in raw_result: " . ($rawResult['corrected_image_url'] ?? '不存在') . "\n";
echo "cut_success: " . ($rawResult['cut_success'] ?? '不存在') . "\n";
echo "correct_success: " . ($rawResult['correct_success'] ?? '不存在') . "\n";
