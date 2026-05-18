<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 使用 Yii2 控制台引导
defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'dev');

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/yiisoft/yii2/Yii.php';

// 加载控制台配置
$config = require __DIR__ . '/console/config/main.php';

new yii\console\Application($config);

$db = Yii::$app->db;
$tableName = 'rf_tutor_question';

try {
    // 检查表是否存在
    $exists = $db->createCommand('SHOW TABLES LIKE :table', [':table' => $tableName])->queryScalar();
    
    if ($exists) {
        echo "✓ Table $tableName exists!\n";
        
        // 显示表结构
        $columns = $db->createCommand("SHOW COLUMNS FROM $tableName")->queryAll();
        echo "Columns:\n";
        foreach ($columns as $col) {
            echo "  - {$col['Field']} ({$col['Type']})\n";
        }
    } else {
        echo "✗ Table $tableName does NOT exist. Creating...\n";
        
        $sql = "CREATE TABLE `{$tableName}` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'ID',
            `subject` VARCHAR(20) NOT NULL DEFAULT '' COMMENT '科目',
            `grade_level` VARCHAR(20) NOT NULL DEFAULT '' COMMENT '年级',
            `chapter_id` INT UNSIGNED DEFAULT 0 COMMENT '章节ID',
            `knowledge_point_id` INT UNSIGNED DEFAULT 0 COMMENT '知识点ID',
            `difficulty` TINYINT(1) UNSIGNED DEFAULT 1 COMMENT '难度1-5',
            `question_text` TEXT NOT NULL COMMENT '题目文本',
            `answer` TEXT COMMENT '答案',
            `solution` TEXT COMMENT '解析',
            `source` VARCHAR(100) DEFAULT '' COMMENT '来源',
            `status` TINYINT(1) UNSIGNED DEFAULT 1 COMMENT '状态',
            `created_at` INT UNSIGNED DEFAULT 0 COMMENT '创建时间',
            `updated_at` INT UNSIGNED DEFAULT 0 COMMENT '更新时间'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='题目表'";
        
        $db->createCommand($sql)->execute();
        echo "✓ Table created!\n";
        
        // 创建索引
        $db->createCommand()->createIndex('idx_subject_grade', $tableName, ['subject', 'grade_level'])->execute();
        echo "✓ Index created!\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    echo "Trace: " . $e->getTraceAsString() . "\n";
}
