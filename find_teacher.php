<?php
/**
 * 查询教师信息并创建前台账号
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

echo "=== 查询罗老师信息 ===\n\n";

// 查找罗老师
$teacher = $db->createCommand(
    "SELECT * FROM rf_addon_tutor_teacher WHERE name LIKE '%罗%'"
)->queryOne();

if (!$teacher) {
    echo "❌ 未找到罗老师！\n";
    exit;
}

echo "罗老师信息:\n";
print_r($teacher);

echo "\n";

if (!empty($teacher['user_id'])) {
    // 检查账号是否存在
    $member = $db->createCommand(
        "SELECT * FROM rf_member WHERE id = :id"
    )->bindValue(':id', $teacher['user_id'])->queryOne();
    
    if ($member) {
        echo "✅ 罗老师已有前台账号:\n";
        echo "  账号: {$member['username']}\n";
        echo "  手机: {$member['mobile']}\n";
        echo "  状态: " . ($member['status'] == 1 ? '启用' : '禁用') . "\n";
        
        // 重置密码为 123456
        $newPassword = '123456';
        $passwordHash = Yii::$app->security->generatePasswordHash($newPassword);
        $db->createCommand()->update('rf_member', [
            'password_hash' => $passwordHash,
            'status' => 1
        ], ['id' => $teacher['user_id']])->execute();
        
        echo "\n✅ 密码已重置为: 123456\n";
        echo "  请用 {$member['username']} 或 {$member['mobile']} 登录\n";
    }
} else {
    echo "❌ 罗老师没有关联的前台账号，正在创建...\n\n";
    
    // 创建前台账号
    $now = time();
    $username = !empty($teacher['phone']) ? $teacher['phone'] : 'teacher_' . $teacher['id'];
    $password = '123456';
    $passwordHash = Yii::$app->security->generatePasswordHash($password);
    
    $db->createCommand()->insert('rf_member', [
        'type' => 1,
        'username' => $username,
        'password_hash' => $passwordHash,
        'realname' => $teacher['name'],
        'mobile' => $teacher['phone'] ?: null,
        'gender' => $teacher['gender'] ?? 1,
        'status' => 1,
        'created_at' => $now,
        'updated_at' => $now,
    ])->execute();
    
    $memberId = $db->getLastInsertID();
    echo "✅ 前台账号创建成功！\n";
    echo "  Member ID: $memberId\n";
    echo "  账号: $username\n";
    echo "  密码: $password\n";
    
    // 关联到教师
    $db->createCommand()->update('rf_addon_tutor_teacher', [
        'user_id' => $memberId
    ], ['id' => $teacher['id']])->execute();
    
    echo "\n✅ 已关联到教师记录\n";
}

echo "\n=== 完成 ===\n";
