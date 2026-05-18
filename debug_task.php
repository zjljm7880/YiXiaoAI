<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

chdir('/Users/liujiaming/Sites/localhost/www/YiXiaoAi');

try {
    require 'vendor/autoload.php';
    $config = require 'frontend/config/main.php';
    $app = new yii\web\Application($config);
    
    // Get latest task
    $task = \addons\TutorPro\common\models\Task::find()->orderBy(['created_at' => SORT_DESC])->one();
    echo "=== Task: {$task->task_id} ===" . PHP_EOL;
    echo "Status: {$task->status}" . PHP_EOL;
    
    // Raw paper cut
    echo PHP_EOL . "=== Raw Paper Cut ===" . PHP_EOL;
    $rawPaperCut = json_decode($task->raw_paper_cut, true);
    if (isset($rawPaperCut['raw_response'])) {
        $raw = $rawPaperCut['raw_response'];
    } else {
        $raw = $rawPaperCut;
    }
    echo "Keys: " . implode(', ', array_keys($raw)) . PHP_EOL;
    if (isset($raw['qus_result'])) {
        echo "qus_result count: " . count($raw['qus_result']) . PHP_EOL;
        foreach ($raw['qus_result'] as $i => $q) {
            $stem = mb_substr($q['elem_text']['stem_text'] ?? '', 0, 40);
            $type = $q['qus_type'] ?? '?';
            $index = $q['index'] ?? 'null';
            echo "  Q[$i]: index=$index, type=$type, stem='$stem'" . PHP_EOL;
        }
    }
    
    // Raw correct
    echo PHP_EOL . "=== Raw Correct ===" . PHP_EOL;
    $rawCorrect = json_decode($task->raw_correct, true);
    if (isset($rawCorrect['raw_response'])) {
        $rawC = $rawCorrect['raw_response'];
    } else {
        $rawC = $rawCorrect;
    }
    echo "Keys: " . implode(', ', array_keys($rawC)) . PHP_EOL;
    if (isset($rawC['imageResults'])) {
        echo "imageResults count: " . count($rawC['imageResults']) . PHP_EOL;
        foreach ($rawC['imageResults'] as $imgIdx => $img) {
            foreach (($img['result'] ?? []) as $slotIdx => $r) {
                $type = $r['type'] ?? '?';
                $reason = mb_substr($r['reason'] ?? '', 0, 50);
                $area = $r['questionArea'] ?? [];
                $top = $area['left_y'] ?? '?';
                echo "  Slot[$imgIdx][$slotIdx]: type=$type, top=$top, reason='$reason'" . PHP_EOL;
            }
        }
    }
    
    // Standard result
    echo PHP_EOL . "=== Standard Result ===" . PHP_EOL;
    $std = json_decode($task->standard_result, true);
    if (isset($std['questions'])) {
        echo "Questions count: " . count($std['questions']) . PHP_EOL;
        foreach ($std['questions'] as $i => $q) {
            $stem = mb_substr($q['stem'] ?? '', 0, 40);
            $slots = count($q['correct_slots'] ?? []);
            $type = $q['type_name'] ?? '?';
            echo "  Q[$i]: type=$type, slots=$slots, stem='$stem'" . PHP_EOL;
            foreach (($q['correct_slots'] ?? []) as $j => $s) {
                $sStem = mb_substr($s['stem'] ?? '(no stem)', 0, 40);
                $sType = $s['type'] ?? '?';
                $sSrc = $s['stem_source'] ?? '';
                $rawIdx = $s['raw_question_index'] ?? 'null';
                echo "    Slot[$j]: type=$sType, raw_idx=$rawIdx, source=$sSrc, stem='$sStem'" . PHP_EOL;
            }
        }
    }
    
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
    echo "Trace: " . $e->getTraceAsString() . PHP_EOL;
}
