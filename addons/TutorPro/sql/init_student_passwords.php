<?php
/**
 * 学生密码初始化脚本
 * 
 * 使用方法：
 * php H:\phpstudy_pro\WWW\YiXiaoAi\addons\TutorPro\sql\init_student_passwords.php
 */

// 引入 Yii
require_once __DIR__ . '/../../../Yii.php';

// 初始化应用
require_once __DIR__ . '/../../../common/config/bootstrap.php';
require_once __DIR__ . '/../../../config/web.php';

Yii::setAlias('@common', __DIR__ . '/../../../common');
Yii::setAlias('@api', __DIR__ . '/../../../api');
Yii::setAlias('@addons', __DIR__ . '/../../..' . '/addons');

$config = yii\helpers\ArrayHelper::merge(
    require __DIR__ . '/../../../common/config/main.php',
    require __DIR__ . '/../../../common/config/main-local.php',
    require __DIR__ . '/../../../api/config/main.php',
    require __DIR__ . '/../../../api/config/main-local.php'
);

new yii\web\Application($config);

echo "开始初始化学生密码...\n";
echo "====================================\n";

// 生成默认密码哈希
$defaultPassword = '123456';
$passwordHash = Yii::$app->security->generatePasswordHash($defaultPassword);
echo "默认密码: {$defaultPassword}\n";
echo "密码哈希: {$passwordHash}\n\n";

// 获取数据库连接
$db = Yii::$app->db;

// 1. 确保字段存在
$tableName = '{{%addon_tutor_student}}';
$schema = $db->schema->getTableSchema($tableName);

if (!$schema) {
    echo "错误: 表 {$tableName} 不存在！\n";
    exit(1);
}

// 添加缺失的字段
$fieldsToAdd = [
    'username' => 'VARCHAR(50) NULL COMMENT "登录用户名" AFTER `user_id`',
    'password_hash' => 'VARCHAR(255) NULL COMMENT "密码哈希" AFTER `username`',
    'bind_code' => 'VARCHAR(20) NULL COMMENT "绑定码" AFTER `password_hash`',
];

foreach ($fieldsToAdd as $field => $definition) {
    if (!$schema->getColumn($field)) {
        try {
            $db->createCommand("ALTER TABLE {$tableName} ADD COLUMN {$field} {$definition}")->execute();
            echo "✓ 添加字段: {$field}\n";
        } catch (Exception $e) {
            echo "✗ 添加字段失败 {$field}: " . $e->getMessage() . "\n";
        }
    } else {
        echo "○ 字段已存在: {$field}\n";
    }
}

echo "\n";

// 2. 获取所有学生
$students = $db->createCommand("SELECT id, name, username, password_hash, bind_code FROM {$tableName} WHERE status = 1")->queryAll();

echo "找到 " . count($students) . " 名学生\n\n";

$updated = 0;
$inserted = 0;

foreach ($students as $student) {
    $needUpdate = false;
    $fields = [];
    $params = [];
    
    // 设置用户名（使用学生姓名）
    if (empty($student['username']) || $student['username'] === null) {
        $fields[] = 'username = :username';
        $params[':username'] = $student['name'];
        $needUpdate = true;
    }
    
    // 设置默认密码
    if (empty($student['password_hash']) || $student['password_hash'] === null) {
        $fields[] = 'password_hash = :password_hash';
        $params[':password_hash'] = $passwordHash;
        $needUpdate = true;
    }
    
    // 生成绑定码
    if (empty($student['bind_code']) || $student['bind_code'] === null) {
        $fields[] = 'bind_code = :bind_code';
        $params[':bind_code'] = str_pad(mt_rand(100000, 999999), 6, '0', STR_PAD_LEFT);
        $needUpdate = true;
    }
    
    if ($needUpdate) {
        $params[':id'] = $student['id'];
        $sql = "UPDATE {$tableName} SET " . implode(', ', $fields) . " WHERE id = :id";
        $db->createCommand($sql)->bindValues($params)->execute();
        $updated++;
        echo "✓ 更新学生: {$student['name']} (ID: {$student['id']})\n";
    }
    
    $inserted++;
}

echo "\n====================================\n";
echo "初始化完成！\n";
echo "- 共处理 {$inserted} 名学生\n";
echo "- 更新 {$updated} 名学生\n";
echo "\n学生可以使用以下方式登录：\n";
echo "- 用户名: 学生姓名\n";
echo "- 密码: 123456\n";
echo "\n示例：\n";
$sampleStudents = array_slice($students, 0, 5);
foreach ($sampleStudents as $s) {
    echo "- 用户名: {$s['name']}, 密码: 123456\n";
}
