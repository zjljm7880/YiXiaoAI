<?php
require __DIR__ . '/vendor/autoload.php';

$pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');

// 检查迁移记录
$r = $pdo->query("SELECT * FROM rf_migration WHERE command='up' AND description LIKE '%parent%'");
echo "Migration records for parent:\n";
while ($row = $r->fetch(PDO::FETCH_ASSOC)) {
    print_r($row);
}

// 创建 rf_addon_tutor_parent 表
echo "\n=== Creating rf_addon_tutor_parent table ===\n";
$sql = "CREATE TABLE IF NOT EXISTS `rf_addon_tutor_parent` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `member_id` int(11) NOT NULL COMMENT '会员ID',
    `realname` varchar(50) NOT NULL DEFAULT '' COMMENT '真实姓名',
    `phone` varchar(20) NOT NULL DEFAULT '' COMMENT '手机号',
    `children` text COMMENT '孩子ID列表(JSON)',
    `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态',
    `created_at` int(11) NOT NULL COMMENT '创建时间',
    `updated_at` int(11) NOT NULL COMMENT '更新时间',
    PRIMARY KEY (`id`),
    KEY `idx_member_id` (`member_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='tutor家长表'";

try {
    $pdo->exec($sql);
    echo "Table rf_addon_tutor_parent created successfully!\n";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

// 给学生表添加 bind_code 字段（如果不存在）
echo "\n=== Adding bind_code to rf_addon_tutor_student ===\n";
try {
    $pdo->exec("ALTER TABLE `rf_addon_tutor_student` ADD COLUMN `bind_code` varchar(20) NOT NULL DEFAULT '' COMMENT '绑定码' AFTER `student_no`");
    echo "Column bind_code added successfully!\n";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'Duplicate') !== false) {
        echo "Column bind_code already exists.\n";
    } else {
        echo "Error: " . $e->getMessage() . "\n";
    }
}

// 验证
echo "\n=== Verification ===\n";
$r = $pdo->query("SHOW TABLES LIKE 'rf_addon_tutor_parent'");
echo "rf_addon_tutor_parent exists: " . ($r->fetchColumn() ? "YES" : "NO") . "\n";
