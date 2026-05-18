<?php
/**
 * 融合调试脚本 - 通过 web 访问，输出纯文本
 * 访问: http://yixiaoai/debug_raw.php?task_id=xxx
 * 不传 task_id 则列出可用任务
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: text/plain; charset=utf-8');

// 引导 Yii (api 模块)
defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'dev');

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';
require __DIR__ . '/../common/config/bootstrap.php';
require __DIR__ . '/../api/config/bootstrap.php';

$config = yii\helpers\ArrayHelper::merge(
    require __DIR__ . '/../common/config/main.php',
    file_exists(__DIR__ . '/../common/config/main-local.php') ? require __DIR__ . '/../common/config/main-local.php' : [],
    require __DIR__ . '/../api/config/main.php',
    file_exists(__DIR__ . '/../api/config/main-local.php') ? require __DIR__ . '/../api/config/main-local.php' : []
);
$application = new yii\web\Application($config);

use addons\TutorPro\common\services\DataFusionService;
use addons\TutorPro\common\services\BaiduCorrectionService;
use addons\TutorPro\common\models\Task;

$taskId = $_GET['task_id'] ?? '';

if (empty($taskId)) {
    // 列出可用任务
    $tasks = Task::find()
        ->where(['not', ['raw_correct' => null]])
        ->andWhere(['<>', 'raw_correct', ''])
        ->orderBy(['created_at' => SORT_DESC])
        ->limit(5)
        ->all();
    
    echo "=== 可用任务列表 ===\n";
    foreach ($tasks as $t) {
        $raw = json_decode($t->raw_correct, true);
        $hasImg = isset($raw['imageResults']) ? 'Y(' . count($raw['imageResults']) . ')' : 'N';
        echo "  {$t->task_id} | status={$t->status} | imageResults={$hasImg}\n";
    }
    echo "\n用法: http://yixiaoai/debug_raw.php?task_id=<task_id>\n";
    exit;
}

echo "=== 融合调试: 任务 {$taskId} ===\n\n";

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

// ====== Step 1 ======
echo "--- Step 1: raw_correct 格式 ---\n";
echo "类型: " . gettype($correct) . "\n";
if (is_array($correct)) {
    echo "顶层键: " . implode(', ', array_keys($correct)) . "\n";
    echo "has imageResults: " . (isset($correct['imageResults']) ? 'Y('.count($correct['imageResults']).')' : 'N') . "\n";
    echo "has questions: " . (isset($correct['questions']) ? 'Y('.count($correct['questions']).')' : 'N') . "\n";
    echo "has raw_result: " . (isset($correct['raw_result']) ? 'Y' : 'N') . "\n";
    if (isset($correct['raw_result'])) {
        echo "raw_result 类型: " . gettype($correct['raw_result']) . "\n";
    }
}

// ====== Step 2 ======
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
echo "correctData.raw_result.imageResults: " . (isset($correctData['raw_result']['imageResults']) ? 'Y('.count($correctData['raw_result']['imageResults']).')' : 'N') . "\n";

// ====== Step 3 ======
echo "\n--- Step 3: BaiduCorrectionService::parseResult ---\n";
$inputToParse = $correctData['raw_result'] ?? $correctData;
echo "输入键: " . implode(', ', array_keys($inputToParse)) . "\n";

$parseResult = BaiduCorrectionService::parseResult($inputToParse);
echo "返回键: " . implode(', ', array_keys($parseResult)) . "\n";
echo "questions 数量: " . count($parseResult['questions'] ?? []) . "\n";

$questions = $parseResult['questions'] ?? [];
if (!empty($questions)) {
    echo "\nquestions 列表:\n";
    foreach ($questions as $i => $q) {
        echo "  [{$i}] qid=" . substr($q['question_id'] ?? '', -4) . 
             " cr=" . ($q['correct_result'] ?? '?') .
             " loc=" . json_encode($q['location'] ?? []) .
             " reason=" . mb_substr($q['reason'] ?? '', 0, 50) . "\n";
    }
}

// ====== Step 4: 构建 paperCutData ======
echo "\n--- Step 4: paperCut ---\n";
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
echo "paperCutData 键: " . implode(', ', array_keys($paperCutData ?? [])) . "\n";
echo "has qus_result: " . (isset($paperCutData['raw_result']['qus_result']) ? 'Y('.count($paperCutData['raw_result']['qus_result']).')' : 'N') . "\n";

// ====== Step 5: 构建 docAnalysisData ======
echo "\n--- Step 5: docAnalysis ---\n";
$docAnalysisData = null;
if ($docAnalysis) {
    if (isset($docAnalysis['raw_result'])) {
        $docAnalysisData = $docAnalysis;
    } else {
        $docAnalysisData = ['success' => true, 'raw_result' => $docAnalysis];
    }
}
echo "docAnalysisData 键: " . implode(', ', array_keys($docAnalysisData ?? [])) . "\n";

// ====== Step 6: 调用 fuseWithResults ======
echo "\n--- Step 6: fuseWithResults ---\n";
$fusionService = new DataFusionService();
$result = $fusionService->fuseWithResults(
    $taskId,
    null,
    $paperCutData,
    $correctData,
    $docAnalysisData,
    ['subject' => $task->subject ?? 'math', 'grade_level' => $task->grade_level ?? 7]
);

echo "成功: " . ($result['success'] ? 'Y' : 'N') . "\n";
echo "状态: " . ($result['fusion_status'] ?? '') . "\n";
echo "返回 slots: " . count($result['slots'] ?? []) . "\n";
echo "错误: " . implode('; ', $result['errors'] ?? []) . "\n";
echo "slots_before_merge: " . ($fusionService->slotsCountBeforeMerge ?? 'N/A') . "\n";
echo "slots_after_merge: " . ($fusionService->slotsCountAfterMerge ?? 'N/A') . "\n";

$summary = $result['summary'] ?? [];
echo "\n--- 统计 ---\n";
echo "总题: " . ($summary['total'] ?? 0) . " 正确: " . ($summary['correct'] ?? 0) . " 错误: " . ($summary['wrong'] ?? 0) . "\n";

$slots = $result['slots'] ?? [];
echo "\n--- 融合结果 " . count($slots) . " 道题 ---\n";
foreach ($slots as $i => $s) {
    $mf = $s['merged_from'] ?? null;
    $mi = $mf ? " [合并 {$mf['slot_a']}+{$mf['slot_b']}]" : "";
    echo "  Q" . ($s['num'] ?? $i+1) . " | " . ($s['correction_mark'] ?? '?') .
         " | " . mb_substr($s['stem'] ?? '', 0, 40) .
         " | ans=" . ($s['student_answer'] ?? '') . $mi . "\n";
}

echo "\n=== 完成 ===\n";
