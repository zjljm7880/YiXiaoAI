<?php
$pdo = new PDO('mysql:host=127.0.0.1:8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "=== 修改练习记录 student_id ===\n\n";

// 检查当前状态
$stmt = $pdo->prepare("SELECT id, student_id, teacher_id, push_status, created_at FROM rf_addon_tutor_practice WHERE id = ?");
$stmt->execute([15]);
$practice = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$practice) {
    echo "❌ 练习 ID=15 不存在\n";
    exit(1);
}

echo "修改前：\n";
echo "  ID={$practice['id']}\n";
echo "  student_id={$practice['student_id']} (张恒研)\n";
echo "  teacher_id={$practice['teacher_id']}\n\n";

echo "修改为：\n";
echo "  student_id=22 (鹿念初)\n\n";

// 执行修改
$stmt = $pdo->prepare("UPDATE rf_addon_tutor_practice SET student_id = ? WHERE id = ?");
$result = $stmt->execute([22, 15]);

if ($result) {
    echo "✅ 修改成功！\n\n";
    
    // 验证
    $stmt = $pdo->prepare("SELECT id, student_id, teacher_id, push_status, created_at FROM rf_addon_tutor_practice WHERE id = ?");
    $stmt->execute([15]);
    $practice = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo "验证结果：\n";
    echo "  ID={$practice['id']}\n";
    echo "  student_id={$practice['student_id']} (鹿念初)\n";
    echo "  teacher_id={$practice['teacher_id']}\n";
    echo "  push_status=" . ($practice['push_status'] == 1 ? '已推送' : '未推送') . "\n";
    echo "  created_at=" . date('Y-m-d H:i', $practice['created_at']) . "\n";
} else {
    echo "❌ 修改失败\n";
}

echo "\nDone.\n";
