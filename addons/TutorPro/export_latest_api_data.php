<?php
/**
 * 导出最新任务的原始API数据到JSON文件
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    // 数据库连接
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'root', '402203');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 获取最新一条任务（id最大的）
    $sql = "SELECT * FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1";
    $stmt = $pdo->query($sql);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$task) {
        die("没有找到任何任务记录\n");
    }

    echo "找到任务 ID: {$task['id']}\n";
    echo "学生: {$task['student']}\n";
    echo "状态: {$task['status']}\n";
    echo "创建时间: {$task['created_at']}\n\n";

    // 输出目录
    $outputDir = __DIR__ . '/api_raw_exports';
    if (!is_dir($outputDir)) {
        mkdir($outputDir, 0777, true);
    }

    // 导出各API原始数据
    $exports = [
        'task_info' => [
            'id' => $task['id'],
            'task_id' => $task['task_id'] ?? $task['id'],
            'student' => $task['student'],
            'student_id' => $task['student_id'] ?? null,
            'status' => $task['status'],
            'created_at' => $task['created_at'],
        ],
        'raw_paddle_vl' => null,
        'raw_paper_cut' => null,
        'raw_correct' => null,
        'raw_doc_analysis' => null,
        'standard_result' => null,
    ];

    // 字段映射
    $fieldMapping = [
        'raw_paddle_vl' => 'raw_paddle_vl',
        'raw_paper_cut' => 'raw_paper_cut',
        'raw_correct' => 'raw_correct',
        'raw_doc_analysis' => 'raw_doc_analysis',
    ];

    $hasData = false;
    foreach ($fieldMapping as $key => $field) {
        if (!empty($task[$field])) {
            $decoded = json_decode($task[$field], true);
            if ($decoded !== null) {
                $exports[$key] = $decoded;
                $filePath = "{$outputDir}/{$key}.json";
                file_put_contents($filePath, json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                echo "已导出: {$filePath}\n";
                echo "  数据大小: " . strlen($task[$field]) . " 字节\n";
                echo "  字段数: " . count(array_keys((array)$decoded)) . "\n\n";
                $hasData = true;
            } else {
                echo "{$key} 字段 JSON 解析失败\n\n";
            }
        } else {
            echo "{$key} 字段为空\n\n";
        }
    }

    // 保存 standard_result
    if (!empty($task['standard_result'])) {
        $decoded = json_decode($task['standard_result'], true);
        if ($decoded !== null) {
            $exports['standard_result'] = $decoded;
            $filePath = "{$outputDir}/standard_result.json";
            file_put_contents($filePath, json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            echo "已导出: {$filePath}\n";
            echo "  数据大小: " . strlen($task['standard_result']) . " 字节\n\n";
        }
    }

    // 保存完整的任务信息（包括所有字段）
    $fullExport = $task;
    // 重新编码 JSON 字段
    foreach ($fieldMapping as $key => $field) {
        if (!empty($task[$field])) {
            $fullExport[$field] = json_decode($task[$field], true);
        }
    }
    if (!empty($task['standard_result'])) {
        $fullExport['standard_result'] = json_decode($task['standard_result'], true);
    }

    $filePath = "{$outputDir}/full_task.json";
    file_put_contents($filePath, json_encode($fullExport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    echo "已导出完整任务: {$filePath}\n\n";

    // 输出摘要
    echo "=== 导出摘要 ===\n";
    echo "导出目录: {$outputDir}\n";
    echo "任务ID: {$task['id']}\n";
    echo "API数据统计:\n";
    foreach ($fieldMapping as $key => $field) {
        $status = !empty($task[$field]) ? '✓ 有数据' : '✗ 空';
        echo "  - {$key}: {$status}\n";
    }

    echo "\n请查看 {$outputDir} 目录下的 JSON 文件\n";

} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
