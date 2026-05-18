<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
$stmt = $pdo->query("SELECT * FROM rf_addon_tutor_config");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "=== rf_addon_tutor_config 表内容 ===\n";
foreach ($rows as $row) {
    echo "key: {$row['key']}\n";
    echo "value: " . substr($row['value'], 0, 30) . "...\n";
    echo "---\n";
}
