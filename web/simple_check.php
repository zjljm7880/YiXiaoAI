<?php
// 检查PHP错误
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

echo "PHP Error Check\n";
echo "error_reporting: " . error_reporting() . "\n";
echo "display_errors: " . (ini_get('display_errors') ? 'on' : 'off') . "\n\n";

// 尝试加载
try {
    require __DIR__ . '/../vendor/autoload.php';
    echo "autoload loaded\n";
    
    require __DIR__ . '/../config/bootstrap.php';
    echo "bootstrap loaded\n";
    
    echo "Yii app: " . (isset(Yii::$app) ? 'exists' : 'not exists') . "\n";
    
    if (isset(Yii::$app->db)) {
        echo "DB connected\n";
    }
} catch (\Throwable $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . "\n";
    echo "Line: " . $e->getLine() . "\n";
}
