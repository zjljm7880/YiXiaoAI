<?php
/**
 * 检查并修复 rf_addon_tutor_task 表结构
 * 确保包含 student_id, student_name, subject, grade_level 字段
 */
require __DIR__ . '/vendor/autoload.php';
$config = require __DIR__ . '/api/config/main.php';
$db = new yii\db\Connection($config['components']['db']);
$db->open();

echo "=== 1. 查看当前表结构 ===\n";
$cols = $db->createCommand('SHOW COLUMNS FROM rf_addon_tutor_task')->queryAll();
echo "当前字段:\n";
foreach($cols as $c) {
    echo "  - " . $c['Field'] . " (" . $c['Type'] . ")\n";
}

echo "\n=== 2. 检查需要添加的字段 ===\n";
$requiredFields = ['student_id', 'student_name', 'subject', 'grade_level', 'image_urls'];
$existingFields = array_column($cols, 'Field');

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
                $db->createCommand($sql)->execute();
                echo "  ✓ 成功添加字段: $field\n";
            } catch (Exception $e) {
                echo "  ✗ 添加字段失败: $field - " . $e->getMessage() . "\n";
            }
        }
    }
}

echo "\n=== 4. 验证最终表结构 ===\n";
$cols = $db->createCommand('SHOW COLUMNS FROM rf_addon_tutor_task')->queryAll();
echo "最终字段:\n";
foreach($cols as $c) {
    echo "  - " . $c['Field'] . " (" . $c['Type'] . ")\n";
}

echo "\n完成！\n";
