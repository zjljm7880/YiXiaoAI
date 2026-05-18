<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');

// 查看 rf_common_config_value 表结构
echo "=== rf_common_config_value 表结构 ===\n";
$stmt = $pdo->query("DESCRIBE rf_common_config_value");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));

// 查询包含 api、key、secret、dashscope 的配置
echo "\n=== 查询包含 api/key/secret 的配置 ===\n";
$stmt = $pdo->query("SELECT * FROM rf_common_config_value WHERE 1=1 LIMIT 10");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));

// 查看 TutorPro 的 addon_name 是什么
echo "\n=== rf_common_addons 表结构 ===\n";
$stmt = $pdo->query("DESCRIBE rf_common_addons");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));

// 查看已安装的插件
echo "\n=== 已安装的插件 ===\n";
$stmt = $pdo->query("SELECT * FROM rf_common_addons WHERE status = 1");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
