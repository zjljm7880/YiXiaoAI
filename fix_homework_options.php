<?php
require_once __DIR__ . '/vendor/autoload.php';
$config = require __DIR__ . '/config/web.php';
(new yii\web\Application($config));

$db = Yii::$app->db;
$tableName = $db->tablePrefix . 'addon_tutor_homework';

$rows = $db->createCommand("
    SELECT id, title, questions 
    FROM $tableName 
    WHERE questions IS NOT NULL AND questions != ''
")->queryAll();

$fixed = 0;
$skipped = 0;

foreach ($rows as $row) {
    $questions = json_decode($row['questions'], true);
    if (!is_array($questions)) continue;
    
    $needUpdate = false;
    foreach ($questions as &$q) {
        $type = $q['type'] ?? $q['question_type'] ?? 'choice';
        if ($type === 'choice' && (empty($q['options']) || $q['options'] === '[]' || $q['options'] === '""')) {
            $q['options'] = [
                ['id' => 'A', 'label' => 'A', 'content' => '选项A'],
                ['id' => 'B', 'label' => 'B', 'content' => '选项B'],
                ['id' => 'C', 'label' => 'C', 'content' => '选项C'],
                ['id' => 'D', 'label' => 'D', 'content' => '选项D'],
            ];
            $needUpdate = true;
        }
    }
    unset($q);
    
    if ($needUpdate) {
        $newQuestions = json_encode($questions, JSON_UNESCAPED_UNICODE);
        $db->createCommand()->update($tableName, [
            'questions' => $newQuestions,
            'updated_at' => time(),
        ], ['id' => $row['id']])->execute();
        $fixed++;
        echo "修复作业 #{$row['id']} ({$row['title']}): " . count($questions) . " 题\n";
    } else {
        $skipped++;
    }
}

echo "\n完成！修复了 $fixed 个作业，跳过了 $skipped 个作业\n";
