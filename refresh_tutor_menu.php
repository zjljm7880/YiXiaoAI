<?php
/**
 * 刷新 TutorPro 插件菜单
 * 直接通过数据库操作重装菜单
 */

define('YII_ENV', 'dev');
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/config/console.php';

$app = new yii\console\Application($config);
$app->runAction('tutor-pro/config/list');
