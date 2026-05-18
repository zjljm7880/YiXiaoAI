<?php
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/common/config/bootstrap.php';
$config = require __DIR__ . '/api/config/main.php';
$app = new yii\web\Application($config);

$db = Yii::$app->db;
$row = $db->createCommand('SELECT id, details, questions, raw_correct FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1')->queryOne();

if ($row) {
    echo 'Task ID: ' . $row['id'] . PHP_EOL;
    echo PHP_EOL . '=== details ===' . PHP_EOL;
    $details = json_decode($row['details'], true);
    if ($details) {
        // 只显示第一道题的全部字段
        if (count($details) > 0) {
            echo json_encode($details[0], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }
    } else {
        echo 'JSON decode failed';
    }
}
