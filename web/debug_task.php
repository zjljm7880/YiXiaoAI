<?php
/**
 * 任务诊断页面
 * 访问：http://yixiaoai/debug_task.php?id=task_1777510630_8419
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';

// 加载配置
$commonConfig = require __DIR__ . '/../common/config/main.php';
$config = yii\helpers\ArrayHelper::merge(
    $commonConfig,
    [
        'class' => 'yii\web\Application',
        'id' => 'debug',
        'basePath' => __DIR__ . '/..',
        'components' => [
            'request' => [
                'enableCookieValidation' => false,
                'enableCsrfValidation' => false,
            ],
            'user' => [
                'class' => 'yii\web\User',
                'identityClass' => 'common\models\User',
                'enableAutoLogin' => false,
            ],
        ],
    ]
);
$application = new yii\web\Application($config);

$id = $_GET['id'] ?? '';
$action = $_GET['action'] ?? '';

header('Content-Type: text/html; charset=utf-8');
echo "<h1>任务诊断</h1>\n";

if (empty($id)) {
    echo "<p>用法：<code>?id=task_xxx</code></p>";
    Yii::$app->end();
}

// 连接数据库
$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// 获取任务信息
$stmt = $pdo->prepare('SELECT * FROM rf_addon_tutor_task WHERE task_id = ?');
$stmt->execute([$id]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    echo "<p style='color:red'>任务不存在：{$id}</p>";
    Yii::$app->end();
}

echo "<h2>任务信息</h2>";
echo "<p><strong>task_id:</strong> {$task['task_id']}</p>";
echo "<p><strong>status:</strong> {$task['status']}</p>";
echo "<p><strong>submit_status:</strong> " . ($task['submit_status'] ?? 'NULL') . "</p>";
echo "<p><strong>result_status:</strong> " . ($task['result_status'] ?? 'NULL') . "</p>";
echo "<p><strong>retry_count:</strong> {$task['retry_count']}</p>";
echo "<p><strong>created_at:</strong> " . date('Y-m-d H:i:s', $task['created_at']) . "</p>";
echo "<p><strong>updated_at:</strong> " . date('Y-m-d H:i:s', $task['updated_at']) . "</p>";

echo "<h2>API数据</h2>";
echo "<p><strong>raw_correct:</strong> " . (empty($task['raw_correct']) ? '空' : '有数据(' . strlen($task['raw_correct']) . '字节)') . "</p>";
echo "<p><strong>raw_paper_cut:</strong> " . (empty($task['raw_paper_cut']) ? '空' : '有数据(' . strlen($task['raw_paper_cut']) . '字节)') . "</p>";
echo "<p><strong>raw_paddle_vl:</strong> " . (empty($task['raw_paddle_vl']) ? '空' : '有数据(' . strlen($task['raw_paddle_vl']) . '字节)') . "</p>";
echo "<p><strong>raw_doc_analysis:</strong> " . (empty($task['raw_doc_analysis']) ? '空' : '有数据(' . strlen($task['raw_doc_analysis']) . '字节)') . "</p>";
echo "<p><strong>results:</strong> " . (empty($task['results']) ? '空' : '有数据(' . strlen($task['results']) . '字节)') . "</p>";

// 检查图片文件
echo "<h2>图片文件</h2>";
$images = json_decode($task['images'], true);
if (!empty($images) && is_array($images)) {
    foreach ($images as $idx => $img) {
        $fullPath = 'H:/phpstudy_pro/WWW/YiXiaoAi/web/' . ltrim($img, '/');
        $exists = file_exists($fullPath);
        echo "<p>[{$idx}] {$img} - " . ($exists ? '<span style="color:green">存在</span>' : '<span style="color:red">不存在</span>') . "</p>";
    }
} else {
    echo "<p>无图片数据</p>";
}

// 操作按钮
echo "<h2>操作</h2>";
echo "<p><a href='?id={$id}&action=reset' onclick='return confirm(\"确认重置任务状态？\")'>重置任务状态（设为pending）</a></p>";
echo "<p><a href='?id={$id}&action=reprocess' onclick='return confirm(\"确认重新处理任务？\")'>重新处理任务</a></p>";

// 执行操作
if ($action === 'reset') {
    $pdo->prepare('UPDATE rf_addon_tutor_task SET status = "pending", retry_count = 0, updated_at = ? WHERE task_id = ?')->execute([time(), $id]);
    echo "<p style='color:green'>任务状态已重置为 pending</p>";
    echo "<script>setTimeout(function(){window.location.href='?id={$id}';}, 1000);</script>";
}

if ($action === 'reprocess') {
    // 推送任务到队列
    try {
        $job = new \addons\TutorPro\common\jobs\ProcessCorrectionJob(['taskId' => $id]);
        Yii::$app->queue->push($job);
        echo "<p style='color:green'>任务已推送到队列</p>";
    } catch (\Exception $e) {
        echo "<p style='color:red'>推送失败：" . $e->getMessage() . "</p>";
    }
}

echo "<hr><p><a href='?'>返回</a></p>";

Yii::$app->end();
