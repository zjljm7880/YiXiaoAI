<?php
/**
 * 手动执行任务168的数据融合，捕获具体错误
 */

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/yii';

// 设置Yii应用
$config = require __DIR__ . '/common/config/main.php';
$config['class'] = 'yii\web\Application';
$config['basePath'] = __DIR__;
Yii::createObject($config);

$taskId = 'task_1778994694_2723';

// 1. 从数据库读取原始数据
$pdo = new PDO("mysql:host=127.0.0.1:8889;dbname=yixiaoai", 'root', 'root');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$stmt = $pdo->prepare("SELECT raw_paper_cut, raw_correct, raw_doc_analysis FROM rf_addon_tutor_task WHERE task_id = ?");
$stmt->execute([$taskId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    die("任务 {$taskId} 不存在\n");
}

echo "=== 开始手动融合任务 {$taskId} ===\n\n";

// 2. 解析原始数据
$paperCutData = json_decode($row['raw_paper_cut'], true);
$correctData = json_decode($row['raw_correct'], true);
$docAnalysisData = json_decode($row['raw_doc_analysis'], true);

echo "1. 原始数据解析:\n";
echo "   paper_cut: " . ($paperCutData ? "成功" : "失败") . "\n";
echo "   correct: " . ($correctData ? "成功" : "失败") . "\n";
echo "   doc_analysis: " . ($docAnalysisData ? "成功" : "失败") . "\n\n";

if (!$paperCutData || !$correctData || !$docAnalysisData) {
    die("原始数据解析失败\n");
}

// 3. 模拟 ProcessCorrectionJob 中的调用逻辑
// 将原始数据包装成与 call*() 方法相同的格式
$paperCutResult = ['success' => true, 'raw_result' => $row['raw_paper_cut']];
$correctResult = ['success' => true, 'raw_result' => $row['raw_correct']];
$docAnalysisResult = ['success' => true, 'raw_result' => $row['raw_doc_analysis']];
$paddleResult = null;

echo "2. 开始数据融合...\n";

try {
    // 创建 DataFusionServiceV2 实例
    $fusionService = new \addons\TutorPro\common\services\DataFusionServiceV2();
    
    // 调用 fuse() 方法
    $fusionResult = $fusionService->fuse(
        $taskId,
        $paddleResult,
        $paperCutResult,
        $correctResult,
        $docAnalysisResult,
        ['subject' => 'math', 'grade_level' => 7]
    );
    
    echo "3. 融合结果:\n";
    echo "   status: " . ($fusionResult['status'] ?? 'N/A') . "\n";
    echo "   question_count: " . ($fusionResult['question_count'] ?? 0) . "\n";
    echo "   errors: " . implode(', ', $fusionResult['errors'] ?? []) . "\n\n";
    
    if (!empty($fusionResult['questions'])) {
        echo "4. 题目详情:\n";
        foreach ($fusionResult['questions'] as $idx => $q) {
            echo "   Q" . ($idx+1) . ":\n";
            echo "      type: " . ($q['type'] ?? 'N/A') . "\n";
            echo "      student_answer: " . json_encode($q['student_answer'] ?? 'EMPTY') . "\n";
            echo "      correct_answer: " . json_encode($q['correct_answer'] ?? 'EMPTY') . "\n";
            echo "      correct_slots count: " . count($q['correct_slots'] ?? []) . "\n";
            
            if (!empty($q['correct_slots'])) {
                foreach ($q['correct_slots'] as $slotIdx => $slot) {
                    echo "      Slot " . ($slotIdx+1) . ":\n";
                    echo "         student_answer: " . json_encode($slot['student_answer'] ?? 'EMPTY') . "\n";
                    echo "         correct_answer: " . json_encode($slot['correct_answer'] ?? 'EMPTY') . "\n";
                }
            }
        }
    } else {
        echo "4. 融合结果为空！\n";
        echo "   errors: " . implode(', ', $fusionResult['errors'] ?? []) . "\n";
    }
    
} catch (\Exception $e) {
    echo "3. 融合过程中出现异常:\n";
    echo "   错误信息: " . $e->getMessage() . "\n";
    echo "   文件: " . $e->getFile() . "\n";
    echo "   行号: " . $e->getLine() . "\n";
    echo "   堆栈跟踪:\n";
    echo $e->getTraceAsString() . "\n";
}

echo "\n=== 融合调试完成 ===\n";
