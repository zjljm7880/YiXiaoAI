<?php

$params = array_merge(
    require __DIR__ . '/../../common/config/params.php',
    require __DIR__ . '/../../common/config/params-local.php',
    require __DIR__ . '/params.php',
    require __DIR__ . '/params-local.php'
);

return [
    'id' => 'console',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log', 'common\\components\\Init'],
    'controllerNamespace' => 'console\\controllers',
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
        '@addons' => dirname(dirname(__DIR__)) . '/addons',
        '@root' => dirname(dirname(__DIR__)) . '/',
        '@common' => dirname(dirname(__DIR__)) . '/common',
        '@api' => dirname(dirname(__DIR__)) . '/api',
        '@frontend' => dirname(dirname(__DIR__)) . '/frontend',
        '@backend' => dirname(dirname(__DIR__)) . '/backend',
        '@console' => dirname(dirname(__DIR__)) . '/console',
    ],
    'controllerMap' => [
        'fixture' => [
            'class' => 'yii\console\controllers\FixtureController',
            'namespace' => 'common\fixtures',
          ],
        /** ------ 数据库命令行备份 ------ **/
        'migrate' => [
            'class' => 'jianyan\migration\ConsoleController',
        ],
        /** ------ TutorPro 插件命令 ------ **/
        'tutor-pro' => [
            'class' => 'addons\TutorPro\console\commands\TutorProController',
        ],
    ],
    'components' => [
        'db' => [
            'class' => 'yii\db\Connection',
            'dsn' => 'mysql:host=127.0.0.1;port=8889;dbname=yixiaoai',
            'username' => 'root',
            'password' => 'root',
            'charset' => 'utf8mb4',
            'tablePrefix' => 'rf_',
        ],
        'log' => [
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        /** ------ 队列设置 (Console应用) ------ **/
        'queue' => [
            'class' => 'yii\queue\redis\Queue',
            'channel' => 'yii2_queue',
            'as log' => 'yii\queue\LogBehavior',
        ],
    ],
    'params' => $params,
];
