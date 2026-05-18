<?php
/**
 * 调试脚本：直接测试批改结果显示
 * 访问：http://yixiaoai:8888/debug_result.php
 */

// 加载 Yii2
require __DIR__ . '/web/index.php';

// 模拟登录用户（如果未登录）
if (Yii::$app->user->isGuest) {
    // 尝试查找一个有效用户
    $user = \common\models\member\Member::find()->one();
    if ($user) {
        Yii::$app->user->login($user);
        echo "<p>模拟登录用户: " . $user->username . " (ID: " . $user->id . ")</p>";
    }
}

$taskId = $_GET['taskId'] ?? 'task_1778835895_6008';

echo "<h2>调试 taskId: " . htmlspecialchars($taskId) . "</h2>";

// 1. 直接从数据库读取
echo "<h3>1. 数据库原始数据</h3>";
$db = Yii::$app->db;

$taskRow = $db->createCommand(
    "SELECT id, task_id, user_id, status, results, standard_result FROM rf_addon_tutor_task WHERE task_id = :tid",
    [':tid' => $taskId]
)->queryOne();

if (!$taskRow) {
    echo "<p style='color:red;'>任务不存在！</p>";
    
    // 列出所有任务
    $allTasks = $db->createCommand("SELECT task_id, user_id, status FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 10")->queryAll();
    echo "<h4>最近10个任务：</h4><ul>";
    foreach ($allTasks as $t) {
        echo "<li>{$t['task_id']} (user_id={$t['user_id']}, status={$t['status']})</li>";
    }
    echo "</ul>";
    exit;
}

echo "<p>任务存在！user_id={$taskRow['user_id']}, status={$taskRow['status']}</p>";
echo "<p>results 字段长度: " . strlen($taskRow['results']) . " 字节</p>";
echo "<p>standard_result 字段长度: " . strlen($taskRow['standard_result']) . " 字节</p>";

// 解析 results
$results = json_decode($taskRow['results'], true);
if ($results && isset($results['slots'])) {
    echo "<p style='color:green;'>✓ results 字段包含 slots（" . count($results['slots']) . " 个）</p>";
    
    echo "<table border='1' cellpadding='5' style='border-collapse:collapse;'>";
    echo "<tr><th>索引</th><th>num</th><th>stem</th><th>correct_answer</th><th>student_answer</th><th>is_correct</th></tr>";
    foreach ($results['slots'] as $i => $slot) {
        $ca = $slot['correct_answer'] ?? 'N/A';
        $sa = $slot['student_answer'] ?? 'N/A';
        $ic = $slot['is_correct'] ?? $slot['correct_result'] ?? 'N/A';
        $stem = mb_substr($slot['stem'] ?? '', 0, 30);
        echo "<tr><td>$i</td><td>" . ($slot['num'] ?? 'N/A') . "</td><td>$stem</td><td style='color:green;font-weight:bold;'>$ca</td><td>$sa</td><td>$ic</td></tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color:orange;'>results 字段没有 slots，需要转换</p>";
}

// 2. 测试 getResultData()
echo "<h3>2. 测试 Task::getResultData()</h3>";
$task = \addons\TutorPro\common\models\Task::findOne(['task_id' => $taskId]);
if ($task) {
    $resultData = $task->getResultData();
    echo "<p>getResultData() 返回结果：</p>";
    echo "<pre style='background:#f5f5f5;padding:10px;max-height:400px;overflow:auto;'>";
    echo htmlspecialchars(json_encode($resultData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    echo "</pre>";
} else {
    echo "<p style='color:red;'>Task 模型找不到记录！</p>";
}

echo "<hr><p><a href='/'>返回首页</a></p>";
