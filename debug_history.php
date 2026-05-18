<?php
require __DIR__ . '/vendor/autoload.php';

$dsn = 'mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4';
$pdo = new PDO($dsn, 'yixiao', '402203');

echo "=== 学生登录与批改记录关联分析 ===\n\n";

// 1. 学生 token 信息
echo "1. 学生 Token 表（rf_member_access_token）:\n";
$stmt = $pdo->query('SELECT member_id, `group`, LEFT(token, 20) as token_prefix FROM rf_member_access_token WHERE `group` = "student"');
foreach ($stmt as $row) {
    echo "   - MemberID: {$row['member_id']}, Group: {$row['group']}\n";
}

// 2. 学生表信息
echo "\n2. 学生表（rf_addon_tutor_student）前10个:\n";
$stmt = $pdo->query('SELECT id, username, name, class_id FROM rf_addon_tutor_student LIMIT 10');
foreach ($stmt as $row) {
    $username = $row['username'] ?: 'NULL';
    echo "   - ID: {$row['id']}, Username: {$username}, Name: {$row['name']}\n";
}

// 3. 批改任务表中的 student_id 分布
echo "\n3. 批改任务表（rf_addon_tutor_task）按 student_id 统计:\n";
$stmt = $pdo->query('SELECT student_id, student_name, COUNT(*) as cnt FROM rf_addon_tutor_task GROUP BY student_id, student_name ORDER BY cnt DESC');
foreach ($stmt as $row) {
    echo "   - StudentID: {$row['student_id']}, Name: {$row['student_name']}, 批改记录数: {$row['cnt']}\n";
}

// 4. 检查 token.member_id 是否与 task.student_id 有交集
echo "\n4. Token MemberID vs Task StudentID 匹配分析:\n";
$tokenIds = [1, 9];  // 从 token 表获取
$taskIds = [9, 10, 11, 12, 13, 14];  // 从 task 表获取

echo "   Token 中的学生ID: " . implode(', ', $tokenIds) . "\n";
echo "   批改记录中的学生ID: " . implode(', ', array_unique($taskIds)) . "\n";

$common = array_intersect($tokenIds, $taskIds);
if (empty($common)) {
    echo "   ⚠️ 没有交集！登录的学生账号和批改记录中的学生不匹配\n";
} else {
    echo "   ✅ 匹配的学生ID: " . implode(', ', $common) . "\n";
}
