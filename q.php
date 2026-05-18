<?php
/**
 * 模拟控制器查询
 */
defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'dev');

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/yiisoft/yii2/Yii.php';

$config = [
    'id' => 'query-app',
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

$classId = isset($argv[1]) ? (int)$argv[1] : 3;

echo "=== 模拟 actionStudents() 查询 class_id={$classId} ===\n\n";

// 模拟查询（与控制器完全一致）
$query = (new \yii\db\Query())
    ->from('rf_addon_tutor_student')
    ->where(['class_id' => $classId])
    ->orderBy('id DESC')
    ->limit(20);

echo "SQL: " . $query->createCommand()->getRawSql() . "\n\n";

$students = $query->all();

echo "查询结果：\n";
if (empty($students)) {
    echo "没有找到任何学生！\n";
} else {
    echo "共 " . count($students) . " 条记录：\n";
    foreach ($students as $s) {
        echo "ID: {$s['id']} | name: {$s['name']} | class_id: {$s['class_id']}\n";
    }
}
