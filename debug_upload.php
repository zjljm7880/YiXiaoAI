<?php
/**
 * 调试上传流程 - 直接测试
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/common/config/bootstrap.php';

$config = require __DIR__ . '/common/config/main-local.php';
Yii::$app = new yii\web\Application($config);

// 引入必要的类
require __DIR__ . '/addons/TutorPro/common/models/Config.php';
require __DIR__ . '/addons/TutorPro/common/services/EduTutorService.php';
require __DIR__ . '/addons/TutorPro/common/services/AligenieService.php';
require __DIR__ . '/addons/TutorPro/common/services/CorrectionService.php';
require __DIR__ . '/addons/TutorPro/common/services/OssService.php';

echo "=== 调试上传流程 ===\n\n";

// 检查 API Key
echo "1. API Key 检查\n";
$apiKey = EduTutorService::getApiKey();
echo "   API Key: " . (empty($apiKey) ? '❌ 为空' : '✅ ' . substr($apiKey, 0, 15) . '...') . "\n";

// 检查 OSS
echo "\n2. OSS 检查\n";
$ossService = new OssService();
echo "   OSS 已配置: " . ($ossService->isConfigured() ? '✅' : '❌ (将使用Base64)') . "\n";

// 测试批改
echo "\n3. 测试 AligenieService\n";

// 创建一个真实的测试图片（足够大的）
$img = imagecreatetruecolor(200, 200);
$white = imagecolorallocate($img, 255, 255, 255);
$black = imagecolorallocate($img, 0, 0, 0);
imagefill($img, 0, 0, $white);

// 画一个简单的图形
imagestring($img, 5, 50, 90, "1+1=?", $black);
imagestring($img, 5, 50, 110, "Answer: 2", $black);

// 保存到临时文件
$tmpFile = tempnam(sys_get_temp_dir(), 'test_') . '.jpg';
imagejpeg($img, $tmpFile, 90);
imagedestroy($img);

echo "   测试图片: $tmpFile\n";
echo "   文件大小: " . filesize($tmpFile) . " bytes\n";

// 读取并转为 Base64
$content = file_get_contents($tmpFile);
$base64 = 'data:image/jpeg;base64,' . base64_encode($content);
echo "   Base64 长度: " . strlen($base64) . " 字符\n";

// 直接测试 API
echo "\n4. 直接测试 API 调用\n";
try {
    $aligenie = new AligenieService();
    $result = $aligenie->correctHomework($base64, 'math', 7);
    
    echo "   调用结果:\n";
    print_r($result);
} catch (Exception $e) {
    echo "   ❌ 异常: " . $e->getMessage() . "\n";
    echo "   文件: " . $e->getFile() . ":" . $e->getLine() . "\n";
}

// 清理
unlink($tmpFile);

echo "\n=== 调试完成 ===\n";
