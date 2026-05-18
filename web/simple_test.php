<?php
/**
 * Test correct_edu API - urlencode fix verification
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/../vendor/autoload.php';

// Read test image
$imagePath = 'H:/phpstudy_pro/WWW/YiXiaoAi/web/uploads/correction_task_1777270666_4463_0.jpg';
$imageContent = file_get_contents($imagePath);
$base64Data = base64_encode($imageContent);

echo "=== Image Info ===\n";
echo "Image size: " . strlen($imageContent) . " bytes\n";
echo "Base64 length: " . strlen($base64Data) . " characters\n\n";

// Get image dimensions
$imageInfo = @getimagesize($imagePath);
if ($imageInfo) {
    echo "Image size: {$imageInfo[0]} x {$imageInfo[1]} px\n";
    echo "Image type: {$imageInfo['mime']}\n\n";
}

// Get Access Token from database
$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
$stmt = $pdo->query("SELECT `key`, value FROM rf_addon_tutor_config WHERE `key` IN ('baidu_api_key', 'baidu_secret_key')");
$config = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $config[$row['key']] = $row['value'];
}

if (empty($config['baidu_api_key']) || empty($config['baidu_secret_key'])) {
    echo "ERROR: Baidu API credentials not found\n";
    exit(1);
}

echo "=== Getting Access Token ===\n";
$client = new GuzzleHttp\Client(['verify' => false]);  // Disable SSL verification
try {
    $response = $client->post('https://aip.baidubce.com/oauth/2.0/token', [
        'form_params' => [
            'grant_type' => 'client_credentials',
            'client_id' => $config['baidu_api_key'],
            'client_secret' => $config['baidu_secret_key'],
        ],
        'timeout' => 30,
    ]);
    $result = json_decode($response->getBody()->getContents(), true);
    if (isset($result['error'])) {
        echo "ERROR: {$result['error_description']}\n";
        exit(1);
    }
    $accessToken = $result['access_token'];
    echo "Access Token: " . substr($accessToken, 0, 30) . "...\n\n";
} catch (Exception $e) {
    echo "ERROR getting token: {$e->getMessage()}\n";
    exit(1);
}

$url = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/create_task?access_token=' . $accessToken;

// Test 1: without urlencode
echo "=== [Test 1] Without urlencode ===\n";
try {
    $response = $client->post($url, [
        'headers' => ['Content-Type' => 'application/json'],
        'json' => [
            'image' => $base64Data,
            'only_split' => false,
        ],
        'timeout' => 30,
    ]);
    $result = json_decode($response->getBody()->getContents(), true);
    if (isset($result['error_code'])) {
        echo "ERROR code: {$result['error_code']}\n";
        echo "ERROR message: {$result['error_msg']}\n";
    } else {
        echo "SUCCESS! task_id: " . ($result['result']['task_id'] ?? 'N/A') . "\n";
    }
} catch (Exception $e) {
    echo "Request failed: " . $e->getMessage() . "\n";
}

// Test 2: with urlencode
echo "\n=== [Test 2] With urlencode ===\n";
try {
    $response = $client->post($url, [
        'headers' => ['Content-Type' => 'application/json'],
        'json' => [
            'image' => urlencode($base64Data),
            'only_split' => false,
        ],
        'timeout' => 30,
    ]);
    $result = json_decode($response->getBody()->getContents(), true);
    if (isset($result['error_code'])) {
        echo "ERROR code: {$result['error_code']}\n";
        echo "ERROR message: {$result['error_msg']}\n";
    } else {
        echo "SUCCESS! task_id: " . ($result['result']['task_id'] ?? 'N/A') . "\n";
    }
} catch (Exception $e) {
    echo "Request failed: " . $e->getMessage() . "\n";
}

echo "\n=== Done ===\n";
