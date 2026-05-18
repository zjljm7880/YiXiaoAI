<?php
require 'H:/phpstudy_pro/WWW/YiXiaoAi/vendor/autoload.php';
require 'H:/phpstudy_pro/WWW/YiXiaoAi/config/db.php';
require 'H:/phpstudy_pro/WWW/YiXiaoAi/vendor/yiisoft/yii2/Yii.php';

try {
    $task = Yii::$app->db->createCommand(
        'SELECT id, task_id, corrected_image, questions FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1'
    )->queryOne();

    if (!$task) {
        echo "No task found\n";
        exit;
    }

    $output = "Task: " . ($task['task_id'] ?? 'N/A') . "\n";
    $output .= "Corrected image: " . ($task['corrected_image'] ?? 'N/A') . "\n\n";

    $qs = json_decode($task['questions'] ?? '[]', true);
    $output .= "Questions: " . count($qs) . "\n\n";
    $output .= "=== First 15 questions ===\n";

    foreach (array_slice($qs, 0, 15) as $i => $q) {
        $output .= ($i+1) . ". loc_x=" . ($q['location_x'] ?? 'N/A');
        $output .= ", loc_y=" . ($q['location_y'] ?? 'N/A');
        $output .= ", result=" . ($q['correct_result'] ?? 'N/A');
        $output .= ", mark=" . ($q['correction_mark'] ?? 'none');
        $output .= ", stem=" . mb_substr($q['stem'] ?? '', 0, 30);
        $output .= "\n";
    }
} catch (Exception $e) {
    $output = "Error: " . $e->getMessage() . "\n";
}

file_put_contents('H:/phpstudy_pro/WWW/YiXiaoAi/debug_location_output.txt', $output);
echo $output;
