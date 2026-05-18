<?php

namespace addons\TutorPro\console\commands;

use Yii;
use yii\console\Controller;

/**
 * 测试坐标匹配效果
 */
class TestCoordsController extends Controller
{
    /**
     * 测试完整的数据合并流程
     */
    public function actionTest()
    {
        $pdo = new \PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
        
        $stmt = $pdo->query("SELECT * FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1");
        $task = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$task) {
            echo "Task not found\n";
            return;
        }
        
        echo "=== 任务ID: {$task['task_id']} ===\n\n";
        
        // 解析 raw_paper_cut
        $paperCutRaw = json_decode($task['raw_paper_cut'] ?? '{}', true);
        $paperCut = $this->parsePaperCut($paperCutRaw);
        
        // 解析 raw_correct
        $correctRaw = json_decode($task['raw_correct'] ?? '{}', true);
        $correct = $this->parseCorrect($correctRaw);
        
        echo "=== 切题结果 ===\n";
        echo "题目数量: " . count($paperCut['questions']) . "\n";
        
        foreach ($paperCut['questions'] as $idx => $q) {
            echo "\n[Q{$idx}] 位置: ({$q['location_x']}, {$q['location_y']})\n";
            echo "  题干: " . mb_substr($q['stem'], 0, 40) . "\n";
            echo "  答案区域: " . count($q['answer_regions']) . " 个\n";
            foreach ($q['answer_regions'] as $rIdx => $region) {
                echo "    [$rIdx] ({$region['x']}, {$region['y']}): '{$region['text']}'\n";
            }
        }
        
        echo "\n\n=== 批改结果 ===\n";
        echo "slot数量: " . count($correct['slots']) . "\n";
        
        foreach (array_slice($correct['slots'], 0, 10) as $idx => $slot) {
            echo "\n[Slot{$idx}] 位置: ({$slot['x']}, {$slot['y']})\n";
            echo "  correctResult: " . $slot['correct_result'] . "\n";
            echo "  reason: " . mb_substr($slot['reason'], 0, 80) . "\n";
        }
        
        echo "\n\n=== 坐标匹配测试 ===\n";
        
        // 模拟匹配
        $usedSlots = [];
        foreach ($paperCut['questions'] as $qIdx => $q) {
            $matches = 0;
            foreach ($q['answer_regions'] as $region) {
                $bestDist = PHP_INT_MAX;
                $bestIdx = -1;
                
                foreach ($correct['slots'] as $sIdx => $slot) {
                    if (in_array($sIdx, $usedSlots)) continue;
                    
                    $dist = abs($slot['x'] - $region['x']) + abs($slot['y'] - $region['y']);
                    if ($dist < $bestDist && $dist < 150) {
                        $bestDist = $dist;
                        $bestIdx = $sIdx;
                    }
                }
                
                if ($bestIdx >= 0) {
                    $matches++;
                    $usedSlots[] = $bestIdx;
                }
            }
            echo "[Q{$qIdx}] 匹配 {$matches}/" . count($q['answer_regions']) . " 个答案区域\n";
        }
        
        echo "\n总匹配: " . count($usedSlots) . "/" . count($correct['slots']) . " slots\n";
    }
    
    /**
     * 解析切题数据
     */
    private function parsePaperCut($raw)
    {
        $questions = [];
        $qusResults = $raw['qus_result'] ?? [];
        
        foreach ($qusResults as $idx => $qus) {
            $loc = $qus['qus_location'] ?? [];
            $points = $loc['points'] ?? [];
            $locX = $points[0]['x'] ?? 0;
            $locY = $points[0]['y'] ?? 0;
            
            $stemParts = [];
            $answerRegions = [];
            $score = 0;
            
            $elements = $qus['qus_element'] ?? [];
            foreach ($elements as $elem) {
                $elemType = $elem['elem_type'] ?? 0;
                $elemLoc = $elem['elem_location'] ?? [];
                $elemPoints = $elemLoc['points'] ?? [];
                $elemX = $elemPoints[0]['x'] ?? 0;
                $elemY = $elemPoints[0]['y'] ?? 0;
                
                $words = $elem['elem_word'] ?? [];
                $text = '';
                $answerTexts = [];
                
                foreach ($words as $w) {
                    $word = $w['word'] ?? '';
                    $type = $w['word_type'] ?? 'print';
                    
                    if ($elemType == 0 || $elemType == 1) {
                        $text .= $word;
                        if (preg_match('/\(?(\d+)\s*分\)?/', $word, $matches)) {
                            $score = intval($matches[1]);
                        }
                    } elseif ($elemType == 2) {
                        if (!preg_match('/^[√×✓✗]$/u', $word) && $type === 'handwriting') {
                            $answerTexts[] = $word;
                        }
                    }
                }
                
                if (($elemType == 0 || $elemType == 1) && !empty($text)) {
                    $stemParts[] = $text;
                }
                
                if ($elemType == 2 && !empty($answerTexts)) {
                    $answerRegions[] = [
                        'x' => $elemX,
                        'y' => $elemY,
                        'text' => implode('', $answerTexts),
                    ];
                }
            }
            
            $questions[] = [
                'stem' => implode('', $stemParts),
                'score' => $score,
                'location_x' => $locX,
                'location_y' => $locY,
                'answer_regions' => $answerRegions,
            ];
        }
        
        return ['questions' => $questions];
    }
    
    /**
     * 解析批改数据
     */
    private function parseCorrect($raw)
    {
        $slots = [];
        $imageResults = $raw['imageResults'] ?? [];
        
        foreach ($imageResults as $imageResult) {
            $items = $imageResult['result'] ?? [];
            
            foreach ($items as $item) {
                $loc = $item['location'] ?? [];
                $itemSlots = $item['slot'] ?? [];
                
                if (!empty($itemSlots)) {
                    foreach ($itemSlots as $slot) {
                        $hwArea = $slot['handwritingArea'] ?? [];
                        $x = $hwArea['left_x'] ?? $loc['left_x'] ?? 0;
                        $y = $hwArea['left_y'] ?? $loc['left_y'] ?? 0;
                        
                        $slots[] = [
                            'x' => intval($x),
                            'y' => intval($y),
                            'correct_result' => $slot['correctResult'] ?? $item['correctResult'] ?? 0,
                            'reason' => $slot['reason'] ?? $item['reason'] ?? '',
                        ];
                    }
                } else {
                    $x = $loc['left_x'] ?? 0;
                    $y = $loc['left_y'] ?? 0;
                    
                    if ($x > 0 || $y > 0) {
                        $slots[] = [
                            'x' => intval($x),
                            'y' => intval($y),
                            'correct_result' => $item['correctResult'] ?? 0,
                            'reason' => $item['reason'] ?? '',
                        ];
                    }
                }
            }
        }
        
        return ['slots' => $slots];
    }
}
