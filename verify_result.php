<?php
/**
 * 测试 task 160 的 getResultData() 输出
 * 需要引导 Yii2 应用以访问 DB 等组件
 */

// 找到 Yii2 的入口文件
$yii = '/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/vendor/yiisoft/yii2/Yii.php';
$config = '/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/common/config/main.php';

if (!file_exists($yii)) {
    echo "Yii.php not found\n";
    exit(1);
}

require $yii;

// 手动加载配置并创建应用
$configArr = require $config;
// 简化：直接用 Task 模型连接 DB

// 直接 PDO 连接（更简单）
$pdo = new PDO("mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4", "root", "root");

// 读 Task 记录和 standard_result
$stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_task WHERE id = ? OR task_id = ?");
$stmt->execute([160, "task_1778835895_6008"]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    echo "Task not found\n";
    exit(1);
}

echo "=== Task #160 ===\n";
echo "task_id: " . $row['task_id'] . "\n";
echo "updated_at: " . date('Y-m-d H:i:s', $row['updated_at']) . "\n\n";

// 手动执行 getResultData() 的逻辑
$standardResult = json_decode($row['standard_result'], true);
$results = json_decode($row['results'], true);

if (!empty($standardResult)) {
    echo "=== Using standard_result (V2 format) ===\n";
    if (!empty($standardResult['questions'])) {
        echo "V2 questions count: " . count($standardResult['questions']) . "\n\n";
        
        // 手动调用 convertStandardV2ToLegacy() 的逻辑
        // 简化：直接看第一个 question 的 correct_slots
        foreach (array_slice($standardResult['questions'], 0, 2) as $qi => $q) {
            $slots = $q['correct_slots'] ?? [];
            echo "Q" . ($qi+1) . " (" . mb_substr($q['stem'] ?? "", 0, 30) . ") has " . count($slots) . " slots:\n";
            foreach ($slots as $si => $slot) {
                $inners = $slot['inner_slots'] ?? [];
                $rs = $slot['merged_reason'] ?? $slot['reason'] ?? '';
                echo "  Slot " . ($si+1) . ": has " . count($inners) . " inner_slots\n";
                if ($rs) echo "    reason: " . mb_substr($rs, 0, 60) . "\n";
            }
        }
    }
}
