<?php
// 创建教案数据表
$host = '127.0.0.1';
$port = 8889;
$dbname = 'yixiaoai';
$username = 'root';
$password = 'root';

$dsn = "mysql:host=$host;port=$port;dbname=$dbname";
$pdo = new PDO($dsn, $username, $password);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "=== 创建教案数据表 ===\n";

$sql = "CREATE TABLE IF NOT EXISTS `rf_addon_tutor_lesson_plan` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `teacher_id` int(11) NOT NULL COMMENT '教师 ID',
  `topic` varchar(255) NOT NULL COMMENT '课题名称',
  `subject` varchar(50) DEFAULT '' COMMENT '科目',
  `grade_level` varchar(50) DEFAULT '' COMMENT '年级',
  `duration` int(11) DEFAULT 1 COMMENT '课时',
  `content` text COMMENT '教案内容 JSON',
  `status` tinyint(1) DEFAULT 1 COMMENT '状态：1=正常，0=删除',
  `created_at` int(11) DEFAULT NULL,
  `updated_at` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_teacher_id` (`teacher_id`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='教案表';";

try {
    $pdo->exec($sql);
    echo "✅ 教案表创建成功\n";
} catch (PDOException $e) {
    echo "❌ 创建失败：{$e->getMessage()}\n";
}

// 验证表结构
echo "\n=== 验证表结构 ===\n";
$stmt = $pdo->query("DESCRIBE rf_addon_tutor_lesson_plan");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo sprintf("%-20s %-15s %-6s %-6s %-10s %s\n", 
        $row['Field'], $row['Type'], $row['Null'], $row['Key'], $row['Default'], $row['Extra']);
}

echo "\n=== 完成 ===\n";
