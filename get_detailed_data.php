<?php
// 调试脚本：详细分析raw_correct中的所有46道题
$dbHost = '127.0.0.1';
$dbName = 'yixiaoai';
$dbUser = 'root';
$dbPass = '402203';
$pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass);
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

// 解析所有题目
$allQuestions = [];

if (isset($data['imageResults'])) {
    foreach ($data['imageResults'] as $imageResult) {
        $items = $imageResult['result'] ?? [];
        
        foreach ($items as $item) {
            $slots = $item['slot'] ?? [];
            
            if (!empty($slots)) {
                // 展开 slots
                foreach ($slots as $slot) {
                    $reason = $slot['reason'] ?? '';
                    
                    // 提取学生答案
                    $studentAnswer = '';
                    if (preg_match('/用户作答为([^，。；;、]+)/u', $reason, $matches)) {
                        $studentAnswer = trim($matches[1]);
                    } elseif (preg_match('/用户选([A-Za-z])/u', $reason, $matches)) {
                        $studentAnswer = trim($matches[1]);
                    } elseif (preg_match('/用户填([^，。；;，]+)/u', $reason, $matches)) {
                        $studentAnswer = trim($matches[1]);
                    }
                    
                    // 提取正确答案
                    $correctAnswer = '';
                    if (preg_match('/正确结果为([^，。；;、]+)/u', $reason, $matches)) {
                        $correctAnswer = trim($matches[1]);
                    } elseif (preg_match('/正确答案为([^，。；;、]+)/u', $reason, $matches)) {
                        $correctAnswer = trim($matches[1]);
                    } elseif (preg_match('/正确答案应为([A-Za-z])/u', $reason, $matches)) {
                        $correctAnswer = trim($matches[1]);
                    } elseif (preg_match('/正确答案([A-Za-z])(?:不符|$)/u', $reason, $matches)) {
                        $correctAnswer = trim($matches[1]);
                    }
                    
                    $allQuestions[] = [
                        'correct_result' => intval($slot['correctResult'] ?? 0),
                        'student_answer' => $studentAnswer,
                        'correct_answer' => $correctAnswer,
                        'reason' => $reason,
                    ];
                }
            } else {
                // 没有 slots 的 item
                $reason = $item['reason'] ?? '';
                $allQuestions[] = [
                    'correct_result' => intval($item['correctResult'] ?? 0),
                    'student_answer' => '',
                    'correct_answer' => '',
                    'reason' => $reason,
                ];
            }
        }
    }
}

echo "Total questions: " . count($allQuestions) . "\n\n";

// 统计
$correct = $wrong = $unanswered = $unknown = 0;
$withAnswer = 0;
foreach ($allQuestions as $q) {
    if ($q['correct_result'] === 1) $correct++;
    elseif ($q['correct_result'] === 2) $wrong++;
    elseif ($q['correct_result'] === 3) $unanswered++;
    else $unknown++;
    
    if (!empty($q['student_answer']) || !empty($q['correct_answer'])) {
        $withAnswer++;
    }
}

echo "Correct: $correct, Wrong: $wrong, Unanswered: $unanswered, Unknown: $unknown\n";
echo "Questions with answer: $withAnswer\n\n";

// 显示有答案的题目
echo "=== Questions with answer ===\n";
foreach ($allQuestions as $idx => $q) {
    if (!empty($q['student_answer']) || !empty($q['correct_answer'])) {
        $status = '';
        if ($q['correct_result'] === 1) $status = 'correct';
        elseif ($q['correct_result'] === 2) $status = 'WRONG';
        else $status = 'unknown';
        
        echo ($idx + 1) . ". [$status] Student: '{$q['student_answer']}' | Correct: '{$q['correct_answer']}'\n";
        echo "   Reason: " . mb_substr($q['reason'], 0, 100) . "...\n\n";
    }
}

// 显示所有错题
echo "\n=== All wrong questions ===\n";
foreach ($allQuestions as $idx => $q) {
    if ($q['correct_result'] === 2) {
        echo ($idx + 1) . ". Student: '{$q['student_answer']}' | Correct: '{$q['correct_answer']}'\n";
        echo "   Reason: " . mb_substr($q['reason'], 0, 200) . "...\n\n";
    }
}
