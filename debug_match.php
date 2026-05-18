<?php
require __DIR__ . '/YiXiaoAi/vendor/autoload.php';

$db = Yii::$app->db;
$row = $db->createCommand("SELECT raw_correct, raw_doc_analysis FROM {{%addon_tutor_task}} ORDER BY id DESC LIMIT 1")
    ->queryOne();

if ($row && $row['raw_correct']) {
    $correct = json_decode($row['raw_correct'], true);
    $doc = json_decode($row['raw_doc_analysis'] ?? '{}', true);
    $docLines = $doc['all_lines'] ?? [];

    // 合并行
    require_once Yii::getAlias('@addons/TutorPro/common/services/EduTutorService.php');
    $mergedLines = \addons\TutorPro\common\services\EduTutorService::mergeDocLinesPublic($docLines);

    $questions = $correct['questions'] ?? [];
    echo "Questions count: " . count($questions) . "\n";
    echo "Merged doc lines count: " . count($mergedLines) . "\n\n";

    echo "=== First 5 questions with slot coordinates ===\n";
    foreach (array_slice($questions, 0, 5) as $i => $q) {
        $slotX = $q['loc_x'] ?? ($q['location']['left'] ?? 0);
        $slotY = $q['loc_y'] ?? ($q['location']['top'] ?? 0);
        echo "Q" . ($i+1) . ": loc=($slotX, $slotY)\n";

        // 找最近的合并行（题目）
        $bestLine = null;
        $bestDist = PHP_INT_MAX;
        foreach ($mergedLines as $line) {
            if (!($line['is_print'] ?? false)) continue;
            $lineTop = $line['top'] ?? 0;
            $lineLeft = $line['left'] ?? 0;
            if ($lineTop >= $slotY) continue; // 题目不能在答案下方

            $dist = abs($slotX - $lineLeft) + abs($slotY - $lineTop);
            if ($dist < $bestDist && $dist < 300) {
                $bestDist = $dist;
                $bestLine = $line;
            }
        }

        if ($bestLine) {
            echo "  -> Best match: [" . ($bestLine['top'] ?? 0) . ", " . ($bestLine['left'] ?? 0) . "] dist=$bestDist\n";
            echo "     Text: " . mb_substr($bestLine['text'] ?? '', 0, 50) . "\n";
        } else {
            echo "  -> No match found!\n";
        }
        echo "\n";
    }
}
