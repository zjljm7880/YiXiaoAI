<?php
/**
 * 配置初始化脚本
 * 
 * 运行：php H:/phpstudy_pro/WWW/YiXiaoAi/addons/TutorPro/scripts/init_config.php
 */

// 数据库配置
$dbHost = 'localhost';
$dbPort = '3306';
$dbName = 'yixiaoai';
$dbUser = 'root';
$dbPass = '123456';

echo "正在连接数据库...\n";

try {
    $pdo = new PDO("mysql:host=$dbHost;port=$dbPort;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "数据库连接成功\n\n";
    
    // 创建配置表
    echo "创建配置表...\n";
    $sql = "CREATE TABLE IF NOT EXISTS `rf_addon_tutor_config` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `key` varchar(100) NOT NULL,
        `value` text,
        `type` varchar(20) DEFAULT 'string',
        `description` varchar(255) DEFAULT NULL,
        `created_at` int(11) NOT NULL,
        `updated_at` int(11) NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `key` (`key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='TutorPro插件配置'";
    
    $pdo->exec($sql);
    echo "✓ 配置表创建成功\n";
    
    // 插入配置
    echo "\n插入配置数据...\n";
    
    $configs = [
        ['access_key_id', 'LTAI5tLp2v4kRX3qDuMCwKCa', '阿里云AccessKey ID'],
        ['access_key_secret', 'DbzT8!UyIdNvX?1ev2PlmT%KiWv0(RMq', '阿里云AccessKey Secret'],
        ['workspace_id', 'llm-qt990r3whgg134g1', '百炼业务空间ID'],
    ];
    
    $stmt = $pdo->prepare("INSERT INTO `rf_addon_tutor_config` (`key`, `value`, `type`, `description`, `created_at`, `updated_at`) 
        VALUES (:key, :value, 'string', :desc, UNIX_TIMESTAMP(), UNIX_TIMESTAMP())
        ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `updated_at` = UNIX_TIMESTAMP()");
    
    foreach ($configs as $config) {
        $stmt->execute([
            ':key' => $config[0],
            ':value' => $config[1],
            ':desc' => $config[2],
        ]);
        echo "✓ {$config[0]} = {$config[1]}\n";
    }
    
    echo "\n========================================\n";
    echo "配置初始化完成！\n";
    echo "========================================\n";
    echo "\n请访问后台管理页面测试 API：\n";
    echo "应用中心 -> 教师辅助系统 -> API测试\n";
    echo "\n或者直接在\"参数设置\" -> \"阿里云配置\"中查看配置状态\n";
    
} catch (PDOException $e) {
    echo "错误: " . $e->getMessage() . "\n";
    exit(1);
}
