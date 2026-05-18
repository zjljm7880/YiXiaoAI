<?php
/**
 * 调试脚本：直接查看百度API返回的原始数据结构
 * 运行：php debug_api_response.php
 */

// 配置
define('BAIDU_API_KEY', 'f8QLVzfvDK5qQKM4cFr29r1R');
define('BAIDU_SECRET_KEY', 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi');
define('BAIDU_TOKEN_URL', 'https://aip.baidubce.com/oauth/2.0/token');
define('BAIDU_CREATE_TASK_URL', 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/create_task');

// 获取token
function getBaiduAccessToken() {
    $cacheFile = __DIR__ . '/runtime/baidu_token_cache.json';
    $cacheExpiry = 30 * 24 * 60 * 60; // 30天
    
    // 检查缓存
    if (file_exists($cacheFile)) {
        $cache = json_decode(file_get_contents($cacheFile), true);
        if ($cache && isset($cache['expires_at']) && $cache['expires_at'] > time()) {
            return $cache['access_token'];
        }
    }
    
    // 获取新token
    $response = file_get_contents(BAIDU_TOKEN_URL . '?grant_type=client_credentials&client_id=' . BAIDU_API_KEY . '&client_secret=' . BAIDU_SECRET_KEY);
    $result = json_decode($response, true);
    
    if (isset($result['access_token'])) {
        // 缓存token
        file_put_contents($cacheFile, json_encode([
            'access_token' => $result['access_token'],
            'expires_at' => time() + $cacheExpiry
        ]));
        return $result['access_token'];
    }
    
    throw new Exception('获取百度Token失败: ' . $response);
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

// 读取图片并转为 base64
$mimeType = mime_content_type($imagePath);
$imageBase64 = base64_encode(file_get_contents($imagePath));

// 获取token
try {
    $accessToken = getBaiduAccessToken();
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    return;
}

// 调用API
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
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$result = json_decode($response, true);

// 如果直接返回结果（同步模式）
if (isset($result['imageResults'])) {
    echo "Synchronous response received\n";
    $data = $result;
} elseif (isset($result['error_code'])) {
    echo "API Error: " . ($result['error_msg'] ?? json_encode($result)) . "\n";
    return;
} else {
    // 异步模式，需要轮询
    echo "Asynchronous mode, task_id: " . ($result['result']['task_id'] ?? 'N/A') . "\n";
    // 由于轮询需要时间，这里先输出异步响应的结构
    echo "Async response keys: " . implode(', ', array_keys($result)) . "\n";
    return;
}

// 分析imageResults结构
echo "\n=== imageResults analysis ===\n";
$imageResults = $data['imageResults'];
echo "Count: " . count($imageResults) . "\n";

$firstResult = $imageResults[0];
echo "First result keys: " . implode(', ', array_keys($firstResult)) . "\n";

if (isset($firstResult['result'])) {
    echo "\n=== First result's result (items) ===\n";
    $items = $firstResult['result'];
    echo "Items count: " . count($items) . "\n";
    
    // 输出前3个item的详细结构
    foreach (array_slice($items, 0, 3) as $idx => $item) {
        echo "\n=== Item $idx ===\n";
        echo "Keys: " . implode(', ', array_keys($item)) . "\n";
        echo "correctResult: " . ($item['correctResult'] ?? 'N/A') . "\n";
        echo "type: " . ($item['type'] ?? 'N/A') . "\n";
        echo "question: " . mb_substr($item['question'] ?? 'N/A', 0, 100) . "\n";
        echo "reason: " . mb_substr($item['reason'] ?? 'N/A', 0, 500) . "\n";
        
        if (isset($item['slot'])) {
            echo "\n--- Slots ---";
            foreach (array_slice($item['slot'], 0, 2) as $sidx => $slot) {
                echo "\nSlot $sidx keys: " . implode(', ', array_keys($slot)) . "\n";
                echo "  correctResult: " . ($slot['correctResult'] ?? 'N/A') . "\n";
                echo "  reason: " . mb_substr($slot['reason'] ?? 'N/A', 0, 500) . "\n";
                echo "  studentAnswer: " . ($slot['studentAnswer'] ?? 'N/A') . "\n";
                echo "  correctAnswer: " . ($slot['correctAnswer'] ?? 'N/A') . "\n";
            }
        }
    }
}
