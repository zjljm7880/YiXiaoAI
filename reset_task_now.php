<?php
/**
 * 重置任务并重新入队
 * 执行：php reset_task_now.php
 */

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/yiisoft/yii2/Yii.php';

// 先加载 Yii class，再加载 bootstrap
require __DIR__ . '/common/config/bootstrap.php';
require __DIR__ . '/console/config/bootstrap.php';

$config = yii\helpers\ArrayHelper::merge(
    require __DIR__ . '/common/config/main.php',
    require __DIR__ . '/common/config/main-local.php',
    require __DIR__ . '/console/config/main.php',
    require __DIR__ . '/console/config/main-local.php'
);

$app = new yii\console\Application($config);

$tid = $argv[1] ?? 'task_1778986484_2626';

$db = Yii::$app->db;

// 1. 重置任务状态
$db->createCommand()->update('rf_addon_tutor_task', [
    'submit_status' => 'pending',
    'result_status' => 'pending',
    'status' => 1,
    'submit_error' => null,
    'result_error' => null,
    'results' => null,
    'standard_result' => null,
    'raw_correct' => null,
    'retry_count' => 0,
    'updated_at' => time(),
], ['task_id' => $tid])->execute();

echo "✅ 任务 {$tid} 已重置为 pending 状态\n";

// 2. 重新入队
$app->queue->push(new \addons\TutorPro\common\jobs\ProcessCorrectionJob(['taskId' => $tid]));
echo "✅ 任务已重新入队！请等待 10-30 秒后刷新 http://yixiaoai:8888/api/v1/tutor/correction/detail?id=166 查看结果。\n";
