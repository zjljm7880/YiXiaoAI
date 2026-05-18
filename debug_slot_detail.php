<?php
require __DIR__ . '/YiXiaoAi/vendor/autoload.php';

$db = Yii::$app->db;
$webroot = 'H:/phpstudy_pro/WWW/YiXiaoAi/web';
$testImages = glob($webroot . '/uploads/corrected/*.jpg');
if (empty($testImages)) {
    echo "No test images found\n";
    exit;
}

$imagePath = $testImages[0];
echo "Using image: " . basename($imagePath) . "\n\n";

$mimeType = mime_content_type($imagePath);
$imageBase64 = 'data:' . $mimeType . ';base64,' . base64_encode(file_get_contents($imagePath));

use addons\TutorPro\common\services\EduTutorService;

try {
    // 直接调用批改API获取原始数据
    $correctResult = EduTutorService::correctHomeworkBaidu($imageBase64, 'math', 7);
    $questions = $correctResult['questions'] ?? [];

    echo "Correct questions count: " . count($questions) . "\n\n";

    echo "=== First 3 questions full data ===\n";
    foreach (array_slice($questions, 0, 3) as $i => $q) {
        echo "Q" . ($i+1) . ":\n";
        echo "  Keys: " . implode(', ', array_keys($q)) . "\n";

        // 输出 content 和 question
        echo "  content: " . json_encode($q['content'] ?? '') . "\n";
        echo "  question: " . json_encode($q['question'] ?? '') . "\n";

        // 输出 slot 数据
        $slot = $q['slot'] ?? [];
        if (!empty($slot) && isset($slot[0])) {
            echo "  slot[0] keys: " . implode(', ', array_keys($slot[0])) . "\n";
            echo "  slot[0] question: " . json_encode($slot[0]['question'] ?? '') . "\n";
            echo "  slot[0] content: " . json_encode($slot[0]['content'] ?? '') . "\n";
        }
        echo "\n";
    }
} catch (\Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
