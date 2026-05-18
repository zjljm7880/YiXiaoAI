#!/usr/bin/env php
<?php
/**
 * 推送任务到队列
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

Yii::$classMap['yii\db\mysql\JsonExpressionBuilder'] = '@common/replaces/JsonExpressionBuilder.php';

$application = new yii\console\Application($config);

$taskId = 168;

echo "推送任务 {$taskId} 到队列...\n";

$job = new \addons\TutorPro\common\jobs\ProcessCorrectionJob(['taskId' => $taskId]);
Yii::$app->queue->push($job);

echo "任务已推送！\n";
