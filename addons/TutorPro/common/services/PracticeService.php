<?php

namespace addons\TutorPro\common\services;

use Yii;
use addons\TutorPro\common\models\Task;

/**
 * 练习服务
 * 
 * 处理练习相关的业务逻辑：
 * 1. 更新练习记录（批改完成后）
 * 2. 判定掌握状态
 * 3. 更新错题掌握等级
 * 4. 生成学习报告
 */
class PracticeService
{
    /**
     * 处理练习批改完成后的逻辑
     * 
     * @param int $practiceId 练习ID
     * @param int $studentId 学生ID
     * @param array $correctionResult 批改结果
     * @param string $submitImage 提交的图片路径
     */
    public static function handlePracticeCompleted($practiceId, $studentId, $correctionResult, $submitImage = '')
    {
        try {
            $db = Yii::$app->db;
            $now = time();
            
            // 1. 更新练习记录
            $totalQuestions = $correctionResult['summary']['total'] ?? 0;
            $correctCount = $correctionResult['summary']['correct'] ?? 0;
            $wrongCount = $correctionResult['summary']['wrong'] ?? 0;
            $score = $correctionResult['summary']['score'] ?? 0;
            $accuracy = $totalQuestions > 0 ? round($correctCount / $totalQuestions * 100) : 0;
            
            // 获取练习信息
            $practice = $db->createCommand("SELECT * FROM rf_addon_tutor_practice WHERE id = :id", [':id' => $practiceId])->queryOne();
            
            // 判断是否掌握（正确率 >= 目标正确率）
            $targetScore = $practice['target_score'] ?? 80;
            $mastered = ($accuracy >= $targetScore) ? 1 : 0;
            
            // 更新练习记录
            $db->createCommand()->update('rf_addon_tutor_practice_record', [
                'total_questions' => $totalQuestions,
                'correct_count' => $correctCount,
                'wrong_count' => $wrongCount,
                'score' => $score,
                'accuracy' => $accuracy,
                'mastered' => $mastered,
                'details' => json_encode($correctionResult, JSON_UNESCAPED_UNICODE),
                'status' => 2, // 已完成
                'updated_at' => $now,
            ], [
                'practice_id' => $practiceId,
                'student_id' => $studentId,
                'status' => 1, // 只更新待批改的记录
            ])->execute();
            
            // 2. 更新练习状态
            $db->createCommand()->update('rf_addon_tutor_practice', [
                'status' => 2, // 已批改
                'updated_at' => $now,
            ], ['id' => $practiceId])->execute();
            
            // 3. 更新错题的掌握等级
            self::updateMistakeMastery($practice['mistake_id'], $studentId, $mastered, $accuracy, $now);
            
            // 4. 生成练习报告（可选，异步）
            self::generatePracticeReport($practiceId, $studentId);
            
            Yii::info("练习 {$practiceId} 批改完成: 正确率={$accuracy}%, 掌握={$mastered}", 'tutor');
            
            return [
                'success' => true,
                'accuracy' => $accuracy,
                'mastered' => $mastered,
            ];
            
        } catch (\Exception $e) {
            Yii::error("处理练习完成失败: " . $e->getMessage(), 'tutor');
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
    
    /**
     * 更新错题的掌握等级
     * 
     * @param int $mistakeId 错题ID
     * @param int $studentId 学生ID
     * @param int $mastered 是否掌握
     * @param int $accuracy 本次正确率
     * @param int $now 当前时间戳
     */
    private static function updateMistakeMastery($mistakeId, $studentId, $mastered, $accuracy, $now)
    {
        try {
            $db = Yii::$app->db;
            
            // 获取当前错题信息
            $mistake = $db->createCommand("SELECT * FROM rf_addon_tutor_mistake WHERE id = :id", [':id' => $mistakeId])->queryOne();
            
            if (!$mistake) {
                return false;
            }
            
            // 更新练习次数
            $practiceCount = ($mistake['practice_count'] ?? 0) + 1;
            
            // 判断掌握等级
            // 0: 未学, 1: 学习中, 2: 已掌握
            $masteryLevel = 1; // 默认学习中
            
            // 如果本次掌握
            if ($mastered == 1) {
                // 如果之前已掌握，保持已掌握
                if ($mistake['mastery_level'] == 2) {
                    $masteryLevel = 2;
                }
                // 连续3次达到80%以上则标记为已掌握
                elseif ($practiceCount >= 3 && $accuracy >= 80) {
                    $masteryLevel = 2;
                } else {
                    $masteryLevel = 1;
                }
            } else {
                // 本次未掌握，重置为学习中
                $masteryLevel = 1;
            }
            
            // 更新错题表
            $db->createCommand()->update('rf_addon_tutor_mistake', [
                'practice_count' => $practiceCount,
                'mastery_level' => $masteryLevel,
                'last_practice_at' => $now,
                // 如果达到已掌握状态，也更新mastered字段
                'mastered' => ($masteryLevel == 2) ? 1 : ($mistake['mastered'] ?? 0),
            ], ['id' => $mistakeId])->execute();
            
            return true;
            
        } catch (\Exception $e) {
            Yii::error("更新错题掌握等级失败: " . $e->getMessage(), 'tutor');
            return false;
        }
    }
    
    /**
     * 生成练习报告
     * 
     * @param int $practiceId 练习ID
     * @param int $studentId 学生ID
     */
    private static function generatePracticeReport($practiceId, $studentId)
    {
        try {
            $db = Yii::$app->db;
            $now = time();
            
            // 获取练习信息
            $practice = $db->createCommand("SELECT * FROM rf_addon_tutor_practice WHERE id = :id", [':id' => $practiceId])->queryOne();
            
            // 获取最新批改记录
            $record = $db->createCommand("
                SELECT * FROM rf_addon_tutor_practice_record 
                WHERE practice_id = :pid AND status = 2
                ORDER BY updated_at DESC LIMIT 1
            ", [':pid' => $practiceId])->queryOne();
            
            if (!$practice || !$record) {
                return false;
            }
            
            // 生成报告编号
            $reportNo = 'RPT' . date('YmdHis') . sprintf('%04d', $studentId);
            
            // 获取学生信息
            $student = $db->createCommand("SELECT * FROM rf_addon_tutor_student WHERE id = :id", [':id' => $studentId])->queryOne();
            
            // 判断是否掌握
            $mastered = ($record['accuracy'] >= $practice['target_score']) ? 1 : 0;
            
            // 保存报告
            $db->createCommand()->insert('rf_addon_tutor_report', [
                'report_no' => $reportNo,
                'student_id' => $studentId,
                'student_name' => $student['realname'] ?? $student['nickname'] ?? '',
                'teacher_id' => $practice['teacher_id'] ?? 0,
                'report_type' => 1, // 练习报告
                'period_start' => $practice['created_at'],
                'period_end' => $now,
                'total_mistakes' => 1,
                'total_practices' => 1,
                'total_correct' => $record['correct_count'],
                'total_questions' => $record['total_questions'],
                'accuracy' => $record['accuracy'],
                'mastered_count' => $mastered,
                'unmastered_count' => $mastered ? 0 : 1,
                'weak_subjects' => json_encode([
                    [
                        'subject' => $practice['subject'],
                        'subject_name' => self::getSubjectName($practice['subject']),
                        'accuracy' => $record['accuracy'],
                    ]
                ], JSON_UNESCAPED_UNICODE),
                'suggestions' => $mastered 
                    ? "本次练习正确率达到{$record['accuracy']}%，已掌握该类型题目！继续保持。"
                    : "本次练习正确率为{$record['accuracy']}%，未达到{$practice['target_score']}%的目标，建议继续练习。",
                'mastery_summary' => "针对练习完成{$record['total_questions']}道题，正确{$record['correct_count']}道，正确率{$record['accuracy']}%。",
                'send_status' => 0,
                'read_status' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ])->execute();
            
            return $db->getLastInsertID();
            
        } catch (\Exception $e) {
            Yii::error("生成练习报告失败: " . $e->getMessage(), 'tutor');
            return false;
        }
    }
    
    /**
     * 处理学生提交的图片（练习模式）
     * 触发异步批改
     * 
     * @param int $practiceId 练习ID
     * @param int $studentId 学生ID
     * @param string $imagePath 图片路径
     * @return array
     */
    public static function submitPracticeImage($practiceId, $studentId, $imagePath)
    {
        try {
            $db = Yii::$app->db;
            $now = time();
            
            // 创建练习记录
            $db->createCommand()->insert('rf_addon_tutor_practice_record', [
                'practice_id' => $practiceId,
                'student_id' => $studentId,
                'submit_image' => $imagePath,
                'submit_at' => $now,
                'status' => 1, // 待批改
                'created_at' => $now,
                'updated_at' => $now,
            ])->execute();
            
            $recordId = $db->getLastInsertID();
            
            // 更新练习状态
            $db->createCommand()->update('rf_addon_tutor_practice', [
                'status' => 1,
                'updated_at' => $now,
            ], ['id' => $practiceId])->execute();
            
            // TODO: 触发异步批改流程
            // 这里可以触发队列任务来异步批改练习图片
            
            return [
                'success' => true,
                'record_id' => $recordId,
            ];
            
        } catch (\Exception $e) {
            Yii::error("提交练习图片失败: " . $e->getMessage(), 'tutor');
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
    
    /**
     * 获取科目名称
     */
    private static function getSubjectName($code)
    {
        $subjects = [
            'chinese' => '语文', 'math' => '数学', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        return $subjects[$code] ?? $code;
    }
}
