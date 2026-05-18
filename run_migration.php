<?php
/**
 * 执行迁移添加 raw_paddle_vl 字段
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

$config = [
    'host' => '127.0.0.1',
    'port' => 3306,
    'database' => 'yixiaoai',
    'username' => 'root',
    'password' => '402203',
    'charset' => 'utf8mb4',
];

try {
    $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['database']};charset={$config['charset']}";
    $pdo = new PDO($dsn, $config['username'], $config['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET NAMES utf8mb4");
    
    echo "执行迁移: 添加 raw_paddle_vl 字段\n";
    echo str_repeat("=", 60) . "\n\n";
    
    // 检查字段是否存在
    $stmt = $pdo->query("SHOW COLUMNS FROM rf_addon_tutor_task LIKE 'raw_paddle_vl'");
    $exists = $stmt->fetch();
    
    if (!$exists) {
        // 添加字段
        $sql = "ALTER TABLE rf_addon_tutor_task ADD COLUMN raw_paddle_vl LONGTEXT COMMENT 'PaddleVL文档解析原始数据' AFTER raw_handwriting";
        $pdo->exec($sql);
        echo "✓ 已添加字段: raw_paddle_vl (LONGTEXT)\n";
    } else {
        echo "字段 raw_paddle_vl 已存在\n";
    }
    
    // 验证
    echo "\n验证表结构：\n";
    $stmt = $pdo->query("SHOW COLUMNS FROM rf_addon_tutor_task LIKE 'raw_%'");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($columns as $col) {
        echo "  - {$col['Field']} ({$col['Type']})\n";
    }
    
    echo "\n✓ 迁移完成！\n";
    
} catch (PDOException $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
