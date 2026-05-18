<?php

namespace addons\TutorPro\common\services;

use Yii;
use addons\TutorPro\common\models\StudentAnswer;
use addons\TutorPro\common\models\MistakeRecord;
use addons\TutorPro\common\models\Question;

/**
 * 批改服务
 */
class CorrectionService
{
    /**
     * 任务缓存前缀
     */
    const TASK_CACHE_PREFIX = 'tutor_task_';

    /**
     * 缓存有效期（秒）
     */
    const TASK_CACHE_TTL = 3600;

    /**
     * 创建批改任务 — 写入数据库 + 推入队列异步处理
     *
     * @param int $userId 用户ID
     * @param string $batchId 批次ID
     * @param array $imageData 图片数据数组（支持URL或Base64）
     * @param string $subject 科目
     * @param int $gradeLevel 年级
     * @return string 任务ID
     */
    public function createTask($userId, $batchId, $imageData, $subject, $gradeLevel)
    {
        $taskId = 'task_' . time() . '_' . substr(md5(uniqid()), 0, 8);

        // 提取图片路径（用于数据库存储）
        $imagePaths = [];
        foreach ($imageData as $img) {
            if (isset($img['local_path']) && !empty($img['local_path'])) {
                // 将绝对路径转为相对于 web/ 的相对路径
                $webroot = Yii::getAlias('@webroot');
                if (empty($webroot) || strpos($webroot, '@') === 0) {
                    $webroot = '/Users/liujiaming/Sites/localhost/www/YiXiaoAi/web';
                }
                $relative = str_replace($webroot . '/', '', $img['local_path']);
                $imagePaths[] = 'uploads/correction/' . basename($img['local_path']);
            } else {
                $imagePaths[] = $img['data'] ?? '';
            }
        }

        // 写入数据库表 rf_addon_tutor_task
        try {
            $tableName = 'rf_addon_tutor_task';
            if (!Yii::$app->db->getTableSchema($tableName)) {
                $tableName = '{{%addon_tutor_task}}';
            }

            Yii::$app->db->createCommand()->insert($tableName, [
                'task_id' => $taskId,
                'user_id' => $userId ?: 0,
                'student_id' => 0,
                'student_name' => '',
                'batch_id' => $batchId,
                'images' => json_encode($imagePaths, JSON_UNESCAPED_UNICODE),
                'image_urls' => json_encode(array_column($imageData, 'data'), JSON_UNESCAPED_UNICODE),
                'subject' => $subject ?: 'math',
                'grade_level' => $gradeLevel ?: 7,
                'results' => '',
                'status' => \addons\TutorPro\common\models\Task::STATUS_PENDING,
                'api_type' => $subject === 'chinese' ? \addons\TutorPro\common\models\Task::API_TYPE_COMPOSITION : \addons\TutorPro\common\models\Task::API_TYPE_HOMEWORK,
                'baidu_task_id' => '',
                'submit_status' => \addons\TutorPro\common\models\Task::SUBMIT_PENDING,
                'submit_error' => null,
                'result_status' => \addons\TutorPro\common\models\Task::RESULT_PENDING,
                'result_error' => null,
                'retry_count' => 0,
                'created_at' => time(),
                'updated_at' => time(),
            ])->execute();

            Yii::info("任务已写入数据库: $taskId", __METHOD__);
        } catch (\Exception $e) {
            Yii::error("写入数据库失败: " . $e->getMessage(), __METHOD__);
        }

        // 存储到 Redis 缓存（供前端轮询查询）
        try {
            if (isset(Yii::$app->redis)) {
                $cacheData = [
                    'task_id' => $taskId,
                    'user_id' => $userId,
                    'batch_id' => $batchId,
                    'images' => array_column($imageData, 'data'),
                    'subject' => $subject,
                    'grade_level' => $gradeLevel,
                    'status' => \addons\TutorPro\common\models\Task::STATUS_PENDING,
                    'results' => [],
                    'created_at' => time(),
                ];
                Yii::$app->redis->setex(
                    self::TASK_CACHE_PREFIX . $taskId,
                    self::TASK_CACHE_TTL,
                    json_encode($cacheData)
                );
            }
        } catch (\Exception $e) {
            Yii::warning('Redis缓存失败: ' . $e->getMessage());
        }

        // 推入队列异步处理
        try {
            if (isset(Yii::$app->queue)) {
                Yii::$app->queue->push(new \addons\TutorPro\common\jobs\ProcessCorrectionJob([
                    'taskId' => $taskId,
                ]));
                Yii::info("任务已推入队列: $taskId", __METHOD__);
            } else {
                // 队列不可用，降级为同步处理
                Yii::warning('队列不可用，降级为同步处理', __METHOD__);
                $this->processImages($taskId, array_column($imageData, 'data'), $subject, $gradeLevel, $userId ?: 0);
            }
        } catch (\Exception $e) {
            Yii::error("推入队列失败: " . $e->getMessage() . "，降级为同步处理", __METHOD__);
            try {
                $this->processImages($taskId, array_column($imageData, 'data'), $subject, $gradeLevel, $userId ?: 0);
            } catch (\Exception $e2) {
                Yii::error("同步处理也失败: " . $e2->getMessage(), __METHOD__);
                // 更新数据库状态为失败
                try {
                    Yii::$app->db->createCommand()->update($tableName, [
                        'status' => \addons\TutorPro\common\models\Task::STATUS_FAILED,
                        'error_message' => $e2->getMessage(),
                        'updated_at' => time(),
                    ], ['task_id' => $taskId])->execute();
                } catch (\Exception $e3) {
                    Yii::error("更新失败状态也失败: " . $e3->getMessage(), __METHOD__);
                }
            }
        }

        return $taskId;
    }

    /**
     * 同步处理图片批改
     * 
     * 使用 EduTutorService 进行批改，支持 doc_analysis 原始文本识别
     */
    protected function processImages($taskId, $imageData, $subject, $gradeLevel, $userId)
    {
        $results = [];
        $allQuestions = [];  // 合并所有图片的题目
        $totalCorrect = 0;
        $totalWrong = 0;
        $totalUnanswered = 0;

        foreach ($imageData as $index => $image) {
            try {
                $imageUrl = $image['data']; // URL 或 Base64
                
                // 获取本地文件路径（如果有）
                $localPath = '';
                if (isset($image['local_path']) && file_exists($image['local_path'])) {
                    $localPath = $image['local_path'];
                }
                
                // 调用 EduTutorService 进行完整分析（doc_analysis + correct_edu）
                $correction = EduTutorService::analyzeHomework($imageUrl, $subject, $gradeLevel, $localPath);

                // 合并题目
                $questions = $correction['questions'] ?? [];
                
                // 添加图片索引
                foreach ($questions as &$q) {
                    $q['image_index'] = $index;
                }
                unset($q);
                
                $allQuestions = array_merge($allQuestions, $questions);
                
                // 统计
                $summary = $correction['summary'] ?? [];
                $totalCorrect += $summary['correct'] ?? 0;
                $totalWrong += $summary['wrong'] ?? 0;
                $totalUnanswered += $summary['unanswered'] ?? 0;

                $results[] = [
                    'index' => $index,
                    'success' => true,
                    'corrected_image_url' => $correction['corrected_image_url'] ?? '',
                    'questions_count' => count($questions),
                    'doc_success' => $correction['doc_success'] ?? false,
                    'correct_success' => $correction['correct_success'] ?? false,
                ];
                
                Yii::info("图片 {$index} 批改完成: " . count($questions) . " 道题", __METHOD__);
                
            } catch (\Exception $e) {
                Yii::error('批改失败: ' . $e->getMessage());
                $results[] = [
                    'index' => $index,
                    'success' => false,
                    'error' => '批改失败: ' . $e->getMessage()
                ];
            }
        }

        // 计算总分
        $total = count($allQuestions);
        $score = ($totalCorrect + $totalUnanswered) > 0 && $total > 0 
            ? round(($totalCorrect + $totalUnanswered) / $total * 100) 
            : 0;

        // 对题目按题号排序，确保顺序正确
        usort($allQuestions, function($a, $b) {
            return ($a['num'] ?? 0) - ($b['num'] ?? 0);
        });

        // 构建完整结果
        $fullResult = [
            'success' => true,
            'task_id' => $taskId,
            'questions' => $allQuestions,
            'summary' => [
                'total' => $total,
                'correct' => $totalCorrect,
                'wrong' => $totalWrong,
                'unanswered' => $totalUnanswered,
                'score' => $score,
            ],
            'details' => $results,
        ];

        // 更新任务状态（包含完整结果）
        $this->updateTaskStatus($taskId, 'completed', $fullResult);
    }

    /**
     * 创建批量批改任务
     */
    public function createBatchTask($userId, $batchId, $imageData)
    {
        $taskId = 'BATCH_' . uniqid() . '_' . time();

        $taskData = [
            'task_id' => $taskId,
            'user_id' => $userId,
            'batch_id' => $batchId,
            'images' => $imageData,
            'status' => 'queued',
            'results' => [],
            'created_at' => time()
        ];

        try {
            if (isset(Yii::$app->redis)) {
                Yii::$app->redis->setex(
                    self::TASK_CACHE_PREFIX . $taskId,
                    self::TASK_CACHE_TTL,
                    json_encode($taskData)
                );
            }
        } catch (\Exception $e) {
            Yii::warning('Redis缓存失败: ' . $e->getMessage());
        }

        // 批量处理
        $this->processBatchAsync($taskId, $imageData, $userId);

        return $taskId;
    }

    /**
     * 获取任务结果
     * 
     * 当Redis不可用时，尝试从数据库获取
     */
    public function getTaskResult($taskId, $userId)
    {
        // 强制走 DB 分支，确保 getResultData() 被调用（触发 convertStandardV2ToLegacy() 的修复逻辑）
        return $this->getTaskResultFromDb($taskId, $userId);
    }
    
    /**
     * 从数据库获取任务结果
     */
    protected function getTaskResultFromDb($taskId, $userId)
    {
        try {
            // 构建查询条件（user_id=0 时不限制用户，方便调试）
            $query = \addons\TutorPro\common\models\Task::find()
                ->where(['task_id' => $taskId]);
            
            if (!empty($userId)) {
                $query->andWhere(['user_id' => $userId]);
            }
            
            $task = $query->one();
            
            if (!$task) {
                return null;
            }
            
            // 调用 getResultData() 获取标准化结果（会触发 convertStandardV2ToLegacy()）
            $results = $task->getResultData();
            
            return [
                'task_id'      => $task->task_id,
                'user_id'      => $task->user_id,
                'status'       => $task->result_status ? : 'completed',
                'results'      => $results,
                'created_at'    => $task->created_at,
            ];
            
        } catch (\Exception $e) {
            \Yii::warning('数据库查询失败: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * 更新任务状态
     * 
     * @param string $taskId 任务ID
     * @param string $status 状态
     * @param array $results 结果数据（可能是数组或单一结果）
     */
    public function updateTaskStatus($taskId, $status, $results = [])
    {
        $cacheKey = self::TASK_CACHE_PREFIX . $taskId;
        $data = null;
        
        // 尝试从Redis获取
        try {
            if (isset(Yii::$app->redis)) {
                $data = Yii::$app->redis->get($cacheKey);
            }
        } catch (\Exception $e) {
            Yii::warning('Redis读取失败: ' . $e->getMessage());
        }

        if ($data) {
            $taskData = json_decode($data, true);
            $taskData['status'] = $status;
            $taskData['updated_at'] = time();
            
            if (!empty($results)) {
                // 如果 results 包含完整结果结构（success, questions, summary），直接替换
                if (isset($results['success']) || isset($results['questions'])) {
                    $taskData['results'] = $results;
                } 
                // 如果是数组，逐个合并
                elseif (is_array($results) && isset($results[0])) {
                    $taskData['results'] = array_merge($taskData['results'] ?? [], $results);
                }
                // 其他情况直接赋值
                else {
                    $taskData['results'] = $results;
                }
            }

            try {
                if (isset(Yii::$app->redis)) {
                    Yii::$app->redis->setex(
                        $cacheKey,
                        self::TASK_CACHE_TTL,
                        json_encode($taskData)
                    );
                }
            } catch (\Exception $e) {
                Yii::warning('Redis写入失败: ' . $e->getMessage());
            }
        }
        
        // 同时更新数据库
        $this->updateTaskStatusToDb($taskId, $status, $results);
    }
    
    /**
     * 更新任务状态到数据库
     */
    protected function updateTaskStatusToDb($taskId, $status, $results = [])
    {
        try {
            $updateData = [
                'status' => $status,
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            
            if (!empty($results)) {
                // 合并现有结果
                $existingTask = Yii::$app->db->createCommand(
                    "SELECT results FROM rf_tutor_task WHERE task_id = '" . addslashes($taskId) . "'"
                )->queryOne();
                
                $existingResults = [];
                if ($existingTask && !empty($existingTask['results'])) {
                    $existingResults = json_decode($existingTask['results'], true) ?? [];
                }
                
                if (isset($results['success']) || isset($results['questions'])) {
                    $newResults = $results;
                } elseif (is_array($results) && isset($results[0])) {
                    $newResults = array_merge($existingResults, $results);
                } else {
                    $newResults = $results;
                }
                
                $updateData['results'] = json_encode($newResults, JSON_UNESCAPED_UNICODE);
            }
            
            Yii::$app->db->createCommand()->update(
                'rf_tutor_task',
                $updateData,
                ['task_id' => $taskId]
            )->execute();
            
        } catch (\Exception $e) {
            Yii::warning('数据库更新失败: ' . $e->getMessage());
        }
    }



    /**
     * 异步批量处理
     */
    protected function processBatchAsync($taskId, $imageData, $userId)
    {
        $this->updateTaskStatus($taskId, 'processing');

        $aligenieService = new AligenieService();
        $results = [];
        $correctCount = 0;
        $wrongCount = 0;

        foreach ($imageData as $index => $image) {
            try {
                $imageUrl = $image['data']; // URL 或 Base64
                $correction = $aligenieService->correctHomework($imageUrl, 'math', 7);

                if ($correction['is_correct'] ?? false) {
                    $correctCount++;
                } else {
                    $wrongCount++;
                }

                $results[] = [
                    'index' => $index,
                    'is_correct' => $correction['is_correct'] ?? false,
                    'question_count' => 1
                ];
            } catch (\Exception $e) {
                $results[] = [
                    'index' => $index,
                    'error' => true
                ];
            }
        }

        $this->updateTaskStatus($taskId, 'completed', [
            'summary' => [
                'correct' => $correctCount,
                'wrong' => $wrongCount,
                'total' => count($imageData)
            ]
        ]);
    }
}
