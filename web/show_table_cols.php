<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../common/config/bootstrap.php';
$config = require __DIR__ . '/api/config/main.php';
new yii\web\Application($config);

$pdo = Yii::$app->db->pdo;

// 显示表结构
echo "=== rf_addon_tutor_task 表结构 ===\n";
$r = $pdo->query("DESCRIBE rf_addon_tutor_task");
while($row=$r->fetch(PDO::FETCH_NUM)) echo $row[0] . " " . $row[1] . " " . $row[2] . "\n";

echo "\n=== 最新任务示例 ===\n";
$r = $pdo->query("SELECT * FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 3");
while($row=$r->fetch(PDO::FETCH_ASSOC)) {
    echo json_encode($row, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
}
