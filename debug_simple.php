<?php
// 简化版调试脚本
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "Starting...\n";

try {
    require 'H:/phpstudy_pro/WWW/YiXiaoAi/vendor/autoload.php';
    echo "Autoload OK\n";
    
    require 'H:/phpstudy_pro/WWW/YiXiaoAi/common/config/bootstrap.php';
    echo "Bootstrap OK\n";
    
    $config = require 'H:/phpstudy_pro/WWW/YiXiaoAi/api/config/main.php';
    echo "Config OK\n";
    
    $app = new yii\web\Application($config);
    echo "App created\n";
    
    // 直接使用 EduTutorService
    require_once 'H:/phpstudy_pro/WWW/YiXiaoAi/addons/TutorPro/common/services/EduTutorService.php';
    echo "Service loaded\n";
    
    // 获取测试图片
    $webroot = 'H:/phpstudy_pro/WWW/YiXiaoAi/web';
    $testImages = glob($webroot . '/uploads/corrected/*.jpg');
    if (empty($testImages)) {
        $testImages = glob($webroot . '/uploads/corrected/*.png');
    }
    
    if (empty($testImages)) {
        echo "No images found\n";
        exit;
    }
    
    $imagePath = $testImages[0];
    echo "Using: " . basename($imagePath) . "\n";
    
    $mimeType = mime_content_type($imagePath);
    $imageBase64 = 'data:' . $mimeType . ';base64,' . base64_encode(file_get_contents($imagePath));
    
    echo "Calling analyzeHomework...\n";
    $result = \addons\TutorPro\common\services\EduTutorService::analyzeHomework($imageBase64, 'math', 7, $imagePath);
    
    echo "Result received!\n";
    $questions = $result['questions'] ?? [];
    echo "Questions: " . count($questions) . "\n";
    
    // 显示第一道题
    if (!empty($questions)) {
        $q = $questions[0];
        echo "\nFirst question:\n";
        print_r($q);
    }
    
} catch (Exception $e) {
    echo "Exception: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
} catch (Error $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
