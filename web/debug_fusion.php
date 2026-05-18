<?php
/**
 * 融合调试脚本 - 直接在命令行运行，定位 13 slots → 0 道题的根因
 * 
 * 运行: php debug_fusion.php <task_id>
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 引导 Yii (api 模块)
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../common/config/bootstrap.php';

$config = yii\helpers\ArrayHelper::merge(
    require __DIR__ . '/../api/config/main.php',
    require __DIR__ . '/../api/config/main-local.php'
);
$application = new yii\web\Application($config);

use addons\TutorPro\common\services\DataFusionService;
use addons\TutorPro\common\services\BaiduCorrectionService;
use addons\TutorPro\common\services\EduTutorService;
use addons\TutorPro\common\models\Task;

$taskId = $argv[1] ?? '';
if (empty($taskId)) {
    // 查找有 raw_correct 数据的任务
    $tasks = Task::find()
        ->where(['not', ['raw_correct' => null]])
        ->andWhere(['<>', 'raw_correct', ''])
        ->orderBy(['created_at' => SORT_DESC])
        ->limit(5)
        ->all();
    
    echo "=== 可用任务列表 ===\n";
    foreach ($tasks as $t) {
        $raw = json_decode($t->raw_correct, true);
        $hasImg = isset($raw['imageResults']) ? 'Y' : 'N';
        echo "  {$t->task_id} | status={$t->status} | created={$t->created_at} | imageResults={$hasImg}\n";
    }
    echo "\n用法: php debug_fusion.php <task_id>\n";
    exit;
}

echo "=== 融合调试: 任务 {$taskId} ===\n\n";

// 读取原始数据
$task = Task::findByTaskId($taskId);
if (!$task) {
    die("任务不存在\n");
}

$db = \Yii::$app->db;
$tableName = Task::getTableName();
$rawRow = $db->createCommand("SELECT raw_paddle_vl, raw_paper_cut, raw_correct, raw_doc_analysis FROM {$tableName} WHERE task_id = :tid", [':tid' => $taskId])->queryOne();

$correct = !empty($rawRow['raw_correct']) ? json_decode($rawRow['raw_correct'], true) : null;
$paperCut = !empty($rawRow['raw_paper_cut']) ? json_decode($rawRow['raw_paper_cut'], true) : null;
$docAnalysis = !empty($rawRow['raw_doc_analysis']) ? json_decode($rawRow['raw_doc_analysis'], true) : null;

// ====== Step 1: 检查 raw_correct 格式 ======
echo "--- Step 1: raw_correct 格式检查 ---\n";
echo "类型: " . gettype($correct) . "\n";
if (is_array($correct)) {
    echo "顶层键: " . implode(', ', array_keys($correct)) . "\n";
    echo "has imageResults: " . (isset($correct['imageResults']) ? 'Y (' . count($correct['imageResults']) . ')' : 'N') . "\n";
    echo "has questions: " . (isset($correct['questions']) ? 'Y (' . count($correct['questions']) . ')' : 'N') . "\n";
    echo "has raw_result: " . (isset($correct['raw_result']) ? 'Y' : 'N') . "\n";
    if (isset($correct['raw_result'])) {
        echo "raw_result 类型: " . gettype($correct['raw_result']) . "\n";
        if (is_array($correct['raw_result'])) {
            echo "raw_result 键: " . implode(', ', array_keys($correct['raw_result'])) . "\n";
        }
    }
}

// ====== Step 2: 构建 correctData（模拟测试页逻辑） ======
echo "\n--- Step 2: 构建 correctData ---\n";
$correctData = null;
if ($correct) {
    if (isset($correct['raw_result'])) {
        $correctData = $correct;
    } elseif (isset($correct['success'])) {
        $correctData = $correct;
    } else {
        $correctData = ['success' => true, 'raw_result' => $correct];
    }
}
echo "correctData 键: " . implode(', ', array_keys($correctData)) . "\n";
echo "correctData has raw_result.imageResults: " . (isset($correctData['raw_result']['imageResults']) ? 'Y' : 'N') . "\n";

// ====== Step 3: 调用 parseResult ======
echo "\n--- Step 3: 调用 BaiduCorrectionService::parseResult ---\n";
$inputToParse = $correctData['raw_result'] ?? $correctData;
echo "输入键: " . implode(', ', array_keys($inputToParse)) . "\n";

$parseResult = BaiduCorrectionService::parseResult($inputToParse);
echo "返回键: " . implode(', ', array_keys($parseResult)) . "\n";
echo "questions 数量: " . count($parseResult['questions'] ?? []) . "\n";

$questions = $parseResult['questions'] ?? [];
if (!empty($questions)) {
    echo "\n--- questions 前3个 ---\n";
    for ($i = 0; $i < min(3, count($questions)); $i++) {
        $q = $questions[$i];
        echo "  [{$i}] question_id=" . substr($q['question_id'] ?? '', -4) . 
             " cr=" . ($q['correct_result'] ?? '?') .
             " location=" . json_encode($q['location'] ?? []) .
             " reason=" . mb_substr($q['reason'] ?? '', 0, 60) . "\n";
    }
    echo "  ...\n";
    echo "  最后一个: [" . (count($questions)-1) . "] question_id=" . substr($questions[count($questions)-1]['question_id'] ?? '', -4) . "\n";
}

// ====== Step 4: 构建 paperCutData ======
echo "\n--- Step 4: paperCut 数据 ---\n";
$paperCutData = null;
if ($paperCut) {
    if (isset($paperCut['raw_result'])) {
        $paperCutData = $paperCut;
    } elseif (isset($paperCut['success'])) {
        $paperCutData = $paperCut;
    } else {
        $paperCutData = ['success' => true, 'raw_result' => $paperCut];
    }
}
echo "paperCutData 键: " . implode(', ', array_keys($paperCutData)) . "\n";

// ====== Step 5: 构建 docAnalysisData ======
echo "\n--- Step 5: docAnalysis 数据 ---\n";
$docAnalysisData = null;
if ($docAnalysis) {
    if (isset($docAnalysis['raw_result'])) {
        $docAnalysisData = $docAnalysis;
    } elseif (isset($docAnalysis['success'])) {
        $docAnalysisData = $docAnalysis;
    } else {
        $docAnalysisData = ['success' => true, 'raw_result' => $docAnalysis];
    }
}
echo "docAnalysisData 键: " . implode(', ', array_keys($docAnalysisData)) . "\n";

// ====== Step 6: 调用 fuseWithResults ======
echo "\n--- Step 6: 调用 fuseWithResults ---\n";
$fusionService = new DataFusionService();
$result = $fusionService->fuseWithResults(
    $taskId,
    null,           // paddleVLData
    $paperCutData,
    $correctData,
    $docAnalysisData,
    ['subject' => $task->subject ?? 'math', 'grade_level' => $task->grade_level ?? 7]
);

echo "融合成功: " . ($result['success'] ? 'Y' : 'N') . "\n";
echo "融合状态: " . ($result['fusion_status'] ?? '') . "\n";
echo "返回 slots 数量: " . count($result['slots'] ?? []) . "\n";
echo "错误: " . implode('; ', $result['errors'] ?? []) . "\n";
echo "slots_before_merge: " . ($fusionService->slotsCountBeforeMerge ?? 'N/A') . "\n";
echo "slots_after_merge: " . ($fusionService->slotsCountAfterMerge ?? 'N/A') . "\n";

$summary = $result['summary'] ?? [];
echo "\n--- 统计 ---\n";
echo "总题数: " . ($summary['total'] ?? 0) . "\n";
echo "正确: " . ($summary['correct'] ?? 0) . "\n";
echo "错误: " . ($summary['wrong'] ?? 0) . "\n";
echo "未答: " . ($summary['unanswered'] ?? 0) . "\n";

// ====== Step 7: 显示结果 slots ======
$slots = $result['slots'] ?? [];
echo "\n--- 融合后的 " . count($slots) . " 道题 ---\n";
foreach ($slots as $i => $s) {
    $mergedFrom = $s['merged_from'] ?? null;
    $mergedInfo = $mergedFrom ? " (合并自 slot {$mergedFrom['slot_a']}+{$mergedFrom['slot_b']})" : '';
    echo "  Q" . ($s['num'] ?? ($i+1)) . 
         " | " . ($s['correction_mark'] ?? '?') . 
         " | " . mb_substr($s['stem'] ?? '', 0, 40) .
         " | answer=" . ($s['student_answer'] ?? '') .
         $mergedInfo . "\n";
}

// ====== Step 8: 读取调试日志 ======
echo "\n--- 调试日志文件 ---\n";
$runtimeDir = \Yii::getAlias('@runtime');
$debugFiles = glob($runtimeDir . '/fusion_debug_*.log');
if (!empty($debugFiles)) {
    foreach ($debugFiles as $f) {
        echo "文件: {$f}\n";
        echo file_get_contents($f);
    }
} else {
    echo "没有找到 fusion_debug 日志 (runtime={$runtimeDir})\n";
    // 检查其他位置
    $altDir = dirname(__DIR__) . '/runtime';
    if (is_dir($altDir)) {
        $altFiles = glob($altDir . '/fusion_debug_*.log');
        if (!empty($altFiles)) {
            foreach ($altFiles as $f) {
                echo "文件: {$f}\n";
                echo file_get_contents($f);
            }
        }
    }
}

echo "\n=== 调试完成 ===\n";
