<?php
/**
 * 修复 rf_tutor_task 表，添加缺失的 raw_* 字段
 * 直接操作数据库，无需Yii框架
 */

$config = [
    'host' => '127.0.0.1',
    'username' => 'root',
    'password' => '402203',
    'database' => 'yixiaoai',
];

try {
    $pdo = new PDO(
        "mysql:host={$config['host']};dbname={$config['database']};charset=utf8mb4",
        $config['username'],
        $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    // 先检查 rf_tutor_task 是否存在
    $stmt = $pdo->query("SHOW TABLES LIKE 'rf_tutor_task'");
    if ($stmt->rowCount() == 0) {
        echo "rf_tutor_task 表不存在\n";
        exit;
    }

    // 获取现有字段
    $stmt = $pdo->query("SHOW COLUMNS FROM rf_tutor_task");
    $existingFields = $stmt->fetchAll(PDO::FETCH_COLUMN);

    echo "=== rf_tutor_task 表字段检查 ===\n";
    echo "现有字段数: " . count($existingFields) . "\n\n";

    // 需要添加的字段
    $fieldsToAdd = [
        'raw_paddle_vl' => 'LONGTEXT COMMENT "PaddleVL文档解析原始数据" AFTER raw_handwriting',
        'raw_correct' => 'LONGTEXT COMMENT "批改API原始返回"',
        'raw_paper_cut' => 'LONGTEXT COMMENT "试卷切题API原始返回"',
        'raw_doc_analysis' => 'LONGTEXT COMMENT "文档分析API原始返回"',
        'standard_result' => 'MEDIUMTEXT COMMENT "标准化融合结果JSON"',
        'slot_count' => 'INT(11) DEFAULT 0 COMMENT "槽位/小题数量"',
        'fusion_status' => 'VARCHAR(32) DEFAULT "pending" COMMENT "融合状态"',
        'fusion_error' => 'TEXT COMMENT "融合错误信息"',
        'api_success_flags' => 'VARCHAR(128) DEFAULT "" COMMENT "各API成功标志"',
    ];

    foreach ($fieldsToAdd as $field => $definition) {
        if (in_array($field, $existingFields)) {
            echo "✓ {$field} 已存在\n";
        } else {
            $sql = "ALTER TABLE rf_tutor_task ADD COLUMN {$field} {$definition}";
            $pdo->exec($sql);
            echo "✗ 已添加 {$field}\n";
        }
    }

    echo "\n=== 最终 raw_* 字段列表 ===\n";
    $stmt = $pdo->query("SHOW COLUMNS FROM rf_tutor_task WHERE Field LIKE 'raw_%'");
    $cols = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cols as $c) {
        echo "- " . $c['Field'] . "\n";
    }

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
