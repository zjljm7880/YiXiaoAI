<?php
// 调试脚本：查看raw_correct数据结构
require 'H:/phpstudy_pro/WWW/YiXiaoAi/vendor/autoload.php';
require 'H:/phpstudy_pro/WWW/YiXiaoAi/common/config/bootstrap.php';

$config = require 'H:/phpstudy_pro/WWW/YiXiaoAi/api/config/main.php';
$app = new yii\web\Application($config);

$db = Yii::$app->db;
$row = $db->createCommand('SELECT raw_correct FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1')->queryOne();

if ($row && !empty($row['raw_correct'])) {
    $data = json_decode($row['raw_correct'], true);
    
    if (isset($data['imageResults'])) {
        echo "Found imageResults\n";
        $imgResult = $data['imageResults'][0];
        if (isset($imgResult['result'])) {
            echo "result items: " . count($imgResult['result']) . "\n";
            
            // 输出第一个item的完整结构
            $firstItem = $imgResult['result'][0];
            echo "\n=== First item structure ===\n";
            foreach ($firstItem as $key => $value) {
                if (is_array($value)) {
                    echo "$key: [array, count=" . count($value) . "]\n";
                    if ($key === 'slot' && count($value) > 0) {
                        echo "  First slot keys: " . implode(', ', array_keys($value[0])) . "\n";
                        echo "  First slot: " . json_encode($value[0], JSON_UNESCAPED_UNICODE) . "\n";
                    } elseif ($key === 'location' || $key === 'questionArea') {
                        echo "  Value: " . json_encode($value, JSON_UNESCAPED_UNICODE) . "\n";
                    }
                } else {
                    echo "$key: $value\n";
                }
            }
        }
    } else {
        echo "Keys in raw_correct: " . implode(', ', array_keys($data)) . "\n";
    }
} else {
    echo "No raw_correct data found\n";
}
