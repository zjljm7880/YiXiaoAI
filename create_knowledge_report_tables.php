<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/yiisoft/yii2/Yii.php';

use yii\db\Connection;

$db = new Connection([
    'dsn' => 'mysql:host=127.0.0.1;dbname=yixiaoai',
    'username' => 'yixiao',
    'password' => '402203',
    'charset' => 'utf8mb4',
    'tablePrefix' => 'rf_',
]);

$tables = [
    'rf_tutor_knowledge' => [
        'sql' => "CREATE TABLE `rf_tutor_knowledge` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'ID',
            `parent_id` INT UNSIGNED DEFAULT 0 COMMENT '父级ID',
            `subject` VARCHAR(20) NOT NULL COMMENT '科目',
            `name` VARCHAR(100) NOT NULL COMMENT '知识点名称',
            `code` VARCHAR(50) DEFAULT '' COMMENT '编码',
            `level` TINYINT(2) UNSIGNED DEFAULT 1 COMMENT '层级',
            `sort` SMALLINT(3) UNSIGNED DEFAULT 0 COMMENT '排序',
            `status` TINYINT(1) UNSIGNED DEFAULT 1 COMMENT '状态',
            `created_at` INT UNSIGNED DEFAULT 0 COMMENT '创建时间'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='知识点表'",
        'index' => "CREATE INDEX idx_subject ON rf_tutor_knowledge (subject)",
    ],
    'rf_tutor_report' => [
        'sql' => "CREATE TABLE `rf_tutor_report` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'ID',
            `user_id` INT UNSIGNED NOT NULL COMMENT '用户ID',
            `report_type` VARCHAR(20) NOT NULL COMMENT '报告类型',
            `summary_data` JSON COMMENT '汇总数据JSON',
            `shared_to_parent` TINYINT(1) UNSIGNED DEFAULT 0 COMMENT '是否分享给家长',
            `generated_at` INT UNSIGNED DEFAULT 0 COMMENT '生成时间',
            `created_at` INT UNSIGNED DEFAULT 0 COMMENT '创建时间'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='学习报告表'",
        'index' => "CREATE INDEX idx_user_type ON rf_tutor_report (user_id, report_type)",
    ],
];

foreach ($tables as $tableName => $config) {
    $exists = $db->createCommand('SHOW TABLES LIKE :table', [':table' => $tableName])->queryScalar();
    
    if ($exists) {
        echo "✓ $tableName exists\n";
    } else {
        echo "Creating $tableName...\n";
        try {
            $db->createCommand($config['sql'])->execute();
            echo "  ✓ Table created\n";
            
            if (isset($config['index'])) {
                $db->createCommand($config['index'])->execute();
                echo "  ✓ Index created\n";
            }
        } catch (Exception $e) {
            echo "  ✗ Error: " . $e->getMessage() . "\n";
        }
    }
}

echo "\nAll tutor tables created!\n";

// 列出所有 rf_tutor_ 表
echo "\nAll rf_tutor_ tables:\n";
$allTables = $db->createCommand('SHOW TABLES LIKE "rf_tutor%"')->queryColumn();
if (empty($allTables)) {
    echo "  (none found)\n";
} else {
    foreach ($allTables as $table) {
        echo "  - $table\n";
    }
}
