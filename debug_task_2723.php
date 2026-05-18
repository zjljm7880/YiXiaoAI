<?php
/**
 * 调试任务2723的处理流程
 * 模拟 ProcessCorrectionJob::processHomeworkV2() 的处理流程
 */

require __DIR__ . '/vendor/autoload.php';

// 直接连接数据库
$pdo = new PDO("mysql:host=127.0.0.1:8889;dbname=yixiaoai", 'root', 'root');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$taskId = 'task_1778994694_2723';

// 1. 获取任务数据
$stmt = $pdo->prepare("SELECT id, task_id, results, raw_paper_cut, raw_correct, raw_doc_analysis FROM rf_addon_tutor_task WHERE task_id = ?");
$stmt->execute([$taskId]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    die("任务 {$taskId} 不存在\n");
}

echo "=== 开始调试任务 {$taskId} ===\n\n";

// 2. 解析原始数据
$paperCutData = json_decode($task['raw_paper_cut'], true);
$correctData = json_decode($task['raw_correct'], true);
$docAnalysisData = json_decode($task['raw_doc_analysis'], true);

echo "1. 原始数据解析:\n";
echo "   paper_cut: " . ($paperCutData ? "成功 ({$task['raw_paper_cut']} bytes)" : "失败") . "\n";
echo "   correct: " . ($correctData ? "成功 ({$task['raw_correct']} bytes)" : "失败") . "\n";
echo "   doc_analysis: " . ($docAnalysisData ? "成功 ({$task['raw_doc_analysis']} bytes)" : "失败") . "\n\n";

if (!$paperCutData || !$correctData || !$docAnalysisData) {
    die("原始数据解析失败，无法继续\n");
}

// 3. 模拟 DataFusionServiceV2::fuse()
echo "2. 模拟数据融合...\n";

// 这里需要加载 Yii2 应用才能使用 DataFusionServiceV2
// 让我们直接查看 ProcessCorrectionJob 中的处理逻辑

// 先检查 correct_result 的结构
echo "3. 检查 correct_result 结构:\n";
if (isset($correctData['imageResults'][0]['result'])) {
    $questions = $correctData['imageResults'][0]['result'];
    echo "   题目数量: " . count($questions) . "\n";
    
    foreach (array_slice($questions, 0, 3) as $idx => $q) {
        echo "   Q" . ($idx+1) . ":\n";
        echo "     type: " . ($q['type'] ?? 'N/A') . "\n";
        echo "     correctResult: " . ($q['correctResult'] ?? 'N/A') . "\n";
        echo "     slot count: " . count($q['slot'] ?? []) . "\n";
        
        if (!empty($q['slot'])) {
            foreach (array_slice($q['slot'], 0, 2) as $slotIdx => $slot) {
                echo "     Slot " . ($slotIdx+1) . ":\n";
                echo "       student_answer: " . json_encode($slot['student_answer'] ?? 'EMPTY') . "\n";
                echo "       correct_answer: " . json_encode($slot['correct_answer'] ?? 'EMPTY') . "\n";
                echo "       reason: " . substr($slot['reason'] ?? '', 0, 100) . "\n";
            }
        }
    }
}

echo "\n4. 检查 paper_cut 结构:\n";
if (isset($paperCutData['result'][0]['questions'])) {
    $questions = $paperCutData['result'][0]['questions'];
    echo "   题目数量: " . count($questions) . "\n";
    
    foreach (array_slice($questions, 0, 3) as $idx => $q) {
        echo "   Q" . ($idx+1) . ":\n";
        echo "     type: " . ($q['type'] ?? 'N/A') . "\n";
        echo "     stem: " . substr($q['stem'] ?? '', 0, 50) . "\n";
        echo "     answer_elements count: " . count($q['answer_elements'] ?? []) . "\n";
    }
}

echo "\n5. 可能的问题分析:\n";

// 检查 Correct API 返回的数据是否完整
$allSlotsHaveAnswer = true;
$emptyStudentCount = 0;
$emptyCorrectCount = 0;

if (isset($correctData['imageResults'][0]['result'])) {
    foreach ($correctData['imageResults'][0]['result'] as $q) {
        if (!empty($q['slot'])) {
            foreach ($q['slot'] as $slot) {
                if (empty($slot['student_answer'])) {
                    $emptyStudentCount++;
                    $allSlotsHaveAnswer = false;
                }
                if (empty($slot['correct_answer'])) {
                    $emptyCorrectCount++;
                }
            }
        }
    }
}

echo "   Correct API 返回中:\n";
echo "     空的 student_answer: {$emptyStudentCount}\n";
echo "     空的 correct_answer: {$emptyCorrectCount}\n";

// 检查任务状态和历史
echo "\n6. 检查任务处理历史 (从日志)...\n";

// 尝试读取 backend 日志（因为处理任务可能在 backend 中执行）
$logFile = __DIR__ . '/backend/runtime/logs/' . date('Y-m') . '/' . date('d') . '.log';
if (file_exists($logFile)) {
    echo "   日志文件: {$logFile}\n";
    $logContent = file_get_contents($logFile);
    if (strpos($logContent, $taskId) !== false) {
        echo "   日志中包含任务ID\n";
    } else {
        echo "   日志中不包含任务ID\n";
    }
} else {
    echo "   日志文件不存在: {$logFile}\n";
}

echo "\n=== 调试完成 ===\n";
echo "\n建议:\n";
echo "1. 检查 ProcessCorrectionJob::processHomeworkV2() 是否成功执行\n";
echo "2. 检查 DataFusionServiceV2::fuse() 是否出错\n";
echo "3. 检查 parseFusionResultV2() 是否出错\n";
echo "4. 查看 MAMP Apache 错误日志: /Applications/MAMP/logs/apache_error.log\n";
