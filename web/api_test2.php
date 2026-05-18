<?php
/**
 * 简单测试 API 端点
 */
require __DIR__ . '/index.php';

header('Content-Type: text/plain; charset=utf-8');

echo "=== 测试 API 端点 ===\n\n";

// 1. 测试 QianfanService
echo "1. 测试 QianfanService:\n";
try {
    $qianfan = new \addons\TutorPro\common\services\QianfanService();
    $resp = $qianfan->chat([['role' => 'user', 'content' => 'Hi']]);
    echo "成功: $resp\n\n";
} catch (\Exception $e) {
    echo "失败: " . $e->getMessage() . "\n\n";
}

// 2. 测试 EduTutorService::qianfanAnalysis
echo "2. 测试 EduTutorService::qianfanAnalysis:\n";
try {
    $result = \addons\TutorPro\common\services\EduTutorService::qianfanAnalysis([
        ['question' => '1+1=?', 'student_answer' => '3', 'correct_answer' => '2']
    ], 'math', 7);
    echo "成功: " . ($result['success'] ? 'YES' : 'NO') . "\n";
    if (isset($result['error'])) {
        echo "错误: " . $result['error'] . "\n";
    }
} catch (\Exception $e) {
    echo "异常: " . $e->getMessage() . "\n";
}
