#!/usr/bin/env php
<?php
/**
 * 直接执行 ProcessCorrectionJob（绕过队列）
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

echo "直接执行任务 {$taskId}...\n";

// 创建 job 实例
$job = new \addons\TutorPro\common\jobs\ProcessCorrectionJob(['taskId' => $taskId]);

// 直接调用 execute（传入 null 作为 queue，因为我们用不到它）
$job->execute(null);

echo "任务执行完成！\n";

// 检查任务状态（通过数据库直接查询）
$db = Yii::$app->db;
$taskData = $db->createCommand("SELECT status, fusion_status FROM rf_addon_tutor_task WHERE task_id = '{$taskId}'")->queryOne();
echo "任务状态: " . ($taskData['status'] ?? 'unknown') . "\n";
echo "融合状态: " . ($taskData['fusion_status'] ?? 'unknown') . "\n";
