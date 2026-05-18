<?php
/**
 * 调试脚本：查看轮询返回的原始数据
 */

// 配置
define('BAIDU_API_KEY', 'f8QLVzfvDK5qQKM4cFr29r1R');
define('BAIDU_SECRET_KEY', 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi');
define('BAIDU_TOKEN_URL', 'https://aip.baidubce.com/oauth/2.0/token');
define('BAIDU_CREATE_TASK_URL', 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/create_task');
define('BAIDU_GET_RESULT_URL', 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/get_result');

// 获取token
function getBaiduAccessToken() {
    $cacheFile = __DIR__ . '/runtime/baidu_token_cache.json';
    $cacheExpiry = 30 * 24 * 60 * 60;
    if (file_exists($cacheFile)) {
        $cache = json_decode(file_get_contents($cacheFile), true);
        if ($cache && isset($cache['expires_at']) && $cache['expires_at'] > time()) {
            return $cache['access_token'];
        }
    }
    
    $response = file_get_contents(BAIDU_TOKEN_URL . '?grant_type=client_credentials&client_id=' . BAIDU_API_KEY . '&client_secret=' . BAIDU_SECRET_KEY);
    $result = json_decode($response, true);
    
    if (isset($result['access_token'])) {
        file_put_contents($cacheFile, json_encode([
            'access_token' => $result['access_token'],
            'expires_at' => time() + $cacheExpiry
        ]));
        return $result['access_token'];
    }
    throw new Exception('获取百度Token失败');
}

// 获取测试图片
$webroot = 'H:/phpstudy_pro/WWW/YiXiaoAi/web';
$testImages = glob($webroot . '/uploads/corrected/*.jpg');
if (empty($testImages)) {
    $testImages = glob($webroot . '/uploads/corrected/*.png');
}
if (empty($testImages)) {
    echo "No test images found\n";
    return;
}

$imagePath = $testImages[0];
echo "Using image: " . basename($imagePath) . "\n";

$imageBase64 = base64_encode(file_get_contents($imagePath));

try {
    $accessToken = getBaiduAccessToken();
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    return;
}

// 创建任务
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, BAIDU_CREATE_TASK_URL . '?access_token=' . $accessToken);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'image' => $imageBase64,
    'only_split' => false,
]));

$response = curl_exec($ch);
curl_close($ch);

$result = json_decode($response, true);

if (isset($result['error_code'])) {
    echo "API Error: " . ($result['error_msg'] ?? json_encode($result)) . "\n";
    return;
}

if (isset($result['imageResults'])) {
    echo "Synchronous response\n";
    $data = $result;
} else {
    $taskId = $result['result']['task_id'];
    echo "Task created: $taskId\n";
    
    // 轮询一次，查看原始返回
    sleep(3);
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, BAIDU_GET_RESULT_URL . '?access_token=' . $accessToken . '&task_id=' . $taskId);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $response = curl_exec($ch);
    curl_close($ch);
    
    // 直接输出原始JSON
    echo "\n=== Poll raw response ===\n";
    echo $response . "\n\n";
    
    $data = json_decode($response, true);
    echo "Decoded keys: " . implode(', ', array_keys($data)) . "\n";
    
    if (isset($data['result'])) {
        echo "Result keys: " . implode(', ', array_keys($data['result'])) . "\n";
        echo "task_status: " . ($data['result']['task_status'] ?? 'N/A') . "\n";
        echo "task_result: " . json_encode($data['result']['task_result'] ?? 'N/A', JSON_UNESCAPED_UNICODE) . "\n";
    }
}
