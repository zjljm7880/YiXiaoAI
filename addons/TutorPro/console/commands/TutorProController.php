<?php

namespace addons\TutorPro\console\commands;

use Yii;
use yii\console\Controller;
use addons\TutorPro\common\models\Task;
use addons\TutorPro\common\jobs\ProcessCorrectionJob;
use addons\TutorPro\common\services\EduTutorService;

/**
 * TutorPro 控制台命令
 * 
 * 用法:
 *   php yii tutor-pro/process        # 处理所有待处理任务
 *   php yii tutor-pro/process --task=xxx  # 处理指定任务
 *   php yii tutor-pro/retry          # 重试失败的任务
 *   php yii tutor-pro/clean          # 清理过期任务
 *   php yii tutor-pro/test           # 测试批改流程
 *   php yii tutor-pro/reanalyze      # 重新分析已有任务
 *   php yii tutor-pro/analyze-coords # 分析API坐标关系
 */
class TutorProController extends Controller
{
    /**
     * 测试批改流程
     */
    public function actionTest()
    {
        echo "=== 测试 EduTutorService::analyzeHomework ===\n\n";
        
        // 获取一张测试图片
        $webroot = 'H:/phpstudy_pro/WWW/YiXiaoAi/web';
        $testImages = glob($webroot . '/uploads/corrected/*.jpg');
        if (empty($testImages)) {
            $testImages = glob(Yii::getAlias('@webroot') . '/uploads/corrected/*.png');
        }
        if (empty($testImages)) {
            echo "No test images found\n";
            return;
        }
        
        $imagePath = $testImages[0];
        echo "Using image: " . basename($imagePath) . "\n";
        
        // 读取图片并转为 base64
        $mimeType = mime_content_type($imagePath);
        $imageBase64 = 'data:' . $mimeType . ';base64,' . base64_encode(file_get_contents($imagePath));
        
        echo "Image size: " . strlen($imageBase64) . " bytes\n\n";
        
        try {
            $result = EduTutorService::analyzeHomework($imageBase64, 'math', 7, $imagePath);

            echo "API Success!\n";
            echo "Questions count: " . count($result['questions'] ?? []) . "\n";
            echo "Has raw_paper_cut: " . (isset($result['raw_paper_cut']) && !empty($result['raw_paper_cut']) ? 'YES' : 'NO') . "\n";
            echo "Has raw_correct: " . (isset($result['raw_correct']) && !empty($result['raw_correct']) ? 'YES' : 'NO') . "\n";
            echo "Has doc_analysis all_lines: " . (isset($result['doc_analysis']['all_lines']) ? count($result['doc_analysis']['all_lines']) : 0) . "\n";
            
            echo "\n=== merged questions 分析 ===\n";
            $questions = $result['questions'] ?? [];
            echo "Count: " . count($questions) . "\n";
            
            $correct = $wrong = $unanswered = $unknown = 0;
            $withAnswer = 0;
            foreach ($questions as $q) {
                $r = $q['correct_result'] ?? 0;
                if ($r === 1) $correct++;
                elseif ($r === 2) $wrong++;
                elseif ($r === 3) $unanswered++;
                else $unknown++;
                
                if (!empty($q['student_answer']) || !empty($q['correct_answer'])) {
                    $withAnswer++;
                }
            }
            echo "Correct: {$correct}, Wrong: {$wrong}, Unanswered: {$unanswered}, Unknown: {$unknown}\n";
            echo "With answer extracted: {$withAnswer}\n\n";
            
            echo "=== First 10 questions detail ===\n";
            foreach (array_slice($questions, 0, 10) as $idx => $q) {
                $status = '';
                if (($q['correct_result'] ?? 0) === 1) $status = '✅';
                elseif (($q['correct_result'] ?? 0) === 2) $status = '❌';
                elseif (($q['correct_result'] ?? 0) === 3) $status = '○';
                else $status = '？';
                
                echo ($idx + 1) . ". [$status]\n";
                echo "   Type: " . ($q['type'] ?? 'N/A') . " (code: " . ($q['type_code'] ?? 'N/A') . ")\n";
                echo "   Stem: " . mb_substr($q['stem'] ?? $q['content'] ?? '', 0, 80) . "\n";
                echo "   Student: '{$q['student_answer']}' | Correct: '{$q['correct_answer']}'\n";
                echo "   Reason: " . mb_substr($q['reason'] ?? '', 0, 100) . "...\n";
                echo "\n";
            }
            
        } catch (\Exception $e) {
            echo "Error: " . $e->getMessage() . "\n";
            echo $e->getTraceAsString() . "\n";
        }
    }
    
    /**
     * 重新分析数据库中的任务
     */
    public function actionReanalyze($taskId = null)
    {
        $pdo = new \PDO('mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');
        
        if ($taskId) {
            $stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_task WHERE task_id = ?");
            $stmt->execute([$taskId]);
        } else {
            $stmt = $pdo->query("SELECT * FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1");
        }
        
        $task = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$task) {
            echo "Task not found\n";
            return;
        }
        
        echo "Task: " . $task['task_id'] . "\n";
        echo "Has raw_paper_cut: " . (empty($task['raw_paper_cut']) ? 'NO' : 'YES') . "\n";
        echo "Has raw_correct: " . (empty($task['raw_correct']) ? 'NO' : 'YES') . "\n\n";
        
        $rawCorrect = json_decode($task['raw_correct'] ?? '{}', true);
        
        if (!empty($rawCorrect)) {
            $imageResults = $rawCorrect['imageResults'] ?? [];
            $allQuestions = [];
            
            foreach ($imageResults as $imageResult) {
                $items = $imageResult['result'] ?? [];
                foreach ($items as $item) {
                    $correctResult = isset($item['correctResult']) ? intval($item['correctResult']) : 0;
                    $slots = $item['slot'] ?? [];
                    
                    if (!empty($slots)) {
                        foreach ($slots as $slot) {
                            $slotResult = isset($slot['correctResult']) ? intval($slot['correctResult']) : $correctResult;
                            $reason = $slot['reason'] ?? '';
                            
                            $studentAnswer = $slot['studentAnswer'] ?? '';
                            if (empty($studentAnswer) && preg_match('/用户作答为([^，。；;、]+)/u', $reason, $matches)) {
                                $studentAnswer = trim($matches[1]);
                            }
                            
                            $correctAnswer = $slot['correctAnswer'] ?? '';
                            if (empty($correctAnswer) && preg_match('/正确结果为([^，。；;、]+)/u', $reason, $matches)) {
                                $correctAnswer = trim($matches[1]);
                            } elseif (empty($correctAnswer) && preg_match('/正确答案为([^，。；;、]+)/u', $reason, $matches)) {
                                $correctAnswer = trim($matches[1]);
                            }
                            
                            $allQuestions[] = [
                                'correct_result' => $slotResult,
                                'student_answer' => $studentAnswer,
                                'correct_answer' => $correctAnswer,
                                'reason' => $reason,
                            ];
                        }
                    } else {
                        $reason = $item['reason'] ?? '';
                        $studentAnswer = $item['studentAnswer'] ?? '';
                        if (empty($studentAnswer) && preg_match('/用户作答为([^，。；;、]+)/u', $reason, $matches)) {
                            $studentAnswer = trim($matches[1]);
                        }
                        
                        $correctAnswer = $item['correctAnswer'] ?? '';
                        if (empty($correctAnswer) && preg_match('/正确结果为([^，。；;、]+)/u', $reason, $matches)) {
                            $correctAnswer = trim($matches[1]);
                        }
                        
                        $allQuestions[] = [
                            'correct_result' => $correctResult,
                            'student_answer' => $studentAnswer,
                            'correct_answer' => $correctAnswer,
                            'reason' => $reason,
                        ];
                    }
                }
            }
            
            echo "Extracted " . count($allQuestions) . " questions from raw_correct\n\n";
            
            $correct = $wrong = $unanswered = $unknown = 0;
            foreach ($allQuestions as $q) {
                if ($q['correct_result'] === 1) $correct++;
                elseif ($q['correct_result'] === 2) $wrong++;
                elseif ($q['correct_result'] === 3) $unanswered++;
                else $unknown++;
            }
            
            echo "Correct: {$correct}, Wrong: {$wrong}, Unanswered: {$unanswered}, Unknown: {$unknown}\n\n";
            
            // 更新数据库
            $details = [];
            foreach ($allQuestions as $idx => $q) {
                $isCorrect = null;
                if ($q['correct_result'] === 1) $isCorrect = true;
                elseif ($q['correct_result'] === 2) $isCorrect = false;
                
                $details[] = [
                    'id' => $idx + 1,
                    'question_text' => '',
                    'correct_result' => $q['correct_result'],
                    'is_correct' => $isCorrect,
                    'student_answer' => $q['student_answer'],
                    'correct_answer' => $q['correct_answer'],
                    'solution' => $q['reason'],
                ];
            }
            
            $resultData = json_encode([
                'details' => $details,
                'summary' => [
                    'correct' => $correct,
                    'wrong' => $wrong,
                    'unanswered' => $unanswered,
                ]
            ], JSON_UNESCAPED_UNICODE);
            
            $stmt = $pdo->prepare("UPDATE rf_addon_tutor_task SET result_data = ? WHERE task_id = ?");
            $stmt->execute([$resultData, $task['task_id']]);
            
            echo "Updated successfully!\n";
        }
    }
    
    /**
     * 处理待处理任务
     */
    public function actionProcess($task = null)
    {
        $pdo = new \PDO('mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');
        
        if ($task) {
            $stmt = $pdo->prepare("SELECT task_id FROM rf_addon_tutor_task WHERE task_id = ? AND status = 'pending'");
            $stmt->execute([$task]);
            $pending = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$pending) {
                echo "Task not found or not pending\n";
                return;
            }
            $taskIds = [$task];
        } else {
            $stmt = $pdo->query("SELECT task_id FROM rf_addon_tutor_task WHERE status = 'pending' ORDER BY id LIMIT 10");
            $taskIds = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        }
        
        if (empty($taskIds)) {
            echo "No pending tasks\n";
            return;
        }
        
        echo "Found " . count($taskIds) . " pending tasks\n";
        
        foreach ($taskIds as $taskId) {
            echo "Processing: {$taskId}\n";
            $this->processTaskDirectly($taskId);
        }
    }
    
    /**
     * 状态统计
     */
    public function actionStatus()
    {
        $pdo = new \PDO('mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');
        
        $stmt = $pdo->query("SELECT status, COUNT(*) as cnt FROM rf_addon_tutor_task GROUP BY status");
        $stats = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        
        echo "=== TutorPro 任务统计 ===\n";
        echo "--------------------------------------------------\n";
        
        $total = 0;
        foreach ($stats as $stat) {
            echo str_pad($stat['status'], 30) . $stat['cnt'] . "\n";
            $total += $stat['cnt'];
        }
        
        echo "--------------------------------------------------\n";
        echo "总计: {$total}\n";
    }
    
    /**
     * 分析两个API之间的坐标对应关系
     */
    public function actionAnalyzeCoords($taskId = null)
    {
        $pdo = new \PDO('mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');
        
        if ($taskId) {
            $stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_task WHERE task_id = ?");
            $stmt->execute([$taskId]);
        } else {
            $stmt = $pdo->query("SELECT * FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1");
        }
        
        $task = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$task) {
            echo "Task not found\n";
            return;
        }
        
        echo "=== 任务ID: {$task['task_id']} ===\n\n";
        
        // 分析 raw_paper_cut
        $paperCut = json_decode($task['raw_paper_cut'] ?? '{}', true);
        if (empty($paperCut)) {
            echo "❌ raw_paper_cut 为空\n";
        } else {
            echo "=== 切题 API (paper_cut_edu) ===\n";
            
            $qusResults = $paperCut['qus_result'] ?? [];
            echo "题目数量: " . count($qusResults) . "\n\n";
            
            foreach ($qusResults as $idx => $qus) {
                if ($idx >= 5) {
                    echo "... 还有 " . (count($qusResults) - 5) . " 道题\n";
                    break;
                }
                
                $loc = $qus['qus_location'] ?? [];
                $points = $loc['points'] ?? [];
                $locX = $points[0]['x'] ?? 0;
                $locY = $points[0]['y'] ?? 0;
                
                echo "[Q{$idx}] qus_location: ({$locX}, {$locY})\n";
                
                $elements = $qus['qus_element'] ?? [];
                foreach ($elements as $eIdx => $elem) {
                    $typeNames = [0 => '题干', 1 => '子题', 2 => '学生答案', 3 => '选项', 4 => '配图', 5 => '参考答案'];
                    $typeName = $typeNames[$elem['elem_type'] ?? '?'] ?? '其他';
                    
                    $elemLoc = $elem['elem_location'] ?? [];
                    $elemPoints = $elemLoc['points'] ?? [];
                    $elemX = $elemPoints[0]['x'] ?? 0;
                    $elemY = $elemPoints[0]['y'] ?? 0;
                    
                    $words = $elem['elem_word'] ?? [];
                    $text = '';
                    foreach ($words as $w) {
                        $text .= $w['word'] ?? '';
                    }
                    
                    if ($elem['elem_type'] == 2) {
                        echo "    [$eIdx] type={$elem['elem_type']} ($typeName), 位置=($elemX, $elemY)\n";
                        foreach ($words as $w) {
                            $wl = $w['word_location'] ?? [];
                            $isMark = preg_match('/^[√×✓✗]$/u', $w['word'] ?? '');
                            $markStr = $isMark ? " 【批改符号】" : '';
                            echo "        '{$w['word']}' ({$wl['left']}, {$wl['top']}) {$w['word_type']}{$markStr}\n";
                        }
                    }
                }
                echo "\n";
            }
        }
        
        // 分析 raw_correct
        $rawCorrect = json_decode($task['raw_correct'] ?? '{}', true);
        if (empty($rawCorrect)) {
            echo "\n❌ raw_correct 为空\n";
        } else {
            echo "\n\n=== 批改 API (correct_edu) ===\n";
            echo "顶层键: " . implode(', ', array_keys($rawCorrect)) . "\n";
            
            if (isset($rawCorrect['resultImage'])) {
                echo "✅ 顶层有 resultImage: " . strlen($rawCorrect['resultImage']) . " 字符\n";
            } else {
                echo "❌ 顶层没有 resultImage\n";
            }
            
            $imageResults = $rawCorrect['imageResults'] ?? [];
            echo "imageResults 数量: " . count($imageResults) . "\n";
            
            if (!empty($imageResults)) {
                if (isset($imageResults[0]['resultImage'])) {
                    echo "✅ imageResult[0] 有 resultImage: " . strlen($imageResults[0]['resultImage']) . " 字符\n";
                }
                
                $results = $imageResults[0]['result'] ?? [];
                echo "result 数量: " . count($results) . "\n\n";
                
                $count = 0;
                foreach ($results as $item) {
                    if ($count++ >= 5) break;
                    
                    $loc = $item['location'] ?? [];
                    $hwArea = [];
                    $slots = $item['slot'] ?? [];
                    
                    if (!empty($slots) && isset($slots[0]['handwritingArea'])) {
                        $hwArea = $slots[0]['handwritingArea'];
                    }
                    
                    $x = $hwArea['left_x'] ?? $loc['left_x'] ?? 0;
                    $y = $hwArea['left_y'] ?? $loc['left_y'] ?? 0;
                    
                    echo "[R{$count}] location: ($x, $y)\n";
                    
                    if (!empty($slots)) {
                        foreach ($slots as $sIdx => $slot) {
                            $hw = $slot['handwritingArea'] ?? [];
                            $hwX = $hw['left_x'] ?? 0;
                            $hwY = $hw['left_y'] ?? 0;
                            
                            echo "    slot[$sIdx]: ($hwX, $hwY)\n";
                            echo "    studentAnswer: " . ($slot['studentAnswer'] ?? 'N/A') . "\n";
                            echo "    correctAnswer: " . ($slot['correctAnswer'] ?? 'N/A') . "\n";
                            echo "    reason: " . mb_substr($slot['reason'] ?? '', 0, 80) . "...\n\n";
                        }
                    }
                }
            }
        }
        
        // 分析最终结果
        $resultData = json_decode($task['result_data'] ?? '{}', true);
        if (!empty($resultData)) {
            echo "\n\n=== 最终合并结果 ===\n";
            $questions = $resultData['questions'] ?? $resultData['details'] ?? [];
            echo "题目数量: " . count($questions) . "\n\n";
            
            $count = 0;
            foreach ($questions as $q) {
                if ($count++ >= 5) break;
                
                $status = '';
                if (($q['correct_result'] ?? 0) === 1) $status = '✅';
                elseif (($q['correct_result'] ?? 0) === 2) $status = '❌';
                else $status = '○';
                
                echo "[{$count}] $status\n";
                echo "    stem: " . mb_substr($q['stem'] ?? '', 0, 50) . "\n";
                echo "    student_answer: " . ($q['student_answer'] ?? 'N/A') . "\n";
                echo "    correct_answer: " . ($q['correct_answer'] ?? 'N/A') . "\n";
                echo "    location: (" . ($q['location_x'] ?? 'N/A') . ", " . ($q['location_y'] ?? 'N/A') . ")\n\n";
            }
        }
    }
    
    /**
     * 直接同步处理任务
     */
    private function processTaskDirectly($taskId)
    {
        echo "开始同步处理任务: {$taskId}\n";
        
        try {
            set_time_limit(120);
            
            $job = new ProcessCorrectionJob(['taskId' => $taskId]);
            $job->executeDirectly();
            
            echo "✓ 任务处理完成: {$taskId}\n";
            
            $task = Task::findByTaskId($taskId);
            if ($task) {
                echo "  - 状态: {$task->status}\n";
                echo "  - 结果: " . ($task->results ? '有数据' : '无数据') . "\n";
            }
            
        } catch (\Exception $e) {
            echo "✗ 处理失败: " . $e->getMessage() . "\n";
        }
    }
    
    /**
     * 调试：查看题目位置和批改痕迹信息
     */
    public function actionDebug($taskId = null)
    {
        $pdo = new \PDO('mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');
        
        if ($taskId) {
            $stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_task WHERE task_id = ?");
            $stmt->execute([$taskId]);
        } else {
            $stmt = $pdo->query("SELECT * FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1");
        }
        
        $task = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$task) {
            echo "Task not found\n";
            return;
        }
        
        echo "=== Task: {$task['task_id']} ===\n";
        echo "Corrected image: {$task['corrected_image']}\n\n";
        
        $questions = json_decode($task['questions'] ?? '[]', true);
        echo "Questions count: " . count($questions) . "\n\n";
        
        echo "=== First 15 questions location for correction mark ===\n";
        foreach (array_slice($questions, 0, 15) as $i => $q) {
            $loc = $q['location'] ?? [];
            $locX = $q['location_x'] ?? ($loc['left'] ?? 0);
            $locY = $q['location_y'] ?? ($loc['top'] ?? 0);
            $result = $q['correct_result'] ?? 0;
            $mark = $q['correction_mark'] ?? 'none';
            $stem = mb_substr($q['stem'] ?? '', 0, 25);
            
            $statusStr = $result === 1 ? 'correct' : ($result === 2 ? 'wrong' : ($result === 3 ? 'unanswered' : 'unknown'));
            echo ($i+1) . ". [$statusStr] mark=$mark loc=($locX, $locY) stem=\"$stem\"\n";
        }
    }

    /**
     * 调试：查看 doc_analysis 的 all_lines 数据
     */
    public function actionDebugDoc($taskId = null)
    {
        $pdo = new \PDO('mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');

        if ($taskId) {
            $stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_task WHERE task_id = ?");
            $stmt->execute([$taskId]);
        } else {
            $stmt = $pdo->query("SELECT * FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1");
        }

        $task = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$task) {
            echo "Task not found\n";
            return;
        }

        echo "=== Task: {$task['task_id']} ===\n";

        $rawDoc = json_decode($task['raw_doc_analysis'] ?? '{}', true);
        $allLines = $rawDoc['all_lines'] ?? [];
        echo "All lines count: " . count($allLines) . "\n\n";

        // Find lines with math expressions (numbers, operators)
        $mathLines = [];
        foreach ($allLines as $i => $line) {
            $text = $line['text'] ?? '';
            if (preg_match('/[\d×x÷\-\+\*\(\)=]/u', $text) && mb_strlen($text) > 1) {
                $loc = $line['location'] ?? [];
                $mathLines[] = [
                    'idx' => $i,
                    'text' => $text,
                    'top' => $loc['top'] ?? 0,
                    'left' => $loc['left'] ?? 0,
                    'width' => $loc['width'] ?? 0,
                    'height' => $loc['height'] ?? 0,
                ];
            }
        }

        echo "=== Lines with math expressions ===\n";
        foreach ($mathLines as $l) {
            printf("%3d [left=%5.0f, top=%5.0f, w=%4.0f, h=%3.0f] %s\n",
                $l['idx'], $l['left'], $l['top'], $l['width'], $l['height'], $l['text']);
        }
    }

    /**
     * 调试：查看批改slot与题干匹配情况
     */
    public function actionDebugMatch($taskId = null)
    {
        $pdo = new \PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'root', '402203');

        if ($taskId) {
            $stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_task WHERE task_id = ?");
            $stmt->execute([$taskId]);
        } else {
            $stmt = $pdo->query("SELECT * FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1");
        }

        $task = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$task) {
            echo "Task not found\n";
            return;
        }

        echo "=== Task: {$task['task_id']} ===\n";

        $rawCorrect = json_decode($task['raw_correct'] ?? '{}', true);
        $rawDoc = json_decode($task['raw_doc_analysis'] ?? '{}', true);
        $docLines = $rawDoc['all_lines'] ?? [];

        // 合并行
        require_once Yii::getAlias('@addons/TutorPro/common/services/EduTutorService.php');
        $mergedLines = \addons\TutorPro\common\services\EduTutorService::mergeDocLinesPublic($docLines);

        // 从 raw_correct 中提取 questions（结构：imageResults[].result[].slot[]）
        $questions = [];
        $imageResults = $rawCorrect['imageResults'] ?? [];
        foreach ($imageResults as $imageResult) {
            $items = $imageResult['result'] ?? [];
            foreach ($items as $item) {
                $slots = $item['slot'] ?? [];
                foreach ($slots as $slot) {
                    $slotX = $slot['location']['left'] ?? $slot['loc_x'] ?? 0;
                    $slotY = $slot['location']['top'] ?? $slot['loc_y'] ?? 0;
                    $slot['loc_x'] = $slotX;
                    $slot['loc_y'] = $slotY;
                    $questions[] = $slot;
                }
            }
        }

        echo "Questions count: " . count($questions) . "\n";
        echo "Merged doc lines count: " . count($mergedLines) . "\n\n";

        echo "=== First 5 questions with slot coordinates ===\n";
        foreach (array_slice($questions, 0, 5) as $i => $q) {
            $slotX = $q['loc_x'] ?? 0;
            $slotY = $q['loc_y'] ?? 0;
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

    /**
     * 创建测试报告（用于测试前端页面）
     */
    public function actionCreateTestReport($studentId = 9)
    {
        $pdo = new \PDO('mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');
        
        $now = time();
        $today = date('Y-m-d');
        
        // 检查是否已有今日报告
        $stmt = $pdo->prepare("SELECT id FROM rf_addon_tutor_report WHERE user_id = ? AND type = 'weekly' AND report_date = ?");
        $stmt->execute([$studentId, $today]);
        if ($stmt->fetch()) {
            echo "今日周报已存在\n";
            return;
        }
        
        // 创建带完整 AI 分析的测试报告
        $aiAnalysis = [
            'error_types' => [
                [
                    'type' => '计算失误',
                    'count' => 5,
                    'percentage' => 35.7,
                    'examples' => ['78 × 8 = 624', '45 × 12 = 540', '168 ÷ 7 = 24'],
                    'suggestions' => '加强口算和笔算练习，注意运算顺序，建议每天做10道计算题巩固。'
                ],
                [
                    'type' => '审题不清',
                    'count' => 4,
                    'percentage' => 28.6,
                    'examples' => ['未注意单位换算', '漏看关键词"多"和"少"'],
                    'suggestions' => '做题时养成圈画关键词的习惯，读题至少两遍再作答。'
                ],
                [
                    'type' => '概念混淆',
                    'count' => 3,
                    'percentage' => 21.4,
                    'examples' => ['分数与小数的互化', '周长与面积的区别'],
                    'suggestions' => '系统复习相关概念，做一些对比辨析题，明确区分易混概念。'
                ],
                [
                    'type' => '其他失误',
                    'count' => 2,
                    'percentage' => 14.3,
                    'examples' => ['书写不规范导致误读', '草稿纸使用混乱'],
                    'suggestions' => '保持卷面整洁，草稿纸分区使用，方便检查。'
                ]
            ],
            'weak_subjects' => [
                [
                    'subject' => '数学',
                    'total_errors' => 14,
                    'main_problems' => '计算能力和应用题理解需要加强，特别是乘除法运算和多步骤问题',
                    'improvement_priority' => '高'
                ]
            ],
            'summary' => '本周共完成14道练习题，正确率约43%。主要问题集中在计算失误（35.7%）和审题不清（28.6%），需要加强基础运算能力和阅读理解训练。建议每天进行10分钟计算练习，并养成圈画关键词的习惯。',
            'improvement_suggestions' => [
                '每天坚持10道计算题练习，重点练习乘除法和混合运算',
                '做应用题时先圈画关键词，理解题意后再作答',
                '复习分数和小数的互化规则，做对比练习',
                '建立错题本，记录每道错题的原因和正确解法',
                '周末安排1小时专门回顾本周错题，确保同类问题不再出错'
            ]
        ];
        
        $summaryData = json_encode([
            'total_mistakes' => 14,
            'student_name' => '测试学生',
            'grade_level' => '四年级',
            'ai_analysis' => $aiAnalysis,
            'generated_at' => date('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE);
        
        $stmt = $pdo->prepare("INSERT INTO rf_addon_tutor_report (user_id, type, report_date, total_questions, correct_count, accuracy_rate, summary_data, created_at) VALUES (?, 'weekly', ?, 14, 6, 42.9, ?, ?)");
        $stmt->execute([$studentId, $today, $summaryData, $now]);
        
        $reportId = $pdo->lastInsertId();
        echo "✓ 测试报告创建成功！ID: $reportId\n";
        echo "  - 学生ID: $studentId\n";
        echo "  - 类型: 周报\n";
        echo "  - 日期: $today\n";
        echo "  - 包含: " . count($aiAnalysis['error_types']) . " 种错误类型\n";
        echo "  - 包含: " . count($aiAnalysis['improvement_suggestions']) . " 条改进建议\n";
    }
    
    /**
     * 查看报告数据
     */
    public function actionShowReport($studentId = 9)
    {
        $pdo = new \PDO('mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');
        
        $stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_report WHERE user_id = ? ORDER BY id DESC LIMIT 3");
        $stmt->execute([$studentId]);
        
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            echo "=== 报告 ID: {$row['id']} ===\n";
            echo "类型: {$row['type']}, 日期: {$row['report_date']}, 创建: " . date('Y-m-d H:i', $row['created_at']) . "\n";
            echo "总题数: {$row['total_questions']}, 正确: {$row['correct_count']}, 正确率: {$row['accuracy_rate']}%\n";
            
            $summaryData = json_decode($row['summary_data'] ?? '{}', true);
            if (!empty($summaryData)) {
                echo "summary_data 键: " . implode(', ', array_keys($summaryData)) . "\n";
                if (isset($summaryData['ai_analysis'])) {
                    $ai = $summaryData['ai_analysis'];
                    echo "ai_analysis 键: " . implode(', ', array_keys($ai)) . "\n";
                    if (isset($ai['error_types'])) {
                        echo "错误类型数: " . count($ai['error_types']) . "\n";
                    }
                    if (isset($ai['summary'])) {
                        echo "总结: " . mb_substr($ai['summary'], 0, 100) . "...\n";
                    }
                } else {
                    echo "⚠️ 警告: summary_data 中没有 ai_analysis 字段！\n";
                }
            } else {
                echo "⚠️ 警告: summary_data 为空！\n";
            }
            echo "\n";
        }
    }

    /**
     * 测试添加学生
     */
    public function actionTestStudent($classId = 3)
    {
        echo "=== Testing Student Add for class_id={$classId} ===\n\n";
        
        // 检查班级是否存在
        $class = \addons\TutorPro\common\models\TutorClass::findOne($classId);
        if (!$class) {
            echo "班级不存在！\n";
            return;
        }
        echo "班级: {$class->name} ({$class->grade_name})\n";
        
        // 模拟 POST 数据
        $postData = [
            'class_id' => (string)$classId,
            'student_no' => 'TEST' . time(),
            'name' => '测试学生' . date('His'),
            'gender' => '1',
            'phone' => '13800138000',
        ];
        
        echo "POST Data:\n";
        var_export($postData);
        echo "\n\n";
        
        // 创建新学生模型
        $model = new \addons\TutorPro\common\models\TutorStudent();
        
        echo "Before load - class_id: " . $model->class_id . "\n";
        
        // 手动设置 class_id
        $classIdFromPost = $postData['class_id'] ?? $classId;
        $model->class_id = $classIdFromPost;
        
        echo "After setting class_id: " . $model->class_id . "\n";
        
        // 加载数据（使用空字符串加载所有裸字段名，与控制器保持一致）
        $model->load($postData, '');
        
        echo "After load - name: " . $model->name . "\n";
        echo "After load - class_id: " . $model->class_id . "\n";
        echo "Model attributes:\n";
        var_export($model->attributes);
        echo "\n\n";
        
        // 检查验证
        echo "Validating...\n";
        if (!$model->validate()) {
            echo "Validation errors:\n";
            print_r($model->getFirstErrors());
            return;
        } else {
            echo "Validation passed.\n";
        }
        
        // 尝试保存
        echo "\nTrying to save...\n";
        if ($model->save()) {
            echo "SUCCESS! Student ID: " . $model->id . "\n";
            echo "Name: {$model->name}, Class_id: {$model->class_id}\n";
        } else {
            echo "Save failed!\n";
            echo "hasErrors: " . ($model->hasErrors() ? 'Yes' : 'No') . "\n";
            if ($model->hasErrors()) {
                print_r($model->getFirstErrors());
            }
        }
    }

    /**
     * 测试网页POST格式的load()
     */
    public function actionTestWebStudent($classId = 3)
    {
        echo "=== 测试网页POST格式 ===\n\n";
        
        // 模拟网页表单POST数据（裸字段名，与网页表单一致）
        $postData = [
            'class_id' => (string)$classId,
            'name' => '网页POST测试' . date('His'),
            'student_no' => 'WEB' . time(),
            'gender' => '1',
            'phone' => '13900000000',
        ];
        
        echo "POST数据:\n";
        var_export($postData);
        echo "\n\n";
        
        // 创建模型
        $model = new \addons\TutorPro\common\models\TutorStudent();
        $model->class_id = $classId;
        
        echo "load()前 - name: " . ($model->name ?: 'NULL') . ", class_id: " . $model->class_id . "\n";
        
        // 测试 load($postData, '') - 控制器使用的格式
        $loaded = $model->load($postData, '');
        
        echo "load()返回: " . ($loaded ? 'true' : 'false') . "\n";
        echo "load()后 - name: " . ($model->name ?: 'NULL') . ", class_id: " . $model->class_id . "\n";
        
        if (!$model->name) {
            echo "\n❌ 问题确认：load() 没有加载任何数据！\n";
            echo "这说明网页POST提交时数据没有被正确加载。\n";
        } else {
            echo "\n✅ load() 正常工作\n";
            if ($model->save()) {
                echo "✅ 保存成功！ID: {$model->id}\n";
            } else {
                echo "❌ 保存失败\n";
            }
        }
    }

    /**
     * 直接执行指定任务（强制重新处理，忽略当前状态）
     * 
     * 用法: php yii tutor-pro/execute task_xxx 1
     */
    public function actionExecute($taskId = null, $reset = 0)
    {
        if (!$taskId) {
            echo "用法: php yii tutor-pro/execute <task_id> [--reset]\n";
            echo "示例: php yii tutor-pro/execute task_1777452337_4363\n";
            return;
        }

        $pdo = new \PDO('mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');
        
        // 检查任务是否存在
        $stmt = $pdo->prepare("SELECT task_id, status, images FROM rf_addon_tutor_task WHERE task_id = ?");
        $stmt->execute([$taskId]);
        $task = $stmt->fetch(\PDO::FETCH_ASSOC);
        
        if (!$task) {
            echo "❌ 任务不存在: {$taskId}\n";
            return;
        }

        echo "=== 开始处理任务: {$taskId} ===\n";
        echo "当前状态: {$task['status']}\n";
        
        // 如果指定 --reset，重置状态为 pending
        if ($reset || $task['status'] === 'submitting') {
            $stmt = $pdo->prepare("UPDATE rf_addon_tutor_task SET status = 'pending', result_status = 'pending', submit_status = 'pending' WHERE task_id = ?");
            $stmt->execute([$taskId]);
            echo "✅ 状态已重置为 pending\n";
        }
        
        echo "\n";
        
        // 调用 ProcessCorrectionJob::executeDirectly() 处理
        $this->processTaskDirectly($taskId);
    }
}
