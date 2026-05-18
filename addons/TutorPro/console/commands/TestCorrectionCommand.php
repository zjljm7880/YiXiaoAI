<?php

namespace addons\TutorPro\console\commands;

use Yii;
use yii\console\Controller;
use addons\TutorPro\common\services\EduTutorService;

/**
 * 测试批改流程
 */
class TestCorrectionCommand extends Controller
{
    /**
     * 测试完整批改流程
     */
    public function actionTest()
    {
        echo "=== 测试 EduTutorService::analyzeHomework ===\n\n";
        
        // 获取一张测试图片
        $testImages = glob(Yii::getAlias('@webroot') . '/uploads/corrected/*.jpg');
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
            
            // 分析 raw_correct 数据
            if (!empty($result['raw_correct'])) {
                echo "\n=== raw_correct 数据分析 ===\n";
                $rawCorrect = $result['raw_correct'];
                $imageResults = $rawCorrect['imageResults'] ?? [];
                echo "ImageResults count: " . count($imageResults) . "\n";
                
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
                                
                                // 提取学生答案
                                $studentAnswer = $slot['studentAnswer'] ?? '';
                                if (empty($studentAnswer) && preg_match('/用户作答为([^，。；;、]+)/u', $reason, $matches)) {
                                    $studentAnswer = trim($matches[1]);
                                }
                                
                                // 提取正确答案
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
                
                echo "Total questions from raw_correct: " . count($allQuestions) . "\n";
                
                // 统计
                $correct = $wrong = $unanswered = $unknown = 0;
                foreach ($allQuestions as $q) {
                    if ($q['correct_result'] === 1) $correct++;
                    elseif ($q['correct_result'] === 2) $wrong++;
                    elseif ($q['correct_result'] === 3) $unanswered++;
                    else $unknown++;
                }
                
                echo "Correct: {$correct}, Wrong: {$wrong}, Unanswered: {$unanswered}, Unknown: {$unknown}\n\n";
                
                echo "=== 详细列表 ===\n";
                foreach ($allQuestions as $idx => $q) {
                    $status = '';
                    if ($q['correct_result'] === 1) $status = '✅';
                    elseif ($q['correct_result'] === 2) $status = '❌';
                    elseif ($q['correct_result'] === 3) $status = '○';
                    else $status = '？';
                    
                    echo ($idx + 1) . ". {$status} | 学生: {$q['student_answer']} | 正确答案: {$q['correct_answer']}\n";
                }
            }
            
            // 分析 merged questions
            echo "\n=== merged questions 分析 ===\n";
            $questions = $result['questions'] ?? [];
            echo "Count: " . count($questions) . "\n";
            
            $correct = $wrong = $unanswered = $unknown = 0;
            foreach ($questions as $q) {
                $r = $q['correct_result'] ?? 0;
                if ($r === 1) $correct++;
                elseif ($r === 2) $wrong++;
                elseif ($r === 3) $unanswered++;
                else $unknown++;
            }
            echo "Correct: {$correct}, Wrong: {$wrong}, Unanswered: {$unanswered}, Unknown: {$unknown}\n";
            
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
        $pdo = new \PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
        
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
        
        // 解析原始数据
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
            
            // 统计
            $correct = $wrong = $unanswered = $unknown = 0;
            foreach ($allQuestions as $q) {
                if ($q['correct_result'] === 1) $correct++;
                elseif ($q['correct_result'] === 2) $wrong++;
                elseif ($q['correct_result'] === 3) $unanswered++;
                else $unknown++;
            }
            
            echo "Correct: {$correct}, Wrong: {$wrong}, Unanswered: {$unanswered}, Unknown: {$unknown}\n\n";
            
            // 构建新的 details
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
            
            // 更新数据库
            $existingResults = json_decode($task['results'] ?? '{}', true);
            $existingResults['details'] = $details;
            $existingResults['summary']['total_questions'] = count($details);
            $existingResults['summary']['correct_count'] = $correct;
            $existingResults['summary']['wrong_count'] = $wrong;
            $existingResults['summary']['unanswered_count'] = $unanswered;
            $existingResults['summary']['score'] = count($details) > 0 ? round(($correct + $unanswered) / count($details) * 100) : 0;
            
            $newResults = json_encode($existingResults, JSON_UNESCAPED_UNICODE);
            
            $update = $pdo->prepare("UPDATE rf_addon_tutor_task SET results = ? WHERE id = ?");
            $update->execute([$newResults, $task['id']]);
            
            echo "Updated successfully!\n";
            
        } else {
            echo "No raw_correct data found. Please upload a new image.\n";
        }
    }
}
