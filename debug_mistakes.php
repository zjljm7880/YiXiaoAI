<?php
require 'vendor/autoload.php';

$dsn = 'mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4';
$pdo = new PDO($dsn, 'yixiao', '402203');

// 查询马军玉兰的错题
$stmt = $pdo->query("SELECT * FROM rf_addon_tutor_mistake WHERE student_id=9 LIMIT 2");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "=== 马军玉兰前2条错题 ===\n";
foreach ($rows as $i => $row) {
    echo "\n--- 记录 $i ---\n";
    foreach ($row as $key => $val) {
        $display = strlen($val) > 50 ? substr($val, 0, 50) . '...' : $val;
        echo "$key: " . json_encode($display, JSON_UNESCAPED_UNICODE) . "\n";
    }
}
