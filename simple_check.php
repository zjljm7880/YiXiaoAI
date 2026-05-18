<?php
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/config/bootstrap.php';

$output = "=== rf_addon_tutor_task 检查 ===\n";

$schema = Yii::$app->db->getTableSchema('rf_addon_tutor_task');
if (!$schema) {
    $output .= "表不存在\n";
} else {
    $output .= "表存在\n";
    $cols = array_column($schema->columns, 'name');
    $rawCols = array_filter($cols, function($c) { return strpos($c, 'raw_') === 0; });
    $output .= "raw_* 字段: " . implode(', ', $rawCols) . "\n";
    
    $rows = Yii::$app->db->createCommand(
        "SELECT task_id, status, fusion_status, 
                LENGTH(raw_correct) as clen, LENGTH(raw_paddle_vl) as plen,
                LENGTH(raw_paper_cut) as paplen, LENGTH(raw_doc_analysis) as dlen,
                created_at 
         FROM rf_addon_tutor_task ORDER BY created_at DESC LIMIT 5"
    )->queryAll();
    
    $output .= "记录数: " . count($rows) . "\n";
    foreach ($rows as $r) {
        $output .= "{$r['task_id']} | {$r['status']} | clen:{$r['clen']} plen:{$r['plen']} paplen:{$r['paplen']} dlen:{$r['dlen']}\n";
    }
}

file_put_contents(__DIR__ . '/simple_check_result.txt', $output);
echo $output;
