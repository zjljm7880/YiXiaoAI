<?php
/**
 * 配置并测试 DashScope API Key
 */
$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');

$apiKey = 'sk-0aa7af106418470b8e06d7693a80709b';

// 插入或更新 API Key 配置
echo "=== 配置 API Key ===\n";
try {
    // 检查是否已存在
    $stmt = $pdo->prepare("SELECT id FROM rf_addon_tutor_config WHERE `key` = 'dashscope_api_key'");
    $stmt->execute();
    $exists = $stmt->fetch();

    if ($exists) {
        $stmt = $pdo->prepare("UPDATE rf_addon_tutor_config SET `value` = ?, `updated_at` = ? WHERE `key` = 'dashscope_api_key'");
        $stmt->execute([$apiKey, time()]);
        echo "已更新 dashscope_api_key 配置\n";
    } else {
        $stmt = $pdo->prepare("INSERT INTO rf_addon_tutor_config (`key`, `value`, `type`, `description`, `created_at`, `updated_at`) VALUES ('dashscope_api_key', ?, 'text', 'DashScope API Key', ?, ?)");
        $stmt->execute([$apiKey, time(), time()]);
        echo "已插入 dashscope_api_key 配置\n";
    }
} catch (Exception $e) {
    echo "配置错误: " . $e->getMessage() . "\n";
}

// 测试 API 调用
echo "\n=== 测试 API 调用 ===\n";

$endpoint = 'https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions';

$body = json_encode([
    'model' => 'qwen-vl-plus',
    'messages' => [
        [
            'role' => 'user',
            'content' => [
                ['type' => 'text', 'text' => '请回复"API测试成功"']
            ]
        ]
    ],
    'temperature' => 0.1
]);

$headers = [
    'Authorization: Bearer ' . $apiKey,
    'Content-Type: application/json',
];

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $endpoint);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

if ($error) {
    echo "请求错误: $error\n";
} else {
    echo "HTTP 状态码: $httpCode\n";
    echo "响应内容: $response\n";
}
