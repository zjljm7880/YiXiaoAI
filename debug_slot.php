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

// 直接调用批改API获取原始数据
use addons\TutorPro\common\services\EduTutorService;

try {
    // 获取批改结果
    $correctResult = EduTutorService::correctHomeworkBaidu($imageBase64, 'math', 7);
    $questions = $correctResult['questions'] ?? [];

    echo "Correct questions count: " . count($questions) . "\n\n";

    echo "=== First 5 questions raw data ===\n";
    foreach (array_slice($questions, 0, 5) as $i => $q) {
        echo "Q" . ($i+1) . ":\n";
        echo "  - loc_x: " . ($q['loc_x'] ?? 'N/A') . "\n";
        echo "  - loc_y: " . ($q['loc_y'] ?? 'N/A') . "\n";
        echo "  - location: " . json_encode($q['location'] ?? []) . "\n";

        // 检查 slot 数据
        $slot = $q['slot'] ?? [];
        if (!empty($slot)) {
            echo "  - slot[0] keys: " . implode(', ', array_keys($slot[0] ?? [])) . "\n";
            if (isset($slot[0]['location'])) {
                echo "  - slot[0] location: " . json_encode($slot[0]['location']) . "\n";
            }
        }
        echo "\n";
    }
} catch (\Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
