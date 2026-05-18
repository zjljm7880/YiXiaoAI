<?php
/**
 * Console command to debug task data
 */
namespace console\controllers;

use yii\console\Controller;
use addons\TutorPro\common\models\Task;

class TaskDebugController extends Controller
{
    public function actionIndex()
    {
        // Get latest task
        $task = Task::find()->orderBy(['created_at' => SORT_DESC])->one();
        echo "=== Task: {$task->task_id} ===" . PHP_EOL;
        echo "Status: " . $task->status . PHP_EOL;
        echo "Fusion status: " . ($task->attributes['fusion_status'] ?? 'N/A') . PHP_EOL;
        echo "Completed at: " . ($task->attributes['completed_at'] ?? 'N/A') . PHP_EOL;
        
        // Check if there's a newer task with V2 results
        $latestV2 = \addons\TutorPro\common\models\Task::find()
            ->where(['>', 'status', 0])
            ->andWhere(['like', 'standard_result', '"version":"2.0"'])
            ->orderBy(['updated_at' => SORT_DESC])
            ->one();
        if ($latestV2 && $latestV2->task_id !== $task->task_id) {
            echo PHP_EOL . "Found newer V2 task: " . $latestV2->task_id . PHP_EOL;
            $stdV2 = json_decode($latestV2->standard_result, true);
            if (isset($stdV2['questions'])) {
                echo "Questions count: " . count($stdV2['questions']) . PHP_EOL;
                foreach ($stdV2['questions'] as $qi => $q) {
                    echo "  Q[$qi]: type={$q['type_name']}, slots=" . count($q['correct_slots'] ?? []) . PHP_EOL;
                    foreach (($q['correct_slots'] ?? []) as $si => $s) {
                        $sStem = mb_substr($s['stem'] ?? '(no stem)', 0, 60);
                        echo "    Slot[$si]: stem='$sStem'" . PHP_EOL;
                    }
                }
            }
        }
        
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
                $fullStem = $q['elem_text']['stem_text'] ?? '';
                $stemDisplay = mb_substr($fullStem, 0, 60);
                $type = $q['qus_type'] ?? '?';
                $index = $q['index'] ?? 'null';
                $stemLen = mb_strlen($fullStem);
                echo "  Q[$i]: index=$index, type=$type, stem_len=$stemLen, stem='$stemDisplay'" . PHP_EOL;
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
                foreach (($img['result'] ?? $img['slot'] ?? []) as $slotIdx => $r) {
                    $type = $r['type'] ?? '?';
                    $reason = mb_substr($r['reason'] ?? '', 0, 50);
                    $area = $r['questionArea'] ?? [];
                    $top = $area['left_y'] ?? '?';
                    $bottom = $area['right_y'] ?? '?';
                    $left = $area['left_x'] ?? '?';
                    $right = $area['right_x'] ?? '?';
                    $cropUrl = $r['cropUrl'] ?? '';
                    $qid = $r['questionId'] ?? '?';
                    $stem = $r['stem'] ?? $r['questionText'] ?? $r['question_stem'] ?? $r['question_text'] ?? '';
                    $innerSlots = $r['slot'] ?? $r['inner_slots'] ?? [];
                    $innerCount = count($innerSlots);
                    $stemDisplay = $stem ? mb_substr($stem, 0, 40) : '(none)';
                    echo "  Slot[$imgIdx][$slotIdx]: type=$type, qid=$qid, stem=$stemDisplay, inner=$innerCount" . PHP_EOL;
                    echo "    cropUrl: " . mb_substr($cropUrl, 0, 80) . PHP_EOL;
                    echo "    area: top=$top, bottom=$bottom, left=$left, right=$right" . PHP_EOL;
                    if (!empty($reason)) {
                        echo "    reason: '$reason'" . PHP_EOL;
                    }
                    // Show inner slot details
                    foreach ($innerSlots as $ik => $inner) {
                        $iReason = mb_substr($inner['reason'] ?? '', 0, 50);
                        $iSa = mb_substr($inner['studentAnswer'] ?? '', 0, 30);
                        $iCa = mb_substr($inner['correctAnswer'] ?? '', 0, 30);
                        $iResult = $inner['correctResult'] ?? '?';
                        echo "      Inner[$ik]: result=$iResult, sa='$iSa', ca='$iCa', reason='$iReason'" . PHP_EOL;
                    }
                }
            }
        }
        
        // Standard result
        echo PHP_EOL . "=== Standard Result ===" . PHP_EOL;
        $stdRaw = $task->attributes['standard_result'] ?? null;
        if ($stdRaw) {
            $std = json_decode($stdRaw, true);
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
            } else {
                echo "standard_result keys: " . implode(', ', array_keys($std)) . PHP_EOL;
                if (isset($std['slots'])) {
                    echo "Slot count: " . count($std['slots']) . PHP_EOL;
                    foreach ($std['slots'] as $si => $slot) {
                        $sStem = mb_substr($slot['stem'] ?? '(no stem)', 0, 60);
                        $sType = $slot['type'] ?? '?';
                        $sNum = $slot['num'] ?? '?';
                        $sContent = mb_substr($slot['content'] ?? '', 0, 60);
                        echo "  Slot[$si]: num=$sNum, type=$sType, stem='$sStem', content='$sContent'" . PHP_EOL;
                    }
                }
                echo "Content preview: " . mb_substr(json_encode($std, JSON_UNESCAPED_UNICODE), 0, 500) . PHP_EOL;
            }
        } else {
            echo "standard_result is empty/null" . PHP_EOL;
        }
        
        // Also check standard_result_v2
        $stdV2Raw = $task->attributes['standard_result_v2'] ?? null;
        if ($stdV2Raw) {
            echo PHP_EOL . "=== Standard Result V2 ===" . PHP_EOL;
            $stdV2 = json_decode($stdV2Raw, true);
            if (isset($stdV2['questions'])) {
                echo "Questions count: " . count($stdV2['questions']) . PHP_EOL;
                foreach ($stdV2['questions'] as $i => $q) {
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
        }
    }
}
