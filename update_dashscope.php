<?php
/**
 * 更新数据库配置 - 添加 DashScope API Key
 */
$config = [
    'host' => '127.0.0.1',
    'database' => 'yixiaoai',
    'username' => 'yixiao',
    'password' => '402203',
];

try {
    $pdo = new PDO(
        "mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4",
        $config['username'],
        $config['password']
    );
    
    // 插入 DashScope API Key
    $stmt = $pdo->prepare("
        INSERT INTO rf_addon_tutor_config (`key`, value, type, description, created_at, updated_at)
        VALUES ('dashscope_api_key', :value, 'string', '通义千问 DashScope API Key', NOW(), NOW())
        ON DUPLICATE KEY UPDATE value = :value, updated_at = NOW()
    ");
    
    $apiKey = 'sk-0aa7af106418470b8e06d7693a80709b';
    $stmt->execute(['value' => $apiKey]);
    
    echo "✅ DashScope API Key 已更新！\n";
    echo "Key: dashscope_api_key\n";
    echo "Value: " . substr($apiKey, 0, 10) . "***\n";
    
    // 验证
    $stmt = $pdo->query("SELECT * FROM rf_addon_tutor_config WHERE `key` = 'dashscope_api_key'");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        echo "\n验证成功！配置已保存到数据库。\n";
    }
    
} catch (PDOException $e) {
    echo "❌ 错误: " . $e->getMessage() . "\n";
}
