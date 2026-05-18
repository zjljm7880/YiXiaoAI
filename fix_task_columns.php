<?php
try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'root', '402203');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $table = 'rf_addon_tutor_task';

    // 获取当前已有字段
    $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
    $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "现有字段: " . implode(', ', $existing) . "\n\n";

    $add = [
        'api_type'      => "VARCHAR(32) NOT NULL DEFAULT 'homework' COMMENT '上传类型: homework/exam/composition'",
        'baidu_task_id' => "VARCHAR(128) NOT NULL DEFAULT '' COMMENT '百度API任务ID'",
        'submit_status' => "VARCHAR(32) NOT NULL DEFAULT 'pending' COMMENT '提交状态: pending/success/failed'",
        'submit_error'  => "TEXT NULL COMMENT '提交错误信息'",
        'result_status' => "VARCHAR(32) NOT NULL DEFAULT 'pending' COMMENT '结果状态: pending/success/failed'",
        'result_error'  => "TEXT NULL COMMENT '获取结果错误信息'",
        'retry_count'   => "INT NOT NULL DEFAULT 0 COMMENT '重试次数'",
        'submit_at'     => "INT NULL COMMENT '提交时间戳'",
        'completed_at'  => "INT NULL COMMENT '完成时间戳'",
    ];

    foreach ($add as $col => $def) {
        if (!in_array($col, $existing)) {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$def}");
            echo "✓ 已添加字段: {$col}\n";
        } else {
            echo "- 字段已存在: {$col}\n";
        }
    }

    // 添加索引（忽略已存在的）
    $indexes = [
        'idx_status_retry' => "ALTER TABLE `{$table}` ADD INDEX `idx_status_retry` (`submit_status`, `result_status`, `retry_count`)",
        'idx_created_at'   => "ALTER TABLE `{$table}` ADD INDEX `idx_created_at` (`created_at`)",
    ];
    foreach ($indexes as $name => $sql) {
        try {
            $pdo->exec($sql);
            echo "✓ 已添加索引: {$name}\n";
        } catch (\Exception $e) {
            echo "- 索引已存在或跳过: {$name}\n";
        }
    }

    echo "\n全部完成！\n";
} catch (\Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
