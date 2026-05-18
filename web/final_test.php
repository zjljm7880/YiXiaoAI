<?php
/**
 * 最终验证测试
 */
require __DIR__ . '/web/index.php';

echo "=== 最终验证测试 ===\n\n";

// 直接测试 chat 方法
try {
    $qianfan = new \addons\TutorPro\common\services\QianfanService();
    
    echo "1. 直接调用 QianfanService::chat...\n";
    $response = $qianfan->chat([
        ['role' => 'user', 'content' => 'Hello'],
    ]);
    echo "成功: $response\n\n";
    
    echo "2. 调用 EduTutorService::qianfanAnalysis...\n";
    $mistakes = [
        ['question' => '1+1=?', 'student_answer' => '3', 'correct_answer' => '2']
    ];
    $result = \addons\TutorPro\common\services\EduTutorService::qianfanAnalysis($mistakes, 'math', 7);
    echo "成功: " . ($result['success'] ? 'YES' : 'NO') . "\n";
    print_r($result);
    
} catch (\Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
