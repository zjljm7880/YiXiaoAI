<?php
/**
 * 诊断 AI 推题看不到的问题
 * 1. 查找"鹿念初"学生的 ID
 * 2. 查找推送的练习记录
 * 3. 检查 student_id 是否匹配
 */

$pdo = new PDO('mysql:host=127.0.0.1:8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "=== 1. 查找'鹿念初'学生 ===\n";
$stmt = $pdo->query("SELECT id, name, username, bind_code FROM rf_addon_tutor_student WHERE name LIKE '%鹿念初%' OR username LIKE '%鹿念初%' LIMIT 5");
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($students)) {
    echo "❌ 找不到'鹿念初'学生\n";
} else {
    foreach ($students as $s) {
        echo "✓ 找到学生: id={$s['id']}, name={$s['name']}, username={$s['username']}\n";
        
        // 查找对应的 member_id（如果有）
        $stmt2 = $pdo->prepare("SELECT member_id FROM rf_member_access_token WHERE member_id = ? LIMIT 1");
        $stmt2->execute([$s['id']]);
        $token = $stmt2->fetch(PDO::FETCH_ASSOC);
        if ($token) {
            echo "  - 存在 token 记录: member_id={$token['member_id']}\n";
        } else {
            echo "  - ⚠️  不存在 token 记录 (student.id != member_id?)\n";
        }
    }
}

echo "\n=== 2. 查找推送的练习记录 ===\n";
if (!empty($students)) {
    $studentId = $students[0]['id'];
    $stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_practice WHERE student_id = ? ORDER BY id DESC LIMIT 5");
    $stmt->execute([$studentId]);
    $practices = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($practices)) {
        echo "❌ 找不到 student_id={$studentId} 的练习记录\n";
        echo "   可能推送时用了错误的 student_id\n";
        
        // 检查所有练习记录
        $stmt = $pdo->query("SELECT id, student_id, teacher_id, push_status, status, created_at FROM rf_addon_tutor_practice ORDER BY id DESC LIMIT 10");
        $all = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo "\n   最近的练习记录:\n";
        foreach ($all as $p) {
            $pushText = $p['push_status'] == 1 ? '已推送' : '未推送';
            $statusText = ['待完成', '已完成', '已批改'][$p['status']] ?? '未知';
            $created = date('Y-m-d H:i', $p['created_at']);
            echo "   - id={$p['id']}, student_id={$p['student_id']}, teacher_id={$p['teacher_id']}, {$pushText}, status={$statusText}, created={$created}\n";
        }
    } else {
        foreach ($practices as $p) {
            $pushText = $p['push_status'] == 1 ? '已推送' : '未推送';
            $statusText = ['待完成', '已完成', '已批改'][$p['status']] ?? '未知';
            echo "✓ 找到练习: id={$p['id']}, {$pushText}, status={$statusText}\n";
        }
    }
} else {
    echo "跳过（未找到学生）\n";
}

echo "\n=== 3. 检查 token 与 student 的关联 ===\n";
$stmt = $pdo->query("SELECT t.member_id, t.token, s.id as student_id, s.name 
    FROM rf_member_access_token t 
    LEFT JOIN rf_addon_tutor_student s ON t.member_id = s.id 
    WHERE t.group = 'student' OR s.id IS NOT NULL
    LIMIT 10");
$relations = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($relations)) {
    echo "❌ 找不到 token 与 student 的关联记录\n";
    echo "   这可能意味着 student.id != token.member_id\n";
} else {
    foreach ($relations as $r) {
        if ($r['student_id']) {
            echo "✓ member_id={$r['member_id']} 关联 student.id={$r['student_id']} ({$r['name']})\n";
        } else {
            echo "⚠️  member_id={$r['member_id']} 未关联任何 student\n";
        }
    }
}

echo "\n=== 4. 建议修复方案 ===\n";
echo "问题可能是：\n";
echo "1. 推送练习时，student_id 填错了（不是 rf_addon_tutor_student.id）\n";
echo "2. 或者 student 登录后，getMemberId() 返回的 ID 与 student_id 不匹配\n";
echo "\n请检查：\n";
echo "- rf_addon_tutor_practice 表的 student_id 是否正确\n";
echo "- 学生登录后，token 中的 member_id 是否等于 student.id\n";
echo "\n按 Enter 继续...";
fgetc(STDIN);
