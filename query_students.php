<?php
/**
 * 查询班级学生
 */
$classId = isset($argv[1]) ? (int)$argv[1] : 3;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/yiisoft/yii2/Yii.php';

$config = require __DIR__ . '/environments/dev/yii.php';
$application = new yii\console\Application($config);

$db = Yii::$app->db;

echo "=== 查询 class_id={$classId} 的学生 ===\n\n";

try {
    $students = $db->createCommand(
        "SELECT id, class_id, name, student_no, created_at FROM {{%addon_tutor_student}} WHERE class_id = :classId ORDER BY id DESC"
    )->bindValue(':classId', $classId)->queryAll();
    
    if (empty($students)) {
        echo "没有找到任何学生！\n";
    } else {
        echo "共找到 " . count($students) . " 个学生：\n";
        foreach ($students as $s) {
            echo sprintf(
                "ID: %2d | class_id: %d | name: %s | student_no: %s | created: %s\n",
                $s['id'], $s['class_id'], $s['name'], $s['student_no'], date('Y-m-d H:i:s', $s['created_at'])
            );
        }
    }
} catch (Exception $e) {
    echo "查询失败：" . $e->getMessage() . "\n";
}
