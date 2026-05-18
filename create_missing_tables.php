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
    'rf_tutor_student_answer' => [
        'sql' => "CREATE TABLE `rf_tutor_student_answer` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'ID',
            `user_id` INT UNSIGNED NOT NULL COMMENT '用户ID',
            `question_id` INT UNSIGNED DEFAULT 0 COMMENT '题目ID',
            `batch_id` VARCHAR(32) DEFAULT '' COMMENT '批次ID',
            `image_url` VARCHAR(500) DEFAULT '' COMMENT '作答图片',
            `student_answer_text` TEXT COMMENT '学生答案',
            `is_correct` TINYINT(1) UNSIGNED DEFAULT 0 COMMENT '是否正确',
            `confidence` DECIMAL(5,4) DEFAULT 0 COMMENT '置信度',
            `result` JSON COMMENT '批改结果JSON',
            `status` TINYINT(1) UNSIGNED DEFAULT 0 COMMENT '状态',
            `submitted_at` INT UNSIGNED DEFAULT 0 COMMENT '提交时间',
            `created_at` INT UNSIGNED DEFAULT 0 COMMENT '创建时间'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='学生作答记录表'",
        'index' => "CREATE INDEX idx_user_time ON rf_tutor_student_answer (user_id, submitted_at)",
    ],
    'rf_tutor_mistake' => [
        'sql' => "CREATE TABLE `rf_tutor_mistake` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY COMMENT 'ID',
            `user_id` INT UNSIGNED NOT NULL COMMENT '用户ID',
            `question_id` INT UNSIGNED NOT NULL COMMENT '题目ID',
            `answer_id` INT UNSIGNED DEFAULT 0 COMMENT '作答记录ID',
            `mistake_type` VARCHAR(20) DEFAULT 'other' COMMENT '错误类型',
            `is_mastered` TINYINT(1) UNSIGNED DEFAULT 0 COMMENT '是否已掌握',
            `mastery_updated_at` INT UNSIGNED DEFAULT 0 COMMENT '掌握更新时间',
            `review_count` SMALLINT(3) UNSIGNED DEFAULT 0 COMMENT '复习次数',
            `next_review_at` INT UNSIGNED DEFAULT 0 COMMENT '下次复习时间',
            `created_at` INT UNSIGNED DEFAULT 0 COMMENT '创建时间',
            `updated_at` INT UNSIGNED DEFAULT 0 COMMENT '更新时间'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='错题记录表'",
        'index' => "CREATE INDEX idx_user_mastered ON rf_tutor_mistake (user_id, is_mastered)",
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

echo "\nDone!\n";
