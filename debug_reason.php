<?php
// 调试脚本：分析raw_correct中的reason字段
require 'H:/phpstudy_pro/WWW/YiXiaoAi/vendor/autoload.php';
require 'H:/phpstudy_pro/WWW/YiXiaoAi/common/config/bootstrap.php';

$config = require 'H:/phpstudy_pro/WWW/YiXiaoAi/api/config/main.php';
$app = new yii\web\Application($config);

$db = Yii::$app->db;
$row = $db->createCommand('SELECT raw_correct FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1')->queryOne();

if ($row && !empty($row['raw_correct'])) {
    $data = json_decode($row['raw_correct'], true);
    
    if (isset($data['imageResults'])) {
        $imgResult = $data['imageResults'][0];
        if (isset($imgResult['result'])) {
            // 输出前5个item的完整结构
            foreach (array_slice($imgResult['result'], 0, 5) as $idx => $item) {
                echo "=== Item $idx ===\n";
                echo "Keys: " . implode(', ', array_keys($item)) . "\n";
                echo "correctResult: " . ($item['correctResult'] ?? 'N/A') . "\n";
                echo "question: " . ($item['question'] ?? 'N/A') . "\n";
                echo "reason: " . ($item['reason'] ?? 'N/A') . "\n";
                
                if (isset($item['slot']) && count($item['slot']) > 0) {
                    echo "Slots count: " . count($item['slot']) . "\n";
                    // 输出第一个slot
                    $slot = $item['slot'][0];
                    echo "  Slot keys: " . implode(', ', array_keys($slot)) . "\n";
                    echo "  Slot correctResult: " . ($slot['correctResult'] ?? 'N/A') . "\n";
                    echo "  Slot reason: " . ($slot['reason'] ?? 'N/A') . "\n";
                    echo "  Slot studentAnswer: " . ($slot['studentAnswer'] ?? 'N/A') . "\n";
                    echo "  Slot correctAnswer: " . ($slot['correctAnswer'] ?? 'N/A') . "\n";
                }
                echo "\n";
            }
        }
    } else {
        echo "Keys: " . implode(', ', array_keys($data)) . "\n";
    }
} else {
    echo "No data found\n";
}
