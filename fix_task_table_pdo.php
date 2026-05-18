<?php
/**
 * 检查并修复 rf_addon_tutor_task 表结构
 * 使用原生 PDO，不依赖 Yii
 */
try {
    $pdo = new PDO(
        'mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4',
        'yixiao',
        '402203'
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("数据库连接失败: " . $e->getMessage() . "\n");
}

echo "=== 1. 查看当前表结构 ===\n";
$stmt = $pdo->query('SHOW COLUMNS FROM rf_addon_tutor_task');
$cols = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo "当前字段:\n";
$existingFields = [];
foreach($cols as $c) {
    echo "  - " . $c['Field'] . " (" . $c['Type'] . ")\n";
    $existingFields[] = $c['Field'];
}

echo "\n=== 2. 检查需要添加的字段 ===\n";
$requiredFields = ['student_id', 'student_name', 'subject', 'grade_level', 'image_urls'];

$missingFields = [];
foreach ($requiredFields as $field) {
    if (!in_array($field, $existingFields)) {
        $missingFields[] = $field;
        echo "  ✗ 缺少: $field\n";
    } else {
        echo "  ✓ 已有: $field\n";
    }
}

echo "\n=== 3. 添加缺失字段 ===\n";
if (empty($missingFields)) {
    echo "所有字段都已存在，无需修改。\n";
} else {
    $alterStatements = [
        'student_id' => "ADD COLUMN `student_id` int(11) UNSIGNED DEFAULT 0 COMMENT '学生member_id' AFTER `user_id`",
        'student_name' => "ADD COLUMN `student_name` varchar(50) DEFAULT '' COMMENT '学生姓名' AFTER `student_id`",
        'subject' => "ADD COLUMN `subject` varchar(20) DEFAULT '' COMMENT '科目' AFTER `image_urls`",
        'grade_level' => "ADD COLUMN `grade_level` tinyint(2) UNSIGNED DEFAULT 1 COMMENT '年级' AFTER `subject`",
        'image_urls' => "ADD COLUMN `image_urls` text COMMENT '所有上传图片URL列表(JSON)' AFTER `images`",
    ];
    
    foreach ($missingFields as $field) {
        if (isset($alterStatements[$field])) {
            $sql = "ALTER TABLE `rf_addon_tutor_task` " . $alterStatements[$field];
            try {
                $pdo->exec($sql);
                echo "  ✓ 成功添加字段: $field\n";
            } catch (PDOException $e) {
                // 如果是 "Duplicate column" 错误，忽略
                if (strpos($e->getMessage(), 'Duplicate column') !== false) {
                    echo "  ✓ 字段已存在（跳过）: $field\n";
                } else {
                    echo "  ✗ 添加字段失败: $field - " . $e->getMessage() . "\n";
                }
            }
        }
    }
}

echo "\n=== 4. 验证最终表结构 ===\n";
$stmt = $pdo->query('SHOW COLUMNS FROM rf_addon_tutor_task');
$cols = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "最终字段:\n";
foreach($cols as $c) {
    echo "  - " . $c['Field'] . " (" . $c['Type'] . ")\n";
}

echo "\n完成！\n";
