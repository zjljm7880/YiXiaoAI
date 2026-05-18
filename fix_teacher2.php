<?php
/**
 * 修复罗老师的前台账号名为中文
 */
defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'dev');

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/yiisoft/yii2/Yii.php';

$config = [
    'id' => 'app',
    'basePath' => __DIR__,
    'components' => [
        'db' => [
            'class' => 'yii\db\Connection',
            'dsn' => 'mysql:host=127.0.0.1;dbname=yixiaoai',
            'username' => 'root',
            'password' => '402203',
            'charset' => 'utf8mb4',
        ],
    ],
];

$app = new yii\console\Application($config);
$db = Yii::$app->db;

echo "=== 修复罗老师的账号名为中文 ===\n\n";

// 罗老师的 user_id = 3
$newUsername = '罗老师';
$newPassword = '123456';
$passwordHash = Yii::$app->security->generatePasswordHash($newPassword);

// 更新账号
$db->createCommand()->update('rf_member', [
    'username' => $newUsername,
    'password_hash' => $passwordHash,
    'realname' => '罗老师',
    'status' => 1,
    'updated_at' => time(),
], ['id' => 3])->execute();

echo "✅ 账号已修复！\n";
echo "  登录账号: $newUsername\n";
echo "  登录密码: $newPassword\n";
echo "\n请使用上述账号密码登录前台。\n";
