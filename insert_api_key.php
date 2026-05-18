<?php
/**
 * 直接插入 API Key 配置
 */
$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');

// 查看 rf_addon_tutor_config 表结构
echo "=== rf_addon_tutor_config 表结构 ===\n";
$stmt = $pdo->query("DESCRIBE rf_addon_tutor_config");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));

// 插入 API Key 配置
echo "\n=== 插入 API Key 配置 ===\n";

// 提示：用户需要提供有效的 DashScope API Key
// API Key 格式：sk-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
$apiKey = 'sk-请在这里输入您的DashScope_API_KEY';

try {
    // 检查是否已存在
    $stmt = $pdo->prepare("SELECT id FROM rf_addon_tutor_config WHERE `key` = 'dashscope_api_key'");
    $stmt->execute();
    $exists = $stmt->fetch();

    if ($exists) {
        // 更新
        $stmt = $pdo->prepare("UPDATE rf_addon_tutor_config SET `value` = ? WHERE `key` = 'dashscope_api_key'");
        $stmt->execute([$apiKey]);
        echo "已更新 dashscope_api_key 配置\n";
    } else {
        // 插入
        $stmt = $pdo->prepare("INSERT INTO rf_addon_tutor_config (`key`, `value`, `type`, `description`) VALUES ('dashscope_api_key', ?, 'text', 'DashScope API Key')");
        $stmt->execute([$apiKey]);
        echo "已插入 dashscope_api_key 配置\n";
    }
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}

echo "\n请编辑此文件，将 \$apiKey 变量修改为您的实际 DashScope API Key，然后重新运行。\n";
echo "API Key 格式：sk-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx\n";
echo "获取地址：https://bailian.console.aliyun.com/\n";
