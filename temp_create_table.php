<?php
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/config/bootstrap.php';

$db = Yii::$app->db;
$tableName = 'rf_tutor_question';

if ($db->getTableSchema($tableName)) {
    echo "Table $tableName already exists.\n";
} else {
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
    
    // 创建索引
    $db->createCommand()->createIndex(
        'idx_subject_grade', 
        $tableName, 
        ['subject', 'grade_level']
    )->execute();
    
    echo "Table $tableName created successfully.\n";
}
