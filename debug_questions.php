<?php
// 调试脚本：直接查看EduTutorService返回的questions数据
require 'H:/phpstudy_pro/WWW/YiXiaoAi/vendor/autoload.php';
require 'H:/phpstudy_pro/WWW/YiXiaoAi/common/config/bootstrap.php';

$config = require 'H:/phpstudy_pro/WWW/YiXiaoAi/api/config/main.php';
$app = new yii\web\Application($config);

use addons\TutorPro\common\services\EduTutorService;

// 获取测试图片
$webroot = 'H:/phpstudy_pro/WWW/YiXiaoAi/web';
$testImages = glob($webroot . '/uploads/corrected/*.jpg');
if (empty($testImages)) {
    $testImages = glob($webroot . '/uploads/corrected/*.png');
}
if (empty($testImages)) {
    echo "No test images found\n";
    return;
}

$imagePath = $testImages[0];
echo "Using image: " . basename($imagePath) . "\n\n";

$mimeType = mime_content_type($imagePath);
$imageBase64 = 'data:' . $mimeType . ';base64,' . base64_encode(file_get_contents($imagePath));

try {
    $result = EduTutorService::analyzeHomework($imageBase64, 'math', 7, $imagePath);
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    return;
}

$questions = $result['questions'] ?? [];
echo "Questions count: " . count($questions) . "\n\n";

// 显示前10道题的数据
echo "=== First 10 questions ===\n";
foreach (array_slice($questions, 0, 10) as $idx => $q) {
    echo "Question " . ($idx + 1) . ":\n";
    echo "  type: " . ($q['type'] ?? 'N/A') . "\n";
    echo "  type_code: " . ($q['type_code'] ?? 'N/A') . "\n";
    echo "  stem: " . mb_substr($q['stem'] ?? $q['content'] ?? '', 0, 80) . "\n";
    echo "  correct_result: " . ($q['correct_result'] ?? 'N/A') . "\n";
    echo "  is_correct: " . var_export($q['is_correct'] ?? null, true) . "\n";
    echo "  student_answer: " . ($q['student_answer'] ?? 'N/A') . "\n";
    echo "  correct_answer: " . ($q['correct_answer'] ?? 'N/A') . "\n";
    echo "  reason: " . mb_substr($q['reason'] ?? '', 0, 100) . "...\n";
    echo "\n";
}

// 统计
$withAnswer = 0;
$withoutAnswer = 0;
foreach ($questions as $q) {
    if (!empty($q['student_answer']) || !empty($q['correct_answer'])) {
        $withAnswer++;
    } else {
        $withoutAnswer++;
    }
}
echo "With answer: $withAnswer, Without answer: $withoutAnswer\n";
