<?php
/**
 * 调试脚本：从数据库读取raw_correct并分析reason字段
 */

// 简单的数据库连接
$dbHost = '127.0.0.1';
$dbName = 'yixiaoai';
$dbUser = 'root';
$dbPass = '402203';

try {
    $pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

$stmt = $pdo->query('SELECT raw_correct FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1');
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row || empty($row['raw_correct'])) {
    echo "No raw_correct data found\n";
    exit;
}

$data = json_decode($row['raw_correct'], true);
if (!$data) {
    echo "JSON decode failed\n";
    exit;
}

// 分析imageResults
if (isset($data['imageResults'])) {
    echo "Found imageResults\n";
    $imgResult = $data['imageResults'][0];
    echo "First result keys: " . implode(', ', array_keys($imgResult)) . "\n\n";
    
    if (isset($imgResult['result'])) {
        $items = $imgResult['result'];
        echo "Items count: " . count($items) . "\n\n";
        
        // 输出前3个item
        foreach (array_slice($items, 0, 3) as $idx => $item) {
            echo "=== Item $idx ===\n";
            echo "Keys: " . implode(', ', array_keys($item)) . "\n";
            echo "correctResult: " . ($item['correctResult'] ?? 'N/A') . "\n";
            echo "type: " . ($item['type'] ?? 'N/A') . "\n";
            echo "question: " . mb_substr($item['question'] ?? 'N/A', 0, 100) . "\n";
            echo "reason: " . mb_substr($item['reason'] ?? 'N/A', 0, 800) . "\n\n";
            
            if (isset($item['slot']) && count($item['slot']) > 0) {
                echo "Slots found (count: " . count($item['slot']) . ")\n";
                foreach (array_slice($item['slot'], 0, 2) as $sidx => $slot) {
                    echo "  Slot $sidx keys: " . implode(', ', array_keys($slot)) . "\n";
                    echo "  Slot correctResult: " . ($slot['correctResult'] ?? 'N/A') . "\n";
                    echo "  Slot studentAnswer: " . ($slot['studentAnswer'] ?? 'N/A') . "\n";
                    echo "  Slot correctAnswer: " . ($slot['correctAnswer'] ?? 'N/A') . "\n";
                    echo "  Slot reason: " . mb_substr($slot['reason'] ?? 'N/A', 0, 500) . "\n\n";
                }
            }
        }
    }
} else {
    echo "No imageResults found\n";
    echo "Keys: " . implode(', ', array_keys($data)) . "\n";
}
