<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // 获取最新完成的任务
    $stmt = $pdo->query('SELECT task_id, standard_result, results, fusion_status, fusion_error FROM rf_addon_tutor_task WHERE status = "completed" ORDER BY id DESC LIMIT 1');
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($row) {
        echo "Task ID: " . $row['task_id'] . "\n";
        echo "Fusion Status: " . ($row['fusion_status'] ?? 'NULL') . "\n";
        echo "Fusion Error: " . ($row['fusion_error'] ?? 'NULL') . "\n\n";
        
        if (!empty($row['standard_result'])) {
            echo "=== STANDARD RESULT ===\n";
            $data = json_decode($row['standard_result'], true);
            echo "Slot Count: " . ($data['slot_count'] ?? 0) . "\n";
            
            if (!empty($data['slots'])) {
                echo "Total Slots: " . count($data['slots']) . "\n\n";
                foreach ($data['slots'] as $idx => $slot) {
                    echo "--- Slot " . ($idx + 1) . " ---\n";
                    echo "num: " . ($slot['num'] ?? 'N/A') . "\n";
                    echo "type: " . ($slot['type'] ?? 'N/A') . "\n";
                    echo "stem: " . substr($slot['stem'] ?? 'EMPTY', 0, 150) . "\n";
                    echo "content: " . substr($slot['content'] ?? 'EMPTY', 0, 150) . "\n";
                    echo "student_answer: " . ($slot['student_answer'] ?? 'EMPTY') . "\n";
                    echo "correct_answer: " . ($slot['correct_answer'] ?? 'EMPTY') . "\n";
                    echo "correct_result: " . ($slot['correct_result'] ?? 'N/A') . "\n";
                    echo "is_correct: " . (isset($slot['is_correct']) ? ($slot['is_correct'] ? 'true' : 'false') : 'N/A') . "\n";
                    echo "reason: " . substr($slot['reason'] ?? 'EMPTY', 0, 100) . "\n";
                    echo "stem_source: " . ($slot['stem_source'] ?? 'N/A') . "\n";
                    echo "student_answer_source: " . ($slot['student_answer_source'] ?? 'N/A') . "\n";
                    echo "correct_answer_source: " . ($slot['correct_answer_source'] ?? 'N/A') . "\n";
                    echo "\n";
                }
            } else {
                echo "No slots found in standard_result!\n";
                print_r($data);
            }
            
            echo "=== SUMMARY ===\n";
            print_r($data['summary'] ?? []);
            
            echo "\n=== API SUCCESS FLAGS ===\n";
            print_r($data['api_success_flags'] ?? []);
        } else {
            echo "=== RESULTS (Legacy) ===\n";
            $data = json_decode($row['results'], true);
            echo "Has results: " . (!empty($data)) . "\n";
            if (!empty($data['questions'])) {
                echo "Question Count: " . count($data['questions']) . "\n";
                echo "First Question:\n";
                $q = $data['questions'][0];
                echo "  stem: " . substr($q['stem'] ?? 'EMPTY', 0, 150) . "\n";
                echo "  student_answer: " . ($q['student_answer'] ?? 'EMPTY') . "\n";
                echo "  correct_answer: " . ($q['correct_answer'] ?? 'EMPTY') . "\n";
                echo "  correct_result: " . ($q['correct_result'] ?? 'N/A') . "\n";
            }
            print_r($data);
        }
    } else {
        echo "No completed tasks found!\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString();
}
