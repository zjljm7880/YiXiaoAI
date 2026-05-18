<?php
/**
 * 检查数据库表结构和数据
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

$config = [
    'host' => '127.0.0.1',
    'port' => 3306,
    'database' => 'yixiaoai',
    'username' => 'root',
    'password' => '402203',
    'charset' => 'utf8mb4',
];

try {
    $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['database']};charset={$config['charset']}";
    $pdo = new PDO($dsn, $config['username'], $config['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("SET NAMES utf8mb4");
    
    echo "=" . str_repeat("=", 80) . "\n";
    echo "rf_addon_tutor_task 表关键字段检查\n";
    echo "=" . str_repeat("=", 80) . "\n\n";
    
    // 正确的字段名
    $stmt = $pdo->query(
        "SELECT task_id, student_name, 
         LENGTH(raw_paper_cut) as len_paper,
         LENGTH(raw_doc_analysis) as len_doc,
         LENGTH(raw_correct) as len_correct,
         LENGTH(raw_qianfan) as len_qianfan,
         LENGTH(raw_handwriting) as len_handwriting,
         LENGTH(standard_result) as len_standard,
         fusion_status, slot_count
         FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 5"
    );
    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($tasks)) {
        echo "表中没有数据！\n";
    } else {
        echo "最新5个任务：\n";
        echo str_repeat("-", 80) . "\n";
        
        foreach ($tasks as $t) {
            echo "任务: {$t['task_id']} ({$t['student_name']})\n";
            echo "  状态: fusion_status={$t['fusion_status']}, slot_count={$t['slot_count']}\n";
            echo "  ┌───────────────────────┬─────────────┐\n";
            echo sprintf("  │ %-21s │ %-11s │\n", "字段", "数据长度");
            echo "  ├───────────────────────┼─────────────┤\n";
            echo sprintf("  │ %-21s │ %-11s │\n", "raw_paper_cut", $t['len_paper'] > 0 ? $t['len_paper'] . " bytes ✓" : "NULL ✗");
            echo sprintf("  │ %-21s │ %-11s │\n", "raw_doc_analysis", $t['len_doc'] > 0 ? $t['len_doc'] . " bytes ✓" : "NULL ✗");
            echo sprintf("  │ %-21s │ %-11s │\n", "raw_correct", $t['len_correct'] > 0 ? $t['len_correct'] . " bytes ✓" : "NULL ✗");
            echo sprintf("  │ %-21s │ %-11s │\n", "raw_qianfan", $t['len_qianfan'] > 0 ? $t['len_qianfan'] . " bytes ✓" : "NULL ✗");
            echo sprintf("  │ %-21s │ %-11s │\n", "raw_handwriting", $t['len_handwriting'] > 0 ? $t['len_handwriting'] . " bytes ✓" : "NULL ✗");
            echo sprintf("  │ %-21s │ %-11s │\n", "standard_result", $t['len_standard'] > 0 ? $t['len_standard'] . " bytes ✓" : "NULL ✗");
            echo "  └───────────────────────┴─────────────┘\n";
            echo "\n";
        }
    }
    
    echo "\n" . str_repeat("=", 80) . "\n";
    echo "缺失的字段分析\n";
    echo str_repeat("=", 80) . "\n\n";
    
    echo "表中有但未使用的字段：\n";
    echo "  ★ raw_qianfan - 千帆大模型分析结果（可能是融合后保存的）\n\n";
    
    echo "应该存在但表中没有的字段：\n";
    echo "  ✗ raw_paddle_vl - PaddleVL文档解析原始数据\n\n";
    
    echo "结论：\n";
    echo "  - raw_paper_cut, raw_doc_analysis, raw_correct 字段存在但可能未保存数据\n";
    echo "  - raw_paddle_vl 字段根本不存在！\n";
    echo "  - 需要检查 DataFusionService 是否正确保存了这些数据\n";
    
} catch (PDOException $e) {
    echo "数据库错误: " . $e->getMessage() . "\n";
}
