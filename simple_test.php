<?php
// 简单测试
echo "测试开始\n";

// 检查PHP版本
echo "PHP版本: " . PHP_VERSION . "\n";

// 检查 autoload
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    echo "autoload.php: 存在\n";
    require __DIR__ . '/vendor/autoload.php';
    echo "autoload.php: 已加载\n";
} else {
    echo "autoload.php: 不存在\n";
    exit;
}

// 检查 bootstrap
if (file_exists(__DIR__ . '/config/bootstrap.php')) {
    echo "bootstrap.php: 存在\n";
    require __DIR__ . '/config/bootstrap.php';
    echo "bootstrap.php: 已加载\n";
} else {
    echo "bootstrap.php: 不存在\n";
    exit;
}

echo "测试结束\n";
