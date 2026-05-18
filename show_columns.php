<?php
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/yii.php';

$sql = 'SHOW COLUMNS FROM rf_addon_tutor_task';
$cols = Yii::$app->db->createCommand($sql)->queryAll();
echo "=== 表字段 ===\n";
foreach ($cols as $c) {
    echo $c['Field'] . ': ' . $c['Type'] . "\n";
}

echo "\n=== 最新5条任务 ===\n";
$sql = 'SELECT id, results, created_at FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 5';
$rows = Yii::$app->db->createCommand($sql)->queryAll();
foreach ($rows as $r) {
    echo "ID: {$r['id']}\n";
    echo "  results length: " . strlen($r['results']) . "\n";
    echo "  created_at: {$r['created_at']}\n";
    if ($r['results']) {
        $data = json_decode($r['results'], true);
        if (isset($data['questions'])) {
            echo "  questions count: " . count($data['questions']) . "\n";
        }
        if (isset($data['details'])) {
            echo "  details count: " . count($data['details']) . "\n";
        }
    }
    echo "---\n";
}
