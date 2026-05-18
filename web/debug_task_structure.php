<?php
/**
 * 调试任务数据结构
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');

// 获取最新任务列表
$stmt = $pdo->query("
    SELECT task_id, student_name, created_at, 
           LENGTH(results) as results_len,
           LENGTH(raw_correct) as raw_correct_len,
           LENGTH(standard_result) as standard_result_len
    FROM rf_addon_tutor_task 
    ORDER BY created_at DESC 
    LIMIT 10
");
$tasks = $stmt->fetchAll();

echo "=== 最新任务列表 ===\n";
foreach ($tasks as $t) {
    echo "ID: {$t['task_id']} | 学生: {$t['student_name']} | results:{$t['results_len']} | raw_correct:{$t['raw_correct_len']} | standard:{$t['standard_result_len']}\n";
}

// 如果有 raw_correct 数据，分析一道
if (!empty($tasks[0]['raw_correct_len'])) {
    $stmt = $pdo->query("
        SELECT task_id, raw_correct 
        FROM rf_addon_tutor_task 
        WHERE raw_correct IS NOT NULL AND raw_correct != ''
        ORDER BY created_at DESC 
        LIMIT 1
    ");
    $task = $stmt->fetch();
    
    if ($task) {
        echo "\n=== raw_correct 数据分析 (task_id: {$task['task_id']}) ===\n";
        $data = json_decode($task['raw_correct'], true);
        
        if ($data) {
            echo "顶层结构 keys: " . implode(', ', array_keys($data)) . "\n";
            
            // 检查是否有 imageResults
            if (isset($data['imageResults'])) {
                echo "\nimageResults 数量: " . count($data['imageResults']) . "\n";
                foreach ($data['imageResults'] as $idx => $img) {
                    echo "\n--- 图片 {$idx} ---\n";
                    echo "keys: " . implode(', ', array_keys($img)) . "\n";
                    
                    if (isset($img['result'])) {
                        echo "result 数量: " . count($img['result']) . "\n";
                        foreach ($img['result'] as $rIdx => $r) {
                            echo "\n  题号 {$rIdx}:\n";
                            echo "  keys: " . implode(', ', array_keys($r)) . "\n";
                            
                            // 检查 slot 结构
                            if (isset($r['slot'])) {
                                echo "  slot 数量: " . count($r['slot']) . "\n";
                                foreach ($r['slot'] as $sIdx => $slot) {
                                    echo "    slot[{$sIdx}] keys: " . implode(', ', array_keys($slot)) . "\n";
                                    
                                    // 检查 stem 和 question
                                    if (isset($slot['stem'])) {
                                        $stem = is_array($slot['stem']) ? json_encode($slot['stem']) : $slot['stem'];
                                        echo "    slot[{$sIdx}] stem: " . mb_substr($stem, 0, 200) . "...\n";
                                    }
                                }
                            }
                            
                            // 检查 correctResult
                            if (isset($r['correctResult'])) {
                                echo "  correctResult: " . json_encode($r['correctResult'], JSON_UNESCAPED_UNICODE) . "\n";
                            }
                        }
                    }
                }
            }
        } else {
            echo "JSON 解析失败: " . json_last_error_msg() . "\n";
        }
    }
} else {
    echo "\n没有找到有 raw_correct 数据的任务\n";
}

// 检查 results 字段
echo "\n=== results 字段分析 ===\n";
$stmt = $pdo->query("
    SELECT task_id, results 
    FROM rf_addon_tutor_task 
    WHERE results IS NOT NULL AND results != ''
    ORDER BY created_at DESC 
    LIMIT 1
");
$task = $stmt->fetch();
if ($task) {
    $data = json_decode($task['results'], true);
    if ($data) {
        echo "questions 数量: " . count($data['questions'] ?? []) . "\n";
        
        foreach ($data['questions'] ?? [] as $idx => $q) {
            echo "\n--- 题目 " . ($idx+1) . " ---\n";
            echo "question: " . mb_substr($q['question'] ?? '', 0, 100) . "\n";
            echo "slot_id: " . ($q['slot_id'] ?? 'N/A') . "\n";
            echo "type: " . ($q['type'] ?? 'N/A') . "\n";
        }
    }
}
