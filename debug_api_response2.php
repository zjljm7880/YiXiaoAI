<?php
/**
 * 调试脚本：直接查看百度API返回的原始数据结构（带轮询）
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
    throw new Exception('获取百度Token失败: ' . $response);
}

// 轮询结果
function pollResult($accessToken, $taskId, $maxAttempts = 30) {
    for ($i = 0; $i < $maxAttempts; $i++) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, BAIDU_GET_RESULT_URL . '?access_token=' . $accessToken . '&task_id=' . $taskId);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $response = curl_exec($ch);
        curl_close($ch);
        
        $result = json_decode($response, true);
        
        if (isset($result['imageResults'])) {
            return $result;
        }
        
        $taskStatus = $result['result']['task_status'] ?? '';
        echo "Poll $i: status = $taskStatus\n";
        
        if ($taskStatus === 'Failed') {
            throw new Exception('任务失败: ' . json_encode($result));
        }
        
        sleep(1);
    }
    
    throw new Exception('轮询超时');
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

$mimeType = mime_content_type($imagePath);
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
    echo "Task created: $taskId, polling...\n";
    $data = pollResult($accessToken, $taskId);
}

// 分析结构
echo "\n=== Analyzing imageResults ===\n";
$imageResults = $data['imageResults'];
echo "Count: " . count($imageResults) . "\n";

$firstResult = $imageResults[0];
echo "First result keys: " . implode(', ', array_keys($firstResult)) . "\n";

if (isset($firstResult['result'])) {
    $items = $firstResult['result'];
    echo "Items count: " . count($items) . "\n\n";
    
    // 输出前5个item的详细结构
    foreach (array_slice($items, 0, 5) as $idx => $item) {
        echo "=== Item $idx ===\n";
        echo "Keys: " . implode(', ', array_keys($item)) . "\n";
        echo "correctResult: " . ($item['correctResult'] ?? 'N/A') . "\n";
        echo "type: " . ($item['type'] ?? 'N/A') . "\n";
        echo "question (first 200 chars): " . mb_substr($item['question'] ?? 'N/A', 0, 200) . "\n";
        echo "reason (first 800 chars): " . mb_substr($item['reason'] ?? 'N/A', 0, 800) . "\n\n";
        
        if (isset($item['slot'])) {
            echo "--- Slots (count: " . count($item['slot']) . ") ---\n";
            foreach (array_slice($item['slot'], 0, 2) as $sidx => $slot) {
                echo "Slot $sidx keys: " . implode(', ', array_keys($slot)) . "\n";
                echo "  correctResult: " . ($slot['correctResult'] ?? 'N/A') . "\n";
                echo "  studentAnswer: " . ($slot['studentAnswer'] ?? 'N/A') . "\n";
                echo "  correctAnswer: " . ($slot['correctAnswer'] ?? 'N/A') . "\n";
                echo "  reason (first 500): " . mb_substr($slot['reason'] ?? 'N/A', 0, 500) . "\n\n";
            }
        }
    }
}
