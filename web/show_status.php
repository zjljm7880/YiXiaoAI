<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../common/config/bootstrap.php';
$config = require __DIR__ . '/api/config/main.php';
new yii\web\Application($config);

$pdo = Yii::$app->db->pdo;

echo "总任务: " . $pdo->query("SELECT COUNT(*) FROM rf_addon_tutor_task")->fetchColumn() . "\n";

echo "status统计:\n";
$r = $pdo->query("SELECT status, COUNT(*) as c FROM rf_addon_tutor_task GROUP BY status");
while($row=$r->fetch()) echo "  " . $row[0] . ": " . $row[1] . "\n";

echo "submit_status统计:\n";
$r = $pdo->query("SELECT submit_status, COUNT(*) as c FROM rf_addon_tutor_task GROUP BY submit_status");
while($row=$r->fetch()) echo "  " . ($row[0] ?: 'NULL') . ": " . $row[1] . "\n";

echo "result_status统计:\n";
$r = $pdo->query("SELECT result_status, COUNT(*) as c FROM rf_addon_tutor_task GROUP BY result_status");
while($row=$r->fetch()) echo "  " . ($row[0] ?: 'NULL') . ": " . $row[1] . "\n";

echo "\n最新10个任务:\n";
$r = $pdo->query("SELECT task_id, status, submit_status, result_status, created_at FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 10");
while($row=$r->fetch(PDO::FETCH_NUM)) echo implode(" | ", $row) . "\n";
