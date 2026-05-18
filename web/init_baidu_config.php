<?php
/**
 * 插入百度API配置 - 使用PDO直接连接
 */
try {
    // 直接连接数据库（与YiXiaoAi相同的数据库）
    $dsn = 'mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4';
    $username = 'root';
    $password = '402203';
    
    $pdo = new PDO($dsn, $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "数据库连接成功\n\n";
    
    $time = time();
    $configs = [
        ['key' => 'baidu_app_id', 'value' => '7649374', 'desc' => '百度AI应用AppID'],
        ['key' => 'baidu_api_key', 'value' => 'f8QLVzfvDK5qQKM4cFr29r1R', 'desc' => '百度API Key'],
        ['key' => 'baidu_secret_key', 'value' => 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi', 'desc' => '百度Secret Key'],
    ];
    
    foreach ($configs as $cfg) {
        $sql = "INSERT INTO rf_addon_tutor_config (`key`, `value`, `type`, `description`, `created_at`, `updated_at`) 
                VALUES (:key, :value, 'string', :desc, :time, :time)
                ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `updated_at` = VALUES(`updated_at`)";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':key' => $cfg['key'],
            ':value' => $cfg['value'],
            ':desc' => $cfg['desc'],
            ':time' => $time,
        ]);
        
        echo "✓ {$cfg['key']}\n";
    }
    
    echo "\n验证结果:\n";
    $stmt = $pdo->query("SELECT * FROM rf_addon_tutor_config WHERE `key` LIKE 'baidu%'");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($rows)) {
        echo "没有找到百度配置！\n";
    } else {
        foreach ($rows as $row) {
            echo "- {$row['key']}: {$row['value']}\n";
        }
    }
    
} catch (PDOException $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
