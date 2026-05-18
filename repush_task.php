<?php
/**
 * 重新推送任务到队列
 */

// 引导Yii应用
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/environments/dev/yii.php';

// 创建应用
$config = require __DIR__ . '/environments/dev/yii.php';
$application = new yii\console\Application($config);

$taskId = 168;

// 推送任务到队列
$job = new \addons\TutorPro\common\jobs\ProcessCorrectionJob(['taskId' => $taskId]);
Yii::$app->queue->push($job);

echo "Task {$taskId} pushed to queue\n";

// 关闭应用
$application->close();
