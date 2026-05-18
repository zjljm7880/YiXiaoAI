<?php
/**
 * 重新处理任务 160，使用当前正确的算法
 */

defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'dev');

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/yiisoft/yii2/Yii.php';
require __DIR__ . '/common/config/bootstrap.php';
require __DIR__ . '/console/config/bootstrap.php';

$config = yii\helpers\ArrayHelper::merge(
    require __DIR__ . '/common/config/main.php',
    require __DIR__ . '/common/config/main-local.php',
    require __DIR__ . '/console/config/main.php',
    require __DIR__ . '/console/config/main-local.php'
);

$application = new yii\console\Application($config);

$taskId = 160; // 基准任务

echo "开始重新处理任务 {$taskId}...\n";

// 获取任务
$task = \addons\TutorPro\common\models\Task::findOne($taskId);
if (!$task) {
    die("任务不存在: {$taskId}\n");
}

$taskIdString = $task->task_id;

echo "任务已找到，task_id: {$taskIdString}\n";

// 加载 API 数据
$paddleResult = null;
$paperCutResult = null;
$correctResult = null;
$docAnalysisResult = null;

if (!empty($task->raw_paddle_vl)) {
    $paddleResult = ['success' => true, 'raw_result' => json_decode($task->raw_paddle_vl, true)];
    echo "PaddleVL 数据已加载\n";
}

if (!empty($task->raw_paper_cut)) {
    $paperCutResult = ['success' => true, 'raw_result' => json_decode($task->raw_paper_cut, true)];
    echo "PaperCut 数据已加载\n";
}

if (!empty($task->raw_correct)) {
    $correctResult = ['success' => true, 'raw_result' => json_decode($task->raw_correct, true)];
    echo "Correct 数据已加载\n";
}

if (!empty($task->raw_doc_analysis)) {
    $docAnalysisResult = ['success' => true, 'raw_result' => json_decode($task->raw_doc_analysis, true)];
    echo "DocAnalysis 数据已加载\n";
}

// 创建 DataFusionServiceV2 实例
$service = new \addons\TutorPro\common\services\DataFusionServiceV2();

echo "\n调用数据融合...\n";

// 调用 fuse()
$fusionResult = $service->fuse(
    $taskIdString,
    $paddleResult,
    $paperCutResult,
    $correctResult,
    $docAnalysisResult,
    ['subject' => 'math', 'grade_level' => 8]
);

echo "融合完成！\n";
echo "成功: " . ($fusionResult['success'] ? '是' : '否') . "\n";
echo "题目数: " . count($fusionResult['questions'] ?? []) . "\n";
echo "融合状态: " . ($fusionResult['fusion_status'] ?? 'unknown') . "\n";

echo "\n结果已保存到数据库（task 160）\n";
echo "请运行 check_result_v3.php 查看结果\n";
