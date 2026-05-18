<?php
/**
 * 使用 curl 直接测试 API
 */
$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
$stmt = $pdo->query("SELECT value FROM rf_addon_tutor_config WHERE `key` = 'dashscope_api_key'");
$row = $stmt->fetch(PDO::FETCH_ASSOC);
$apiKey = $row ? $row['value'] : '';

echo "API Key: " . substr($apiKey, 0, 15) . "...\n\n";

// 创建一个真实的测试图片
$img = imagecreatetruecolor(400, 300);
$white = imagecolorallocate($img, 255, 255, 255);
$black = imagecolorallocate($img, 0, 0, 0);
imagefill($img, 0, 0, $white);
imagestring($img, 5, 50, 50, "Math Homework Test", $black);
imagestring($img, 5, 50, 80, "Question 1: 1+1=?", $black);
imagestring($img, 5, 50, 110, "Student Answer: 2", $black);
imagestring($img, 5, 50, 140, "Question 2: 2+2=?", $black);
imagestring($img, 5, 50, 170, "Student Answer: 4", $black);

ob_start();
imagejpeg($img, null, 90);
$imageData = ob_get_clean();
imagedestroy($img);

$base64 = 'data:image/jpeg;base64,' . base64_encode($imageData);
echo "Base64 长度: " . strlen($base64) . " 字符\n\n";

// 测试 API
$endpoint = 'https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions';

$body = json_encode([
    'model' => 'qwen-vl-plus',
    'messages' => [
        [
            'role' => 'user',
            'content' => [
                [
                    'type' => 'text',
                    'text' => '你是一位专业的数学老师。请批改这张数学作业图片。识别每一道题目，判断学生答案是否正确。请以JSON格式返回结果：{"questions": [{"question_num": 1, "student_answer": "...", "is_correct": true/false, "correct_answer": "...", "solution": "...", "knowledge_points": ["..."], "confidence": 0.95}]}'
                ],
                [
                    'type' => 'image_url',
                    'image_url' => ['url' => $base64]
                ]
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
curl_setopt($ch, CURLOPT_TIMEOUT, 60);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $httpCode\n\n";

$result = json_decode($response, true);
if ($httpCode === 200 && isset($result['choices'][0]['message']['content'])) {
    echo "✅ API 调用成功!\n\n";
    $content = $result['choices'][0]['message']['content'];
    echo "响应内容:\n";
    echo $content . "\n";
} else {
    echo "❌ API 调用失败\n";
    echo "响应: $response\n";
}
