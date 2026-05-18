<?php
/**
 * 引导 Yii2，调用 Task::getResultData() 生成正确结果，
 * 然后写回 rf_addon_tutor_task.results 字段。
 *
 * 用法：php fix_results.php 160
 */

require_once '/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/vendor/yiisoft/yii2/Yii.php';

// -------- 最小 Yii2 引导（只配 db，不用完整 config）--------
$db = new \yii\db\Connection([
    'dsn'       => 'mysql:host=127.0.0.1;port=8889;dbname=yixiaoai',
    'username'   => 'root',
    'password'   => 'root',
    'charset'    => 'utf8mb4',
    'enableSchemaCache' => false,
]);
\Yii::$app = new \yii\console\Application([
    'id'       => 'temp',
    'basePath' => __DIR__,
    'components' => [
        'db' => $db,
    ],
]);

// -------- 加载 Task 模型 --------
use addons\TutorPro\common\models\Task;

$id = intval($argv[1] ?? 160);
$task = Task::findOne($id);
if (!$task) {
    echo "Task #$id not found\n";
    exit(1);
}

echo "Task #$id  task_id={$task->task_id}\n";
echo "standard_result length=" . strlen($task->standard_result) . "\n";
echo "results        length=" . strlen($task->results) . "\n\n";

// -------- 调用 getResultData() 重新生成 ----------
$newResults = $task->getResultData();
if (!is_array($newResults) {
    echo "getResultData() did not return array\n";
    exit(1);
}

echo "New results: " . count($newResults['questions'] ?? []) . " questions\n";

// ------- 写回数据库 ------
$json = json_encode($newResults, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
$task->results = $json;
$ok = $task->save(false, ['results', 'updated_at']);
echo $ok ? "OK: results 字段已更新\n" : "SAVE FAILED\n";

// ------- 验证前3题 ------
echo "\n=== 验证前3题 ===\n";
foreach (array_slice($newResults['questions'] ?? [], 0, 4) as $q) {
    printf(
        "  num=%-4s  SA=%-12s  CA=%-12s  is_correct=%s\n",
        $q['num'] ?? '?',
        $q['student_answer'] ?? 'N/A',
        $q['correct_answer'] ?? 'N/A',
        var_export($q['is_correct'], true)
    );
}
