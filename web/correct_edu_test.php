<?php
/**
 * 百度智能作业批改 API - 按照官方文档实现
 * 
 * 官方文档地址: https://ai.baidu.com/document/OCR/dy-OCR-API/online
 * 
 * API 地址:
 * - 提交请求: https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/create_task
 * - 获取结果: https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/get_result
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: text/html; charset=utf-8');

echo "<html><head><meta charset='utf-8'><title>智能作业批改测试</title></head><body>";
echo "<h2>百度智能作业批改 API 测试</h2>";

// ============================================
// 配置
// ============================================
$API_KEY = 'f8QLVzfvDK5qQKM4cFr29r1R';
$SECRET_KEY = 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi';

echo "<h3>1. 配置信息</h3>";
echo "<p>API Key: " . substr($API_KEY, 0, 10) . "...</p>";

// ============================================
// 获取 Access Token
// ============================================
echo "<h3>2. 获取 Access Token</h3>";

$token_url = 'https://aip.baidubce.com/oauth/2.0/token';
$token_params = http_build_query([
    'grant_type' => 'client_credentials',
    'client_id' => $API_KEY,
    'client_secret' => $SECRET_KEY,
]);

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $token_url . '?' . $token_params);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_0); // 强制 HTTP 1.0

$token_response = curl_exec($ch);
$token_http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);

if ($token_http_code !== 200) {
    echo "<p style='color:red'>❌ Token 获取失败! HTTP Code: $token_http_code</p>";
    echo "<p>Response: $token_response</p>";
    echo "</body></html>";
    exit;
}

$token_data = json_decode($token_response, true);
$access_token = $token_data['access_token'] ?? '';

if (empty($access_token)) {
    echo "<p style='color:red'>❌ Token 为空! Response: $token_response</p>";
    echo "</body></html>";
    exit;
}

echo "<p style='color:green'>✅ Token 获取成功</p>";
echo "<p>Token: " . substr($access_token, 0, 30) . "...</p>";

// ============================================
// 查找测试图片
// ============================================
echo "<h3>3. 准备测试图片</h3>";

$uploads_dir = 'H:/phpstudy_pro/WWW/YiXiaoAi/web/uploads';
$test_image = null;

if (is_dir($uploads_dir)) {
    $files = glob($uploads_dir . '/*.{jpg,jpeg,png}', GLOB_BRACE);
    if (!empty($files)) {
        $test_image = $files[0];
        echo "<p>使用图片: " . basename($test_image) . "</p>";
    }
}

if (!$test_image || !file_exists($test_image)) {
    echo "<p style='color:red'>❌ 没有找到测试图片</p>";
    echo "</body></html>";
    exit;
}

// ============================================
// 提交批改请求
// ============================================
echo "<h3>4. 提交批改请求 (create_task)</h3>";

$image_data = file_get_contents($test_image);
$base64_image = base64_encode($image_data);

// 注意：官方文档说"base64编码后进行urlencode"，但实际测试不需要 urlencode！
// urlencode 会导致 "image format error"
$base64_image_raw = $base64_image;

$create_url = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/create_task?access_token=' . $access_token;

// 构造请求体 - 按照官方文档（不使用 urlencode）
$post_data = json_encode([
    'image' => $base64_image_raw,
    'only_split' => false,  // 完整批改，不是仅切题
]);

echo "<p>URL: $create_url</p>";
echo "<p>POST Data (base64截断): " . substr($post_data, 0, 100) . "...</p>";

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
curl_close($ch);

echo "<p>HTTP Code: $create_http_code</p>";
echo "<p>Response: $create_response</p>";

$create_result = json_decode($create_response, true);

if (isset($create_result['error_code']) && $create_result['error_code'] !== 0 && $create_result['error_code'] !== '0') {
    echo "<p style='color:red'>❌ API 错误!</p>";
    echo "<p>error_code: " . $create_result['error_code'] . "</p>";
    echo "<p>error_msg: " . ($create_result['error_msg'] ?? 'N/A') . "</p>";
    
    // 显示详细错误信息
    if ($create_result['error_code'] == 216630) {
        echo "<p style='color:orange'>⚠️ 错误码 216630 = Access Token 无权访问此接口</p>";
        echo "<p>请确认:</p>";
        echo "<ol>";
        echo "<li>该 API Key 是否开通了智能作业批改服务</li>";
        echo "<li>是否需要单独购买智能作业批改套餐</li>";
        echo "<li>检查百度智能云控制台 - 产品服务 - 智能作业批改</li>";
        echo "</ol>";
    }
    
    echo "</body></html>";
    exit;
}

if (!isset($create_result['result']['task_id'])) {
    echo "<p style='color:red'>❌ 响应中没有 task_id! Response: " . json_encode($create_result) . "</p>";
    echo "</body></html>";
    exit;
}

$task_id = $create_result['result']['task_id'];
echo "<p style='color:green'>✅ 任务创建成功!</p>";
echo "<p>Task ID: $task_id</p>";

// ============================================
// 轮询获取结果
// ============================================
echo "<h3>5. 轮询获取结果 (get_result)</h3>";

$get_url = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/get_result?access_token=' . $access_token;
$get_post_data = json_encode(['task_id' => $task_id]);

$max_polls = 30;
$poll_interval = 2;

echo "<p>开始轮询 (最多 $max_polls 次，间隔 $poll_interval 秒)...</p>";

for ($i = 1; $i <= $max_polls; $i++) {
    sleep($poll_interval);
    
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
        echo " <span style='color:green'>[完成]</span>";
        echo "</p>";
        
        // 解析结果
        echo "<h4>批改结果:</h4>";
        
        $image_results = $poll_result['imageResults'] ?? [];
        $total_questions = 0;
        $correct_count = 0;
        $wrong_count = 0;
        $unanswered_count = 0;
        
        foreach ($image_results as $img_result) {
            $paper_subject = $img_result['paperSubject'] ?? 'unknown';
            $subject_map = [
                'chinese' => '语文',
                'math' => '数学',
                'english' => '英语',
                'physics' => '物理',
                'chemistry' => '化学',
                'biology' => '生物',
                'history' => '历史',
                'geography' => '地理',
                'politics' => '政治',
            ];
            $subject_name = $subject_map[$paper_subject] ?? $paper_subject;
            
            echo "<p>学科: $subject_name</p>";
            
            $results = $img_result['result'] ?? [];
            foreach ($results as $q) {
                $total_questions++;
                $correct_result = $q['correctResult'] ?? 0;
                $question = $q['question'] ?? '';
                $slots = $q['slot'] ?? [];
                
                $status_text = '';
                $status_color = 'black';
                
                switch ($correct_result) {
                    case 0:
                        $status_text = '未批';
                        $status_color = 'gray';
                        break;
                    case 1:
                        $status_text = '正确';
                        $status_color = 'green';
                        $correct_count++;
                        break;
                    case 2:
                        $status_text = '错误';
                        $status_color = 'red';
                        $wrong_count++;
                        break;
                    case 3:
                        $status_text = '未作答';
                        $status_color = 'orange';
                        $unanswered_count++;
                        break;
                }
                
                echo "<div style='margin: 10px 0; padding: 10px; border: 1px solid #ccc;'>";
                echo "<p><strong>题目 " . $total_questions . "</strong> - <span style='color: $status_color;'>$status_text</span></p>";
                
                if (!empty($question)) {
                    echo "<p>题目内容: " . htmlspecialchars($question) . "</p>";
                }
                
                if (!empty($slots)) {
                    foreach ($slots as $slot) {
                        $slot_result = $slot['correctResult'] ?? 0;
                        $reason = $slot['reason'] ?? '';
                        
                        $slot_status = [0 => '未批', 1 => '正确', 2 => '错误', 3 => '未作答'];
                        echo "<p style='margin-left: 20px;'>作答区: " . ($slot_status[$slot_result] ?? '未知') . "</p>";
                        if (!empty($reason)) {
                            echo "<p style='margin-left: 20px; font-size: 12px; color: #666;'>原因: " . htmlspecialchars($reason) . "</p>";
                        }
                    }
                }
                
                echo "</div>";
            }
        }
        
        echo "<h4>统计:</h4>";
        echo "<ul>";
        echo "<li>总题数: $total_questions</li>";
        echo "<li style='color: green;'>正确: $correct_count</li>";
        echo "<li style='color: red;'>错误: $wrong_count</li>";
        echo "<li style='color: orange;'>未作答: $unanswered_count</li>";
        echo "</ul>";
        
        break;
    }
    
    if ($err_code != 1 && strval($err_code) != 'Pending' && $err_code !== 'Pending') {
        echo " <span style='color:red'>[错误]</span>";
        echo "</p>";
        echo "<p>错误信息: $err_msg</p>";
        break;
    }
    
    echo "</p>";
    
    // 如果不是 Pending 但也没完成，继续等待
    if ($err_code == 0 && !$is_finished) {
        // error_code=0 但 isAllFinished=false，继续等待
    }
}

// 最终状态
$stat_result = $poll_result['stat_result'] ?? [];
if (!empty($stat_result)) {
    echo "<h4>API 统计信息:</h4>";
    echo "<ul>";
    echo "<li>总题数: " . ($stat_result['all'] ?? 'N/A') . "</li>";
    echo "<li>已批改: " . ($stat_result['corrected'] ?? 'N/A') . "</li>";
    echo "<li>批改中: " . ($stat_result['correcting'] ?? 'N/A') . "</li>";
    echo "</ul>";
}

echo "<hr>";
echo "<p style='color:gray'>测试完成时间: " . date('Y-m-d H:i:s') . "</p>";
echo "</body></html>";
