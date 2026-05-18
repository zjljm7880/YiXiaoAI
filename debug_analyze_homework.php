<?php
/**
 * 综合分析调试脚本
 * 直接调用 analyzeHomework 并输出详细日志
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/yii.php';

use app\addons\TutorPro\common\services\EduTutorService;

// 获取第一个任务的图片
$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
$stmt = $pdo->query('SELECT * FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1');
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    echo "No task found\n";
    exit(1);
}

echo "=== Task Info ===\n";
echo "ID: {$task['id']}\n";
echo "Task ID: {$task['task_id']}\n";
echo "Images: {$task['images']}\n\n";

$images = json_decode($task['images'] ?? '[]', true);
if (empty($images)) {
    echo "No images found\n";
    exit(1);
}

$imageUrl = $images[0];

// 如果是相对路径，转换为完整 URL
if (!strpos($imageUrl, 'http') === 0) {
    $imageUrl = 'http://yixiaoai/' . ltrim($imageUrl, '/');
}

echo "Image URL: $imageUrl\n\n";

// 测试 analyzeHomework
echo "=== Testing analyzeHomework ===\n";
try {
    $startTime = microtime(true);
    $result = EduTutorService::analyzeHomework($imageUrl, 'math', 7);
    $elapsed = round(microtime(true) - $startTime, 2);
    
    echo "Elapsed: {$elapsed}s\n";
    echo "success: " . ($result['success'] ? 'true' : 'false') . "\n";
    echo "paper_cut_success: " . ($result['paper_cut_success'] ? 'true' : 'false') . "\n";
    echo "doc_analysis_success: " . ($result['doc_analysis_success'] ? 'true' : 'false') . "\n";
    echo "correct_success: " . ($result['correct_success'] ? 'true' : 'false') . "\n";
    echo "qianfan_success: " . ($result['qianfan_success'] ? 'true' : 'false') . "\n";
    echo "all_api_failed: " . ($result['all_api_failed'] ? 'true' : 'false') . "\n";
    
    echo "\nQuestions count: " . count($result['questions']) . "\n";
    echo "Summary: " . json_encode($result['summary'], JSON_UNESCAPED_UNICODE) . "\n";
    
    echo "\nraw_paper_cut: " . ($result['raw_paper_cut'] ? 'EXISTS' : 'NULL') . "\n";
    echo "raw_doc_analysis: " . ($result['raw_doc_analysis'] ? 'EXISTS' : 'NULL') . "\n";
    echo "raw_correct: " . ($result['raw_correct'] ? 'EXISTS' : 'NULL') . "\n";
    
    // 如果原始数据存在，显示部分内容
    if ($result['raw_paper_cut']) {
        echo "\n=== raw_paper_cut keys ===\n";
        echo implode(', ', array_keys($result['raw_paper_cut'])) . "\n";
    }
    if ($result['raw_doc_analysis']) {
        echo "\n=== raw_doc_analysis keys ===\n";
        echo implode(', ', array_keys($result['raw_doc_analysis'])) . "\n";
    }
    if ($result['raw_correct']) {
        echo "\n=== raw_correct keys ===\n";
        echo implode(', ', array_keys($result['raw_correct'])) . "\n";
    }
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
}

// 测试单独调用每个 API
echo "\n\n=== Testing individual APIs ===\n";

// Test 1: paperCutAnalyze
echo "\n--- Test 1: paperCutAnalyze ---\n";
try {
    $startTime = microtime(true);
    $result1 = EduTutorService::paperCutAnalyze($imageUrl);
    $elapsed = round(microtime(true) - $startTime, 2);
    echo "Elapsed: {$elapsed}s\n";
    echo "success: " . ($result1['success'] ?? 'N/A') . "\n";
    echo "questions count: " . count($result1['questions'] ?? []) . "\n";
    echo "raw_response: " . ($result1['raw_response'] ? 'EXISTS' : 'NULL') . "\n";
    if ($result1['raw_response']) {
        echo "raw keys: " . implode(', ', array_keys($result1['raw_response'])) . "\n";
    }
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

// Test 2: docAnalysis
echo "\n--- Test 2: docAnalysis ---\n";
try {
    $startTime = microtime(true);
    $result2 = EduTutorService::docAnalysis($imageUrl);
    $elapsed = round(microtime(true) - $startTime, 2);
    echo "Elapsed: {$elapsed}s\n";
    echo "success: " . ($result2['success'] ?? 'N/A') . "\n";
    echo "all_lines count: " . count($result2['all_lines'] ?? []) . "\n";
    echo "raw_response: " . ($result2['raw_response'] ? 'EXISTS' : 'NULL') . "\n";
    if ($result2['raw_response']) {
        echo "raw keys: " . implode(', ', array_keys($result2['raw_response'])) . "\n";
    }
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

// Test 3: correctHomework
echo "\n--- Test 3: correctHomework ---\n";
try {
    $startTime = microtime(true);
    $result3 = EduTutorService::correctHomework($imageUrl, 'math', 7);
    $elapsed = round(microtime(true) - $startTime, 2);
    echo "Elapsed: {$elapsed}s\n";
    echo "success: " . ($result3['success'] ?? 'N/A') . "\n";
    echo "questions count: " . count($result3['questions'] ?? []) . "\n";
    echo "raw_response: " . ($result3['raw_response'] ? 'EXISTS' : 'NULL') . "\n";
    if ($result3['raw_response']) {
        echo "raw keys: " . implode(', ', array_keys($result3['raw_response'])) . "\n";
    }
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
