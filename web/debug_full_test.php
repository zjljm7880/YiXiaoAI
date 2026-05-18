<?php
/**
 * 完整调试测试
 */

header('Content-Type: text/html; charset=utf-8');

echo "<html><head><meta charset='utf-8'><title>完整调试测试</title></head><body>";
echo "<h2>百度 API 完整调试测试</h2>";

// ============================================
// 1. 检查 PHP 环境
// ============================================
echo "<h3>1. PHP 环境</h3>";
echo "<p>PHP Version: " . PHP_VERSION . "</p>";
echo "<p>cURL: " . (function_exists('curl_init') ? '✅ 支持' : '❌ 不支持') . "</p>";

// ============================================
// 2. 测试 Token 获取
// ============================================
echo "<h3>2. Token 获取测试</h3>";

$API_KEY = 'f8QLVzfvDK5qQKM4cFr29r1R';
$SECRET_KEY = 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi';

$token_url = 'https://aip.baidubce.com/oauth/2.0/token';
$params = http_build_query([
    'grant_type' => 'client_credentials',
    'client_id' => $API_KEY,
    'client_secret' => $SECRET_KEY,
]);

echo "<p>完整 URL: $token_url?grant_type=client_credentials&client_id=xxx&client_secret=xxx</p>";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $token_url . '?' . $params);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_0);
curl_setopt($ch, CURLOPT_HEADER, true);  // 包含响应头

$response = curl_exec($ch);
$header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
$body = substr($response, $header_size);
$headers = substr($response, 0, $header_size);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

echo "<p>HTTP Code: $httpCode</p>";
echo "<p>cURL Error: " . ($error ?: 'None') . "</p>";
echo "<h4>Response Headers:</h4>";
echo "<pre>" . htmlspecialchars($headers) . "</pre>";
echo "<h4>Response Body:</h4>";
echo "<pre>" . htmlspecialchars($body) . "</pre>";

$result = json_decode($body, true);

if ($httpCode === 200 && isset($result['access_token'])) {
    echo "<p style='color:green;'>✅ Token 获取成功!</p>";
    $token = $result['access_token'];
    echo "<p>Token: " . substr($token, 0, 40) . "...</p>";

    // ============================================
    // 3. 测试 correct_edu API
    // ============================================
    echo "<h3>3. correct_edu API 测试</h3>";

    // 找一张测试图片
    $uploads_dir = 'H:/phpstudy_pro/WWW/YiXiaoAi/web/uploads';
    $test_image = null;

    if (is_dir($uploads_dir)) {
        $files = glob($uploads_dir . '/*.{jpg,jpeg,png}', GLOB_BRACE);
        if (!empty($files)) {
            $test_image = $files[0];
            echo "<p>使用图片: " . basename($test_image) . "</p>";
        }
    }

    if ($test_image && file_exists($test_image)) {
        $image_data = file_get_contents($test_image);
        $base64_image = base64_encode($image_data);

        $create_url = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/create_task?access_token=' . $token;
        $post_data = json_encode([
            'image' => $base64_image,
            'only_split' => false,
        ]);

        echo "<p>API URL: https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/create_task?access_token=xxx</p>";

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $create_url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_0);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);

        $create_response = curl_exec($ch);
        $create_http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $create_error = curl_error($ch);
        curl_close($ch);

        echo "<p>HTTP Code: $create_http_code</p>";
        echo "<p>Response: " . htmlspecialchars($create_response) . "</p>";

        $create_result = json_decode($create_response, true);

        if (isset($create_result['error_code']) && $create_result['error_code'] !== 0) {
            echo "<p style='color:red;'>❌ API 错误: " . ($create_result['error_msg'] ?? json_encode($create_result)) . "</p>";
        } elseif (isset($create_result['result']['task_id'])) {
            echo "<p style='color:green;'>✅ 任务创建成功! Task ID: " . $create_result['result']['task_id'] . "</p>";

            // 轮询结果
            $task_id = $create_result['result']['task_id'];
            echo "<h4>开始轮询结果...</h4>";

            $get_url = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/get_result?access_token=' . $token;
            $get_post_data = json_encode(['task_id' => $task_id]);

            for ($i = 1; $i <= 15; $i++) {
                sleep(2);

                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $get_url);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_0);
                curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $get_post_data);

                $poll_response = curl_exec($ch);
                $poll_http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                $poll_result = json_decode($poll_response, true);
                $err_code = $poll_result['error_code'] ?? 'N/A';
                $err_msg = $poll_result['error_msg'] ?? '';
                $is_finished = $poll_result['isAllFinished'] ?? false;

                echo "<p>第 {$i} 次: error_code=$err_code, isAllFinished=" . ($is_finished ? 'true' : 'false');

                if ($is_finished) {
                    echo " <span style='color:green;'>[完成]</span></p>";
                    echo "<p>✅ 批改完成!</p>";
                    break;
                }

                if ($err_code == 1 && $err_msg === 'Pending') {
                    echo " [Pending]</p>";
                    continue;
                }

                if (($err_code == 0 || $err_code === '0') && !empty($poll_result['imageResults'])) {
                    echo " <span style='color:green;'>[完成-有数据]</span></p>";
                    echo "<p>✅ 批改完成!</p>";
                    break;
                }

                echo "</p>";

                if ($err_code != 1 && strval($err_code) != 'Pending' && $errCode !== 'Pending') {
                    echo "<p style='color:red;'>❌ 轮询失败: $err_msg</p>";
                    break;
                }
            }
        }
    } else {
        echo "<p style='color:orange;'>⚠️ 没有找到测试图片，跳过 API 测试</p>";
    }
} else {
    echo "<p style='color:red;'>❌ Token 获取失败!</p>";
    if (isset($result['error'])) {
        echo "<p>Error: " . ($result['error_description'] ?? $result['error']) . "</p>";
    }
}

echo "<hr>";
echo "<p style='color:gray'>测试完成: " . date('Y-m-d H:i:s') . "</p>";
echo "</body></html>";
