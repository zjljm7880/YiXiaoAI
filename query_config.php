<?php
/**
 * 查询数据库中的配置
 */
$host = '127.0.0.1';
$dbname = 'yixiaoai';
$username = 'yixiao';
$password = '402203';

try {
    $pdo = new PDO("mysql:host={$host};dbname={$dbname};charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 查询 TutorPro 配置表
    echo "=== rf_addon_tutor_config 表结构 ===\n";
    $stmt = $pdo->query("DESCRIBE rf_addon_tutor_config");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($columns as $col) {
        echo "- {$col['Field']}: {$col['Type']}\n";
    }

    echo "\n=== rf_addon_tutor_config 所有配置 ===\n";
    $stmt = $pdo->query("SELECT * FROM rf_addon_tutor_config");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($rows)) {
        echo "没有配置数据\n";
    } else {
        foreach ($rows as $r) {
            echo "name: {$r['name']}\n";
            echo "value: " . substr($r['value'], 0, 100) . (strlen($r['value']) > 100 ? '...' : '') . "\n";
            echo "---\n";
        }
    }

    // 也查询 common_addons_config
    echo "\n=== rf_common_addons_config 相关配置 ===\n";
    $stmt = $pdo->query("SELECT * FROM rf_common_addons_config WHERE name LIKE '%TutorPro%' OR name LIKE '%tutor%'");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        echo "name: {$r['name']}\n";
        echo "value: " . substr($r['value'], 0, 100) . (strlen($r['value']) > 100 ? '...' : '') . "\n";
        echo "---\n";
    }

} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
