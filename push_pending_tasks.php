<?php
/**
 * 手动将 pending 状态的任务推入队列
 */

// 设置错误报告
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 加载 Composer autoload
require __DIR__ . '/vendor/autoload.php';

// 加载 Yii2
\$yiiConfig = require __DIR__ . '/console/config/main.php';
new \yii\console\Application(\$yiiConfig);

use addons\TutorPro\common\models\Task;
use addons\TutorPro\common\jobs\ProcessCorrectionJob;

// 查询 pending 状态的任务
\$pendingTasks = Task::find()->where(['status' => 'pending'])->all();

echo "找到 " . count(\$pendingTasks) . " 个 pending 状态的任务\n\n";

if (empty(\$pendingTasks)) {
    echo "没有需要处理的任务。\n";
    exit(0);
}

foreach (\$pendingTasks as \$task) {
    echo "正在推入队列: " . \$task->task_id . "\n";
    
    try {
        \$job = new ProcessCorrectionJob(['taskId' => \$task->task_id]);
        Yii::\$app->queue->push(\$job);
        echo "  ✓ 已推入队列\n";
    } catch (\Exception \$e) {
        echo "  ✗ 推入队列失败: " . \$e->getMessage() . "\n";
    }
}

echo "\n队列状态:\n";
echo Yii::\$app->queue->info();
