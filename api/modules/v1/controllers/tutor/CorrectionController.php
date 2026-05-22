<?php

namespace api\modules\v1\controllers\tutor;

use api\controllers\OnAuthController;
use Yii;
use common\helpers\ResultHelper;
use addons\TutorPro\common\services\EduTutorService;
use addons\TutorPro\common\services\BaiduCorrectionService;
use addons\TutorPro\common\services\PaddleVLService;
use addons\TutorPro\common\services\QianfanServiceV2;
use addons\TutorPro\common\models\Task;
use addons\TutorPro\common\jobs\ProcessCorrectionJob;

/**
 * 拍照批改API - 集成 EduTutor 服务（异步版本）
 *
 * 流程：
 * 1. actionUpload - 接收图片，创建任务记录，立即返回 task_id
 * 2. ProcessCorrectionJob - 后台异步处理：提交识别、轮询结果
 * 3. actionPoll - 前端轮询获取结果
 * 4. actionStatus - 查询任务状态
 *
 * Class CorrectionController
 * @package api\modules\v1\controllers\tutor
 */
class CorrectionController extends OnAuthController
{
    public $modelClass = '';

    /**
     * 不用进行登录验证的方法
     * @var array
     */
    protected $authOptional = [
        'upload', 'test', 'test-cut', 'test-correct', 'test-doc', 'test-analyze', 'test-qianfan',
        'test-baidu-correct', 'test-token', 'clear-token',
        'test-paddle-vl', 'test-paddle-vl-status',
        'test-qianfan-v2', 'test-qianfan-config',
        'detail', 'delete', 'poll', 'status', 'pending', 'history', 'reanalyze',
        'save-raw-data', 'check-saved-data'
    ];

    /**
     * 上传图片进行批改（异步模式）
     * 
     * 立即返回 task_id，后台异步处理识别和批改
     */
    public function actionUpload()
    {
        $post = Yii::$app->request->post();
        
        // 调试日志
        Yii::info("========== 上传开始 ==========", 'tutor');
        Yii::info("POST数据: " . json_encode(array_keys($post)), 'tutor');
        
        // 检查是否有上传文件
        $files = \yii\web\UploadedFile::getInstancesByName('images');
        Yii::info("images文件数: " . count($files), 'tutor');
        
        if (empty($files)) {
            $files = \yii\web\UploadedFile::getInstancesByName('images[]');
            Yii::info("images[]文件数: " . count($files), 'tutor');
        }
        if (empty($files)) {
            $singleFile = \yii\web\UploadedFile::getInstanceByName('image');
            if ($singleFile) {
                $files = [$singleFile];
                Yii::info("image文件数: 1", 'tutor');
            }
        }

        // 兼容 base64 字符串上传方式
        $hasBase64 = false;
        $base64Images = [];
        if (!empty($post['images'])) {
            $hasBase64 = true;
            $base64Images = is_array($post['images']) ? $post['images'] : [$post['images']];
            Yii::info("base64 images数量: " . count($base64Images), 'tutor');
        } elseif (!empty($post['images[]'])) {
            $hasBase64 = true;
            $base64Images = is_array($post['images[]']) ? $post['images[]'] : [$post['images[]']];
            Yii::info("base64 images[]数量: " . count($base64Images), 'tutor');
        } elseif (!empty($post['image'])) {
            $hasBase64 = true;
            $base64Images = [is_array($post['image']) ? $post['image'][0] : $post['image']];
            Yii::info("base64 image数量: 1", 'tutor');
        }

        if (empty($files) && !$hasBase64) {
            Yii::warning("没有上传任何图片!", 'tutor');
            return ResultHelper::json(422, '请上传图片');
        }
        
        Yii::info("即将处理的图片来源: files=" . count($files) . ", base64=" . count($base64Images), 'tutor');

        // 生成任务ID
        $taskId      = 'task_' . time() . '_' . rand(1000, 9999);
        $subject     = $post['subject'] ?? 'math';
        $gradeLevel  = intval($post['grade_level'] ?? 1);
        $studentId   = intval($post['student_id'] ?? 0);
        $studentName = trim($post['student_name'] ?? '');
        $uploadType  = $post['type'] ?? $post['upload_type'] ?? 'homework'; // homework/exam/composition

        // 学科映射
        $subjectMap = [
            'math' => '数学', 'chinese' => '语文', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        $subjectName = $subjectMap[$subject] ?? '数学';

        try {
            // 检查百度批改服务是否配置
            if (!BaiduCorrectionService::isConfigured()) {
                return ResultHelper::json(500, '百度批改服务未配置，请联系管理员配置百度API凭证');
            }

            // 保存图片文件到 web/uploads/（web可访问）
            $imagePathList = [];
            // 使用 @api/web/uploads 而不是 @webroot/uploads，因为 @webroot 在 API 模块中会解析到 web/api/
            $uploadsDir = dirname(Yii::getAlias('@api')) . '/web/uploads';
            if (!is_dir($uploadsDir)) {
                mkdir($uploadsDir, 0755, true);
            }
            
            // 处理上传的文件
            foreach ($files as $idx => $file) {
                $filename = 'correction_' . $taskId . '_' . $idx . '.' . $file->extension;
                $tempPath = $uploadsDir . '/' . $filename;
                
                // 检查保存是否成功
                if (!$file->saveAs($tempPath)) {
                    Yii::error("文件保存失败: {$tempPath}", 'tutor');
                    throw new \Exception("图片保存失败，请重试");
                }
                
                // 验证文件是否真的存在
                if (!file_exists($tempPath)) {
                    Yii::error("文件保存后不存在: {$tempPath}", 'tutor');
                    throw new \Exception("图片保存失败，文件未找到");
                }
                
                // 存相对路径（不带 correction/ 前缀）
                $imagePathList[] = 'uploads/' . $filename;
            }

            // 处理 base64 图片（保存到文件）
            foreach ($base64Images as $idx => $base64) {
                if (!empty($base64)) {
                    $filename = 'correction_' . $taskId . '_base64_' . $idx . '.jpg';
                    $tempPath = $uploadsDir . '/' . $filename;
                    
                    // 提取 base64 数据
                    if (strpos($base64, 'data:') === 0) {
                        if (preg_match('/^data:image\/\w+;base64,(.+)$/', $base64, $matches)) {
                            $base64 = $matches[1];
                        }
                    }
                    
                    // 解码并保存
                    $imageData = base64_decode($base64);
                    if ($imageData === false) {
                        Yii::error("Base64解码失败: {$filename}", 'tutor');
                        throw new \Exception("图片数据解码失败");
                    }
                    
                    $bytes = file_put_contents($tempPath, $imageData);
                    if ($bytes === false) {
                        Yii::error("Base64图片保存失败: {$tempPath}", 'tutor');
                        throw new \Exception("图片保存失败，请重试");
                    }
                    
                    // 验证文件
                    if (!file_exists($tempPath) || filesize($tempPath) === 0) {
                        Yii::error("Base64图片保存后无效: {$tempPath}", 'tutor');
                        throw new \Exception("图片保存失败，文件无效");
                    }
                    
                    $imagePathList[] = 'uploads/' . $filename;
                }
            }

            if (empty($imagePathList)) {
                Yii::error("imagePathList为空，无法创建任务!", 'tutor');
                return ResultHelper::json(422, '无法获取图片数据');
            }

            Yii::info("图片保存成功，共 " . count($imagePathList) . " 张: " . json_encode($imagePathList), 'tutor');

            // ==========================================
            // 创建任务记录（异步模式）
            // ==========================================
            $db = Yii::$app->db;
            
            // 检查表是否存在
            $tableName = Task::getTableName();
            Yii::info("使用的表名: $tableName", 'tutor');
            
            if ($db->getTableSchema($tableName) !== null) {
                // 创建任务记录
                Yii::info("开始创建任务记录...", 'tutor');
                Task::createTask(
                    $taskId,
                    $studentId,
                    $studentName,
                    $subject,
                    $gradeLevel,
                    $uploadType,
                    $imagePathList
                );
            }
            
            // ==========================================
            // 立即返回，后台处理
            // ==========================================
            
            // 先返回响应给前端
            $response = ResultHelper::json(200, '图片已上传，任务正在处理中', [
                'task_id' => $taskId,
                'status' => 'pending',
                'message' => '图片已上传，识别任务正在后台处理中，请稍后轮询获取结果',
                'student_id' => $studentId,
                'student_name' => $studentName,
                'subject' => $subject,
                'subject_name' => $subjectName,
                'upload_type' => $uploadType,
                'image_count' => count($imagePathList),
            ]);
            
            // 如果支持 fastcgi_finish_request，立即返回响应，后台继续处理
            if (function_exists('fastcgi_finish_request')) {
                Yii::$app->response->data = $response;
                Yii::$app->response->send();
                fastcgi_finish_request();
                
                // 后台处理任务（不阻塞前端）
                $this->processBackground($taskId, $imagePathList, $subject, $gradeLevel, $studentId, $studentName, $uploadType);
                return;
            }
            
            // 如果不支持 fastcgi_finish_request（传统 PHP-FPM），仍然同步处理
            // 但设置较长超时时间
            try {
                Yii::$app->queue->push(new ProcessCorrectionJob(['taskId' => $taskId]));
                Yii::info("任务已加入队列: {$taskId}", 'tutor');
            } catch (\Exception $e) {
                Yii::warning("队列不可用，使用同步处理: " . $e->getMessage(), 'tutor');
                $this->processSync($taskId, $imagePathList, $subject, $gradeLevel, $studentId, $studentName, $uploadType);
            }
            
            return $response;

        } catch (\Exception $e) {
            Yii::error('上传失败: ' . $e->getMessage(), 'tutor');
            return ResultHelper::json(500, '上传失败: ' . $e->getMessage(), [
                'task_id' => $taskId,
                'status' => 'failed',
            ]);
        }
    }

    /**
     * 后台处理（fastcgi_finish_request 后台处理）
     */
    private function processBackground($taskId, $imagePathList, $subject, $gradeLevel, $studentId, $studentName, $uploadType)
    {
        try {
            // 获取当前用户ID
            $userId = Yii::$app->user->id ?? 0;
            
            // 尝试使用队列
            try {
                Yii::$app->queue->push(new ProcessCorrectionJob(['taskId' => $taskId]));
                Yii::info("后台任务已加入队列: {$taskId}", 'tutor');
                return;
            } catch (\Exception $e) {
                // 队列不可用，直接同步处理
                Yii::warning("后台队列不可用，直接处理: " . $e->getMessage(), 'tutor');
            }
            
            // 直接处理
            $this->processSync($taskId, $imagePathList, $subject, $gradeLevel, $studentId, $studentName, $uploadType);
            
        } catch (\Exception $e) {
            Yii::error("后台处理失败: " . $e->getMessage(), 'tutor');
            Task::markFailed($taskId, $e->getMessage());
        }
    }

    /**
     * 同步处理（队列不可用时的备选方案）
     * 
     * 使用独立的API调用 + DataFusionService 进行数据融合
     */
    private function processSync($taskId, $imagePathList, $subject, $gradeLevel, $studentId, $studentName, $uploadType)
    {
        try {
            // 获取当前用户ID
            $userId = Yii::$app->user->id ?? 0;
            
            // 图片已保存在 web/uploads/ 下，是相对路径
            $relativePath = $imagePathList[0] ?? '';
            $imagePath = Yii::getAlias('@webroot/') . '/' . ltrim($relativePath, '/');
            
            // 获取 Base64
            $mimeType = $this->getMimeType($imagePath);
            $imageBase64 = $this->fileToBase64($imagePath, $mimeType);
            
            // 更新状态为提交中
            Task::updateTaskStatus($taskId, Task::STATUS_SUBMITTING);
            
            if ($uploadType === 'composition') {
                // 作文识别暂使用 EduTutorService
                $result = EduTutorService::recognizeComposition($imageBase64, 'line');
                $parsedResult = $this->parseCompositionResult($result, $taskId, $subject, $gradeLevel, $studentId, $studentName);
                
                // 更新结果
                Task::updateResultStatus($taskId, Task::RESULT_SUCCESS, $parsedResult);
            } else {
                // =============================================
                // 作业/试卷批改 - 使用独立的API调用 + DataFusionService
                // =============================================
                
                $paddleVLResult = null;
                $paperCutResult = null;
                $correctResult = null;
                $docAnalysisResult = null;
                
                // 1. PaddleVL 文档解析
                try {
                    $paddleService = new PaddleVLService();
                    $paddleResult = $paddleService->analyze($imagePath);
                    if ($paddleResult['success']) {
                        // 传入完整数据（包含 parsed 和 raw_result）
                        $paddleVLResult = $paddleResult;
                    }
                } catch (\Exception $e) {
                    Yii::warning("PaddleVL失败: " . $e->getMessage(), 'tutor');
                }
                
                // 2. PaperCut 试卷切题
                try {
                    $paperCutResultRaw = EduTutorService::paperCutAnalyze($imageBase64);
                    if ($paperCutResultRaw['success']) {
                        // 传入完整数据（包含 questions 和 raw_result）
                        $paperCutResult = $paperCutResultRaw;
                    }
                } catch (\Exception $e) {
                    Yii::warning("PaperCut失败: " . $e->getMessage(), 'tutor');
                }
                
                // 3. Correct 智能批改
                try {
                    $correctResultRaw = BaiduCorrectionService::correct($imagePath);
                    if ($correctResultRaw['success']) {
                        // 传入完整数据（包含 questions 和 raw_result）
                        $correctResult = $correctResultRaw;
                    }
                } catch (\Exception $e) {
                    Yii::warning("Correct失败: " . $e->getMessage(), 'tutor');
                }
                
                // 4. DocAnalysis 文档分析
                try {
                    $docAnalysisResultRaw = EduTutorService::docAnalysis($imageBase64);
                    if ($docAnalysisResultRaw['success']) {
                        // 传入完整数据（包含 all_lines 和 raw_result）
                        $docAnalysisResult = $docAnalysisResultRaw;
                    }
                } catch (\Exception $e) {
                    Yii::warning("DocAnalysis失败: " . $e->getMessage(), 'tutor');
                }
                
                // =============================================
                // 数据融合（会保存原始API数据到数据库）
                // =============================================
                $fusionService = new \addons\TutorPro\common\services\DataFusionService();
                $fusionService->fuseWithResults(
                    $taskId,
                    $paddleVLResult,
                    $paperCutResult,
                    $correctResult,
                    $docAnalysisResult,
                    ['subject' => $subject, 'grade_level' => $gradeLevel]
                );
                
                // 解析融合结果
                $slots = $fusionService->slots ?? [];
                $summary = $fusionService->summary ?? [];
                $apiFlags = $fusionService->apiSuccessFlags ?? [];
                
                // 构建前端期望格式
                $frontendQuestions = [];
                foreach ($slots as $slot) {
                    $correctResult2 = isset($slot['correct_result']) ? intval($slot['correct_result']) : 0;
                    $isCorrect = isset($slot['is_correct']) ? ($slot['is_correct'] ? true : false) : null;
                    
                    $frontendQuestions[] = [
                        'question_id'  => $slot['num'] ?? 0,
                        'num'          => $slot['num'] ?? 0,
                        'type'         => $slot['type'] ?? '未知',
                        'stem'         => $slot['stem'] ?? $slot['content'] ?? '',
                        'options_array'=> $slot['options_array'] ?? [],
                        'student_answer'=> $slot['student_answer'] ?? '',
                        'correct_answer'=> $slot['correct_answer'] ?? '',
                        'reference_answer' => $slot['correct_answer'] ?? '',
                        'correct_result'   => $correctResult2,
                        'is_correct'   => $isCorrect,
                        'answer'        => $slot['student_answer'] ?? '',
                        'reason'       => $slot['reason'] ?? '',
                        'correction_mark' => $slot['correction_mark'] ?? '',
                        'location'     => $slot['location'] ?? [],
                        'analysis'     => $slot['analysis'] ?? '',
                        'from_paper_cut' => $apiFlags['paper_cut'] ?? false,
                        'from_correct'   => $apiFlags['correct'] ?? false,
                    ];
                }
                
                $parsedResult = [
                    'task_id' => $taskId,
                    'batch_id' => $taskId,
                    'subject' => $subject,
                    'subject_name' => $this->getSubjectName($subject),
                    'grade_level' => $gradeLevel,
                    'student_id' => $studentId,
                    'student_name' => $studentName,
                    'upload_type' => $uploadType,
                    'corrected_image_url' => '',
                    'questions' => $frontendQuestions,
                    'summary' => [
                        'total'         => $summary['total'] ?? 0,
                        'total_score'   => 0,
                        'earned_score'  => 0,
                        'correct'       => $summary['correct'] ?? 0,
                        'wrong'         => $summary['wrong'] ?? 0,
                        'wrong_count'   => $summary['wrong'] ?? 0,
                        'unanswered_count' => $summary['unanswered'] ?? 0,
                        'score'         => $summary['accuracy'] ?? 0,
                        'cut_api'       => ($apiFlags['paper_cut'] ?? false) ? 'paper_cut_edu' : 'none',
                        'doc_api'       => ($apiFlags['doc_analysis'] ?? false) ? 'doc_analysis_edu' : 'none',
                        'correct_api'   => ($apiFlags['correct'] ?? false) ? 'correct_edu' : 'none',
                    ],
                    'cut_success'    => $apiFlags['paper_cut'] ?? false,
                    'doc_analysis_success' => $apiFlags['doc_analysis'] ?? false,
                    'correct_success'=> $apiFlags['correct'] ?? false,
                    'mistakes_saved' => 0,
                    'has_mistakes'   => ($summary['wrong'] ?? 0) > 0,
                    'created_at'     => date('Y-m-d H:i:s'),
                ];
                
                // 更新结果（DataFusionService::fuseWithResults 已经保存了原始API数据）
                Task::updateResultStatus($taskId, Task::RESULT_SUCCESS, $parsedResult);
                // 修复：同步处理成功后同步更新 submit_status
                Yii::$app->db->createCommand()->update('rf_addon_tutor_task', [
                    'submit_status' => Task::SUBMIT_SUCCESS,
                    'submit_at' => time(),
                    'updated_at' => time(),
                ], ['task_id' => $taskId])->execute();
            }
            
            // 自动保存错题
            $this->saveMistakes($parsedResult, $taskId, $userId, $studentId, $studentName, $subject, $gradeLevel);
            
        } catch (\Exception $e) {
            Yii::error("同步处理失败: " . $e->getMessage(), 'tutor');
            Task::markFailed($taskId, $e->getMessage());
        }
    }

    /**
     * 轮询获取任务结果
     * 
     * 前端定期调用此接口获取处理结果
     */
    public function actionPoll()
    {
        $taskId = Yii::$app->request->get('task_id') ?? Yii::$app->request->post('task_id');
        
        if (empty($taskId)) {
            return ResultHelper::json(422, '请提供 task_id');
        }
        
        try {
            $task = Task::findByTaskId($taskId);
            
            if (!$task) {
                return ResultHelper::json(404, '任务不存在');
            }
            
            // 如果已完成，返回结果
            if ($task->status === Task::STATUS_COMPLETED) {
                $result = $task->getResultData();
                // 优先使用 slots（子题格式，数据正确），否则回退到 questions（父题格式）
                $slots = $result['slots'] ?? [];
                $questions = $result['questions'] ?? [];
                // 前端优先展示 slots（子题），如果没有 slots 再展示 questions（父题）
                $displayData = !empty($slots) ? $slots : $questions;
                return ResultHelper::json(200, '处理完成', [
                    'task_id' => $taskId,
                    'status' => 'completed',
                    'result' => $result,
                    // 兼容前端 correctedImageUrl
                    'corrected_image_url' => $result['corrected_image_url'] ?? '',
                    // 同时返回 slots 和 questions，让前端选择
                    'slots' => $slots,
                    'questions' => $questions,
                    // 兼容前端期待的 details/results 字段（优先用 slots）
                    'details' => $displayData,
                    'results' => $displayData,
                ]);
            }
            
            // 如果已失败，返回错误
            if ($task->status === Task::STATUS_FAILED) {
                return ResultHelper::json(200, '处理失败', [
                    'task_id' => $taskId,
                    'status' => 'failed',
                    'error' => $task->result_error ?? $task->submit_error ?? '未知错误',
                    'retry_count' => $task->retry_count,
                ]);
            }
            
            // 处理中或等待中
            return ResultHelper::json(200, '处理中', [
                'task_id' => $taskId,
                'status' => $task->status,
                'submit_status' => $task->submit_status,
                'result_status' => $task->result_status,
                'retry_count' => $task->retry_count,
                'message' => $this->getStatusMessage($task),
            ]);
            
        } catch (\Exception $e) {
            Yii::error('轮询失败: ' . $e->getMessage(), 'tutor');
            return ResultHelper::json(500, '轮询失败: ' . $e->getMessage());
        }
    }

    /**
     * 查询任务状态（简化版）
     */
    public function actionStatus()
    {
        return $this->actionPoll();
    }

    /**
     * 获取待处理任务列表（用于后台管理）
     */
    public function actionPending()
    {
        $limit = intval(Yii::$app->request->get('limit', 20));
        $limit = min($limit, 100);
        
        try {
            $tasks = Task::getPendingTasks($limit);
            
            $result = [];
            foreach ($tasks as $task) {
                $result[] = [
                    'task_id' => $task->task_id,
                    'status' => $task->status,
                    'submit_status' => $task->submit_status,
                    'result_status' => $task->result_status,
                    'retry_count' => $task->retry_count,
                    'created_at' => $task->created_at,
                    'submit_at' => $task->submit_at,
                    'error' => $task->submit_error ?? $task->result_error,
                ];
            }
            
            return ResultHelper::json(200, '待处理任务', [
                'count' => count($result),
                'tasks' => $result,
            ]);
            
        } catch (\Exception $e) {
            Yii::error('获取待处理任务失败: ' . $e->getMessage(), 'tutor');
            return ResultHelper::json(500, '获取失败: ' . $e->getMessage());
        }
    }

    /**
     * 手动重试失败的任务
     */
    public function actionRetry()
    {
        $taskId = Yii::$app->request->post('task_id') ?? Yii::$app->request->get('task_id');
        
        if (empty($taskId)) {
            return ResultHelper::json(422, '请提供 task_id');
        }
        
        try {
            $task = Task::findByTaskId($taskId);
            
            if (!$task) {
                return ResultHelper::json(404, '任务不存在');
            }
            
            // 重置状态
            Task::updateSubmitStatus($taskId, Task::SUBMIT_PENDING, '', null);
            Task::updateResultStatus($taskId, Task::RESULT_PENDING, null, null);
            
            // 重新入队
            Yii::$app->queue->push(new ProcessCorrectionJob(['taskId' => $taskId]));
            
            return ResultHelper::json(200, '任务已重新加入队列', [
                'task_id' => $taskId,
            ]);

        } catch (\Exception $e) {
            Yii::error('重试失败: ' . $e->getMessage(), 'tutor');
            return ResultHelper::json(500, '重试失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取历史批改记录
     * 
     * 支持按学生、科目、日期范围、作业类型筛选
     * 如果用户是学生身份，自动过滤为该学生的记录
     */
    public function actionHistory()
    {
        $page     = max(1, intval(Yii::$app->request->get('page', 1)));
        $pageSize = min(50, max(10, intval(Yii::$app->request->get('pageSize', 20))));
        $offset   = ($page - 1) * $pageSize;

        $studentId = intval(Yii::$app->request->get('student_id', 0));
        $subject   = trim(Yii::$app->request->get('subject', ''));
        $startDate = trim(Yii::$app->request->get('start_date', ''));
        $endDate   = trim(Yii::$app->request->get('end_date', ''));
        $taskType  = trim(Yii::$app->request->get('task_type', ''));
        $keyword   = trim(Yii::$app->request->get('keyword', ''));

        $tableName = Task::getTableName();

        // ========== 学生身份识别 ==========
        // 直接从 token 获取用户组和ID
        $userGroup = $this->getUserGroup();
        $currentUserId = $this->getUserIdFromToken();
        $isStudent = ($userGroup === 'student');
        
        // 如果是学生身份，自动使用自己的 student_id 过滤
        if ($isStudent && $currentUserId > 0) {
            $studentId = $currentUserId;
        }

        // 构建 WHERE
        $where = [];
        $params = [];

        if ($studentId > 0) {
            $where[] = 'student_id = :student_id';
            $params[':student_id'] = $studentId;
        }
        if ($subject !== '') {
            $where[] = 'subject = :subject';
            $params[':subject'] = $subject;
        }
        if ($taskType !== '') {
            $where[] = 'api_type = :api_type';
            $params[':api_type'] = $taskType;
        }
        if ($startDate !== '') {
            $where[] = 'created_at >= :start_date';
            $params[':start_date'] = strtotime($startDate . ' 00:00:00');
        }
        if ($endDate !== '') {
            $where[] = 'created_at <= :end_date';
            $params[':end_date'] = strtotime($endDate . ' 23:59:59');
        }
        if ($keyword !== '') {
            $where[] = 'student_name LIKE :keyword';
            $params[':keyword'] = '%' . $keyword . '%';
        }

        $whereStr = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        // 科目映射
        $subjectMap = [
            'math' => '数学', 'chinese' => '语文', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];

        // 任务类型映射
        $typeMap = [
            'homework' => '课后作业',
            'exam' => '考试试卷',
            'composition' => '作文',
        ];

        // 查询列表
        $sql = "
            SELECT id, task_id, student_id, student_name, subject, grade_level,
                   api_type, images, results, status,
                   created_at, completed_at
            FROM {$tableName}
            {$whereStr}
            ORDER BY created_at DESC
            LIMIT {$pageSize} OFFSET {$offset}
        ";
        $rows = Yii::$app->db->createCommand($sql, $params)->queryAll();

        // 查询总数
        $countSql = "SELECT COUNT(*) FROM {$tableName} {$whereStr}";
        $total = (int) Yii::$app->db->createCommand($countSql, $params)->queryScalar();

        // 查询总计统计（不限页）
        $statsSql = "
            SELECT
                COUNT(*) as total_tasks,
                SUM(CASE WHEN status = 'completed' AND results != '' THEN 1 ELSE 0 END) as completed_tasks
            FROM {$tableName}
            {$whereStr}
        ";
        $stats = Yii::$app->db->createCommand($statsSql, $params)->queryOne();

        $list = [];
        foreach ($rows as $row) {
            $resultData = json_decode($row['results'], true) ?: [];
            $imageList  = json_decode($row['images'], true) ?: [];

            // 计算统计
            $summary = $resultData['summary'] ?? [];
            $isComposition = ($row['api_type'] === 'composition');

            $list[] = [
                'id'           => $row['id'],
                'task_id'      => $row['task_id'],
                'student_id'   => $row['student_id'],
                'student_name' => $row['student_name'],
                'subject'      => $row['subject'],
                'subject_name' => $subjectMap[$row['subject']] ?? $row['subject'],
                'grade_level'  => $row['grade_level'],
                'task_type'    => $row['api_type'],
                'task_type_name' => $typeMap[$row['api_type']] ?? $row['api_type'],
                'status'       => $row['status'],
                // 图片（返回完整 URL，避免被 Vue base (/tutor/) 影响）
                'image_count'  => count($imageList),
                'first_image'  => !empty($imageList) ? (Yii::$app->request->getHostInfo() . '/uploads/' . str_replace('correction/', '', ltrim($imageList[0], 'uploads/'))) : '',
                'images'       => array_map(function($img) {
                    return Yii::$app->request->getHostInfo() . '/uploads/' . str_replace('correction/', '', ltrim($img, 'uploads/'));
                }, $imageList),
                // 标注图片
                'corrected_image' => !empty($resultData['corrected_image_url']) 
                    ? Yii::$app->request->getHostInfo() . ltrim($resultData['corrected_image_url'], '/') 
                    : '',
                // 统计
                'total_questions'  => $summary['total'] ?? $summary['total_questions'] ?? 0,
                'correct_count'    => $summary['correct'] ?? $summary['correct_count'] ?? 0,
                'wrong_count'      => $summary['wrong_count'] ?? $summary['wrong'] ?? 0,
                'unanswered_count' => $summary['unanswered_count'] ?? 0,
                'score'            => $summary['score'] ?? 0,
                'has_mistakes'     => ($summary['wrong_count'] ?? $summary['wrong'] ?? 0) > 0,
                // 时间
                'created_at'   => $row['created_at'] ? date('Y-m-d H:i', $row['created_at']) : '',
                'completed_at' => $row['completed_at'] ? date('Y-m-d H:i', $row['completed_at']) : '',
                // 关联错题数（粗略估算）
                'mistake_count' => $row['student_id'] > 0 ? (int)(($summary['wrong_count'] ?? $summary['wrong'] ?? 0)) : 0,
            ];
        }

        // 查询各学生的错题数（如果有 student_id）
        $studentIds = array_filter(array_column($rows, 'student_id'));
        $studentIds = array_values($studentIds); // 重置数组索引
        if (!empty($studentIds) && count($studentIds) <= 100) {
            try {
                $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
                $mistakeCounts = Yii::$app->db->createCommand(
                    "SELECT student_id, COUNT(*) as cnt FROM rf_addon_tutor_mistake WHERE student_id IN ({$placeholders}) GROUP BY student_id",
                    $studentIds
                )->queryAll();
                $mistakeMap = array_column($mistakeCounts, 'cnt', 'student_id');
                foreach ($list as &$item) {
                    if ($item['student_id'] > 0) {
                        $item['student_mistakes'] = (int)($mistakeMap[$item['student_id']] ?? 0);
                    }
                }
                unset($item);
            } catch (\Exception $e) {
                Yii::warning('查询错题数失败: ' . $e->getMessage(), 'tutor');
            }
        }

        return ResultHelper::json(200, 'ok', [
            'list'       => $list,
            'total'      => $total,
            'page'       => $page,
            'pageSize'   => $pageSize,
            'stats'      => [
                'total_tasks'     => (int)($stats['total_tasks'] ?? 0),
                'completed_tasks'=> (int)($stats['completed_tasks'] ?? 0),
            ],
        ]);
    }

    /**
     * 获取单条批改详情
     */
    public function actionDetail()
    {
        $taskId = Yii::$app->request->get('task_id', '');
        $id = Yii::$app->request->get('id', '');

        $task = null;
        
        // 优先使用 id 查找（更可靠）
        if (!empty($id)) {
            $task = Task::find()->where(['id' => intval($id)])->one();
        }
        
        // 备用：使用 task_id 查找
        if (!$task && !empty($taskId)) {
            $task = Task::findByTaskId($taskId);
        }
        
        if (!$task) {
            return ResultHelper::json(404, '任务不存在');
        }

        $resultData = $task->getResultData();
        $standardResult = json_decode($task->standard_result, true) ?: [];
        // Fallback：如果 resultData 中没有 slots，尝试从 standard_result 中获取
        if (empty($resultData['slots']) && !empty($standardResult['slots'])) {
            $resultData['slots'] = $standardResult['slots'];
        }
        // Fallback：如果 resultData 中没有 questions，尝试从 standard_result 中获取
        if (empty($resultData['questions']) && !empty($standardResult['questions'])) {
            $resultData['questions'] = $standardResult['questions'];
        }
        if (empty($resultData['details']) && !empty($standardResult['questions'])) {
            $resultData['details'] = $standardResult['questions'];
        }
        // Fallback summary
        if (empty($resultData['summary']) && !empty($standardResult['summary'])) {
            $resultData['summary'] = $standardResult['summary'];
        }
        $imageList  = $task->getImageList();
        
        // 如果批改图片为空但有批改数据（raw_paper_cut 或 standard_result），自动生成标注图片
        $hasCorrectionData = !empty($task->raw_paper_cut) || !empty($task->standard_result) || !empty($task->raw_correct);
        if (empty($resultData['corrected_image_url']) && $hasCorrectionData && !empty($imageList)) {
            $generatedUrl = $this->generateAnnotatedImage($task, $imageList[0]);
            if (!empty($generatedUrl)) {
                $resultData['corrected_image_url'] = $generatedUrl;
                // 更新数据库缓存
                Task::updateCorrectedImageUrl($task->task_id, $generatedUrl);
            }
        }

        // 规范化 summary 字段，兼容新旧两种格式，并返回前端期望的字段名
        $originalSummary = $resultData['summary'] ?? [];
        $summary = [
            'total'           => $originalSummary['total'] ?? $originalSummary['total_questions'] ?? 0,
            'total_score'     => $originalSummary['total_score'] ?? 0,
            'earned_score'    => $originalSummary['earned_score'] ?? 0,
            'correct'         => $originalSummary['correct'] ?? $originalSummary['correct_count'] ?? 0,
            'wrong'           => $originalSummary['wrong'] ?? $originalSummary['wrong_count'] ?? 0,
            'unanswered'      => $originalSummary['unanswered'] ?? $originalSummary['unanswered_count'] ?? 0,
            'score'           => $originalSummary['score'] ?? 0,
            // 前端期望的字段名（兼容）
            'correct_count'   => $originalSummary['correct'] ?? $originalSummary['correct_count'] ?? 0,
            'wrong_count'    => $originalSummary['wrong'] ?? $originalSummary['wrong_count'] ?? 0,
            'total_questions' => $originalSummary['total'] ?? $originalSummary['total_questions'] ?? 0,
        ];

        $subjectMap = [
            'math' => '数学', 'chinese' => '语文', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        $typeMap = [
            'homework' => '课后作业', 'exam' => '考试试卷', 'composition' => '作文',
        ];

        // 规范化 questions 并合并教师批改覆盖
        // 优先使用 slots（子题格式，数据正确），否则回退到 questions/details（父题格式）
        $sourceData = $resultData['slots'] ?? $resultData['questions'] ?? $resultData['details'] ?? [];
        $questions = $this->normalizeQuestionsForFrontend(
            $sourceData,
            $task->raw_correct,
            $task->raw_paper_cut
        );

        // 合并教师批改覆盖（teacher_corrections）
        $teacherCorrections = json_decode($task->teacher_corrections, true) ?: [];
        foreach ($questions as &$q) {
            $qNum = $q['num'] ?? $q['question_id'] ?? null;
            if ($qNum && isset($teacherCorrections[$qNum])) {
                if (isset($teacherCorrections[$qNum]['teacher_result'])) {
                    $q['correct_result'] = $teacherCorrections[$qNum]['teacher_result'];
                }
                $q['teacher_comment'] = $teacherCorrections[$qNum]['teacher_comment'] ?? '';
            } else {
                $q['teacher_comment'] = '';
            }
        }
        unset($q);

        // 对缺失正确答案的题目，调用千帆 LLM 批量生成并缓存
        $hasMissingAnswer = false;
        foreach ($questions as $q) {
            if (empty($q['correct_answer']) && !empty($q['stem'])) {
                $hasMissingAnswer = true;
                break;
            }
        }
        if ($hasMissingAnswer && QianfanServiceV2::isConfigured()) {
            try {
                $generatedAnswers = $this->generateMissingAnswers(
                    $questions,
                    $task->subject,
                    $task->grade_level ?: 7
                );
                if (!empty($generatedAnswers)) {
                    Task::updateStandardResultAnswers($task->task_id, $generatedAnswers);
                }
            } catch (\Exception $e) {
                Yii::warning('LLM答案生成失败: ' . $e->getMessage(), 'tutor');
            }
        }

        // summary：如果从 raw_paper_cut 提取了题目，更新 total
        $summary['total'] = $summary['total'] > 0 ? $summary['total'] : count($questions ?? []);
        $summary['total_questions'] = $summary['total'];

        return ResultHelper::json(200, 'ok', [
            'id'             => $task->id,
            'task_id'        => $task->task_id,
            'student_id'     => $task->student_id,
            'student_name'   => $task->student_name,
            'subject'        => $task->subject,
            'subject_name'   => $subjectMap[$task->subject] ?? $task->subject,
            'grade_level'    => $task->grade_level,
            'task_type'      => $task->api_type,
            'task_type_name' => $typeMap[$task->api_type] ?? $task->api_type,
            'status'         => $task->status,
            // 图片（返回完整 URL，避免被 Vue base (/tutor/) 影响）
            // 注意：数据库存储的是完整相对路径如 uploads/correction_task_xxx.jpg
            'images'         => array_map(function($img) {
                // 移除 uploads/ 前缀（如果有），然后拼接完整 URL
                $path = preg_replace('#^uploads/#', '', ltrim($img, '/'));
                return Yii::$app->request->getHostInfo() . '/uploads/' . $path;
            }, $imageList),
            // 批改图片
            // 批改图片（同时返回两个字段名，兼容前端）
            'corrected_image'     => !empty($resultData['corrected_image_url']) 
                ? Yii::$app->request->getHostInfo() . '/uploads/' . preg_replace('#^uploads/#', '', ltrim($resultData['corrected_image_url'], '/'))
                : '',
            'corrected_image_url' => !empty($resultData['corrected_image_url'])
                ? Yii::$app->request->getHostInfo() . '/uploads/' . preg_replace('#^uploads/#', '', ltrim($resultData['corrected_image_url'], '/'))
                : '',
            // 批改结果：兼容新旧两种数据格式
            // slots: 子题格式（数据正确，优先）
            // questions: 父题格式（兼容旧前端）
            'slots'           => $resultData['slots'] ?? [],
            'questions'       => $questions,
            // summary
            'summary'        => $summary,
            'has_mistakes'   => $resultData['has_mistakes'] ?? false,
            // 时间
            'created_at'     => $task->created_at ? date('Y-m-d H:i', $task->created_at) : '',
            'completed_at'   => $task->completed_at ? date('Y-m-d H:i', $task->completed_at) : '',
        ]);
    }

    /**
     * 教师修改题目批改结果/添加批改意见
     * POST 参数：task_id, question_num, teacher_result, teacher_comment
     */
    public function actionUpdateQuestion()
    {
        $taskId = Yii::$app->request->post('task_id', '');
        $questionNum = Yii::$app->request->post('question_num', 0);
        $teacherResult = Yii::$app->request->post('teacher_result', null);
        $teacherComment = Yii::$app->request->post('teacher_comment', null);

        if (empty($taskId) || empty($questionNum)) {
            return ResultHelper::json(400, '参数错误');
        }

        $task = Task::find()->where(['task_id' => $taskId])->one();
        if (!$task) {
            return ResultHelper::json(404, '任务不存在');
        }

        $corrections = json_decode($task->teacher_corrections, true) ?: [];
        if (!is_array($corrections)) {
            $corrections = [];
        }

        if (!isset($corrections[$questionNum])) {
            $corrections[$questionNum] = [];
        }

        if ($teacherResult !== null) {
            $corrections[$questionNum]['teacher_result'] = intval($teacherResult);
        }
        if ($teacherComment !== null) {
            $corrections[$questionNum]['teacher_comment'] = strval($teacherComment);
        }

        $task->teacher_corrections = json_encode($corrections, JSON_UNESCAPED_UNICODE);
        if (!$task->save(false)) {
            return ResultHelper::json(500, '保存失败');
        }

        return ResultHelper::json(200, 'ok', $corrections[$questionNum]);
    }

    /**
     * 获取状态描述
     */
    private function getStatusMessage($task)
    {
        if ($task->submit_status === Task::SUBMIT_PENDING) {
            return '等待提交识别任务...';
        }
        if ($task->submit_status === Task::SUBMIT_FAILED) {
            return '提交失败，正在重试...';
        }
        if ($task->result_status === Task::RESULT_PENDING) {
            return '已提交，等待识别结果...';
        }
        if ($task->result_status === Task::RESULT_FAILED) {
            return '获取结果失败，正在重试...';
        }
        return '处理中...';
    }

    /**
     * 根据批改结果在原始图片上生成标注图（对号/叉号）
     * 
     * 数据来源优先级：
     * 1. raw_correct.imageResults（百度批改原始数据）
     * 2. standard_result.slots（融合后的标准化数据）
     * 
     * @param Task $task 任务对象
     * @param string $imageRelativePath 图片相对路径（如 uploads/correction_xxx.jpg）
     * @return string 生成图片的相对路径，失败返回空字符串
     */
    private function generateAnnotatedImage($task, $imageRelativePath)
    {
        try {
            // 获取 webroot 路径
            $webroot = Yii::getAlias('@webroot');
            $possibleRoots = [
                dirname($webroot),
                $webroot,
                $webroot . '/../',
                'H:/phpstudy_pro/WWW/YiXiaoAi/web',
            ];
            
            $imagePath = '';
            foreach ($possibleRoots as $root) {
                $candidate = rtrim(realpath($root) ?: $root, '/\\') . '/' . ltrim($imageRelativePath, '/');
                if (file_exists($candidate)) {
                    $imagePath = $candidate;
                    break;
                }
            }
            
            if (empty($imagePath)) {
                Yii::warning("generateAnnotatedImage: 找不到图片文件 {$imageRelativePath}", 'tutor');
                return '';
            }
            
            // 加载图片
            $imageInfo = @getimagesize($imagePath);
            if (!$imageInfo) return '';
            
            $imageType = $imageInfo[2];
            $image = null;
            switch ($imageType) {
                case IMAGETYPE_JPEG: $image = @imagecreatefromjpeg($imagePath); break;
                case IMAGETYPE_PNG:  $image = @imagecreatefrompng($imagePath); break;
                default: return '';
            }
            if (!$image) return '';
            
            // 设置抗锯齿
            imagesavealpha($image, true);
            imagealphablending($image, true);
            
            // 收集所有需要绘制的槽位信息
            $slotsToDraw = [];
            
            // ===== 方式1：从 raw_correct 获取（百度批改原始数据）=====
            if (!empty($task->raw_correct)) {
                $correctData = json_decode($task->raw_correct, true);
                if (!empty($correctData['imageResults'])) {
                    foreach ($correctData['imageResults'] as $imgResult) {
                        foreach ($imgResult['result'] ?? [] as $q) {
                            foreach ($q['slot'] ?? [] as $slot) {
                                // 优先使用 handwritingArea（学生作答区域）坐标
                                $handwritingArea = $slot['handwritingArea'] ?? [];
                                
                                // 如果没有 handwritingArea，使用 questionArea
                                if (empty($handwritingArea)) {
                                    $handwritingArea = $q['questionArea'] ?? [];
                                }
                                
                                // 百度格式转换为 left, top, width, height
                                $leftX = intval($handwritingArea['left_x'] ?? 0);
                                $leftY = intval($handwritingArea['left_y'] ?? 0);
                                $rightX = intval($handwritingArea['right_x'] ?? 0);
                                $rightY = intval($handwritingArea['right_y'] ?? 0);
                                
                                // 确保坐标有效
                                if ($rightX <= $leftX || $rightY <= $leftY) {
                                    continue;
                                }
                                
                                // 判断对错：1=正确, 2=错误
                                $correctResult = intval($slot['correctResult'] ?? $q['correctResult'] ?? 0);
                                $isCorrect = null;
                                
                                if ($correctResult === 1) {
                                    $isCorrect = true;
                                } elseif ($correctResult === 2) {
                                    $isCorrect = false;
                                } elseif (isset($slot['correct'])) {
                                    $isCorrect = boolval($slot['correct']);
                                }
                                
                                // 如果没有批改结果，跳过
                                if ($isCorrect === null) {
                                    continue;
                                }
                                
                                $slotsToDraw[] = [
                                    'left' => $leftX,
                                    'top' => $leftY,
                                    'right' => $rightX,
                                    'bottom' => $rightY,
                                    'is_correct' => $isCorrect,
                                ];
                            }
                        }
                    }
                }
            }
            
            // ===== 方式2：从 standard_result 获取（融合后的标准化数据）=====
            if (!empty($task->standard_result)) {
                $standardData = json_decode($task->standard_result, true);
                if (!empty($standardData['slots'])) {
                    foreach ($standardData['slots'] as $slot) {
                        $location = $slot['location'] ?? [];
                        
                        // location 可能是百度格式 (left_x, left_y, right_x, right_y)
                        // 或标准格式 (left, top, width, height)
                        $left = intval($location['left'] ?? $location['left_x'] ?? 0);
                        $top = intval($location['top'] ?? $location['left_y'] ?? 0);
                        $right = intval($location['right'] ?? $location['right_x'] ?? 0);
                        $bottom = intval($location['bottom'] ?? $location['right_y'] ?? 0);
                        
                        // 如果是 width/height 格式，转换为 right/bottom
                        if (isset($location['width']) && $right === 0) {
                            $right = $left + intval($location['width']);
                        }
                        if (isset($location['height']) && $bottom === 0) {
                            $bottom = $top + intval($location['height']);
                        }
                        
                        // 确保坐标有效
                        if ($right <= $left || $bottom <= $top) {
                            continue;
                        }
                        
                        // 判断对错：1=正确, 2=错误, 3=未答
                        $correctResult = intval($slot['correct_result'] ?? 0);
                        $isCorrect = null;
                        
                        if ($correctResult === 1) {
                            $isCorrect = true;
                        } elseif ($correctResult === 2) {
                            $isCorrect = false;
                        }
                        
                        // 如果没有批改结果，跳过
                        if ($isCorrect === null) {
                            continue;
                        }
                        
                        $slotsToDraw[] = [
                            'left' => $left,
                            'top' => $top,
                            'right' => $right,
                            'bottom' => $bottom,
                            'is_correct' => $isCorrect,
                        ];
                    }
                }
            }
            
            if (empty($slotsToDraw)) {
                Yii::warning("generateAnnotatedImage: 没有找到有效的批改槽位（raw_correct 或 standard_result 均为空或无有效数据）", 'tutor');
                imagedestroy($image);
                return '';
            }
            
            // 绘制所有对号/叉号
            foreach ($slotsToDraw as $slot) {
                // 计算区域中心点
                $cx = $slot['left'] + ($slot['right'] - $slot['left']) / 2;
                $cy = $slot['top'] + ($slot['bottom'] - $slot['top']) / 2;
                
                // 对号/叉号大小
                $markSize = 70;
                $lineWidth = 6;
                
                if ($slot['is_correct'] === true) {
                    // 绿色对号
                    $color = imagecolorallocate($image, 24, 160, 88);
                    imagesetthickness($image, (int)$lineWidth);
                    
                    // 绘制对勾
                    $x1 = $cx - $markSize * 0.5;
                    $y1 = $cy;
                    $x2 = $cx - $markSize * 0.15;
                    $y2 = $cy + $markSize * 0.35;
                    $x3 = $cx + $markSize * 0.5;
                    $y3 = $cy - $markSize * 0.35;
                    
                    imageline($image, (int)$x1, (int)$y1, (int)$x2, (int)$y2, $color);
                    imageline($image, (int)$x2, (int)$y2, (int)$x3, (int)$y3, $color);
                } else {
                    // 红色叉号
                    $color = imagecolorallocate($image, 255, 77, 79);
                    imagesetthickness($image, (int)$lineWidth);
                    
                    $x1 = $cx - $markSize * 0.4;
                    $y1 = $cy - $markSize * 0.4;
                    $x2 = $cx + $markSize * 0.4;
                    $y2 = $cy + $markSize * 0.4;
                    $x3 = $cx + $markSize * 0.4;
                    $y3 = $cy - $markSize * 0.4;
                    $x4 = $cx - $markSize * 0.4;
                    $y4 = $cy + $markSize * 0.4;
                    
                    // 两条斜线
                    imageline($image, (int)$x1, (int)$y1, (int)$x2, (int)$y2, $color);
                    imageline($image, (int)$x3, (int)$y3, (int)$x4, (int)$y4, $color);
                }
            }
            
            // 保存批改图片
            $webrootParent = rtrim(realpath(Yii::getAlias('@webroot') . '/..') ?: (Yii::getAlias('@webroot') . '/..'), '/\\');
            $outputDir = $webrootParent . '/uploads/correction/';
            if (!is_dir($outputDir)) {
                @mkdir($outputDir, 0755, true);
            }
            
            $outputFilename = 'annotated_' . $task->task_id . '.jpg';
            $outputPath = $outputDir . $outputFilename;
            
            imagejpeg($image, $outputPath, 90);
            imagedestroy($image);
            
            if (!file_exists($outputPath)) {
                return '';
            }
            
            $slotCount = count($slotsToDraw);
            Yii::info("generateAnnotatedImage: 成功生成批改图片，共处理 {$slotCount} 个槽位", 'tutor');
            return 'uploads/correction/' . $outputFilename;
            
        } catch (\Exception $e) {
            Yii::error('generateAnnotatedImage failed: ' . $e->getMessage(), 'tutor');
            return '';
        }
    }

    /**
     * 规范化题目数据，兼容新旧两种格式，并按试卷物理位置排序
     * 
     * 新格式 (questions): EduTutorService 返回的结构
     * - num, question_id, type, stem, options_array, student_answer, correct_answer, 
     *   correct_result, reason, location, from_paper_cut, from_correct
     * 
     * 旧格式 (details): 早期存储的数据结构
     * - id, question_text, solution, correct_result, is_correct, student_answer, correct_answer
     * 
     * 排序逻辑：按试卷物理位置 "从上到下、从左到右、先左半边后右半边"
     * 
     * @param array $questions 题目数组（可能是新格式 questions 或旧格式 details）
     * @param string $rawCorrect 批改API原始返回
     * @param string $rawPaperCut 题目切割API原始返回
     * @return array 规范化后的前端格式
     */
    private function normalizeQuestionsForFrontend($questions, $rawCorrect = '', $rawPaperCut = '')
    {
        // 解析原始数据
        $correctData = json_decode($rawCorrect, true) ?: [];
        $cutData = json_decode($rawPaperCut, true) ?: [];

        // 如果 $questions 为空但 rawPaperCut 有数据，尝试从中提取题目
        if (empty($questions) && (!empty($cutData['qus_result']) || !empty($cutData['questions']))) {
            $questions = $this->extractQuestionsFromPaperCut($cutData, $correctData);
        }

        if (empty($questions)) {
            return [];
        }

        // 从 raw_correct 中提取题目信息（包含 slot.reason，可以提取学生答案和正确答案）
        $imageResults = $correctData['imageResults'] ?? [];
        $correctSlots = [];
        $slotLocations = []; // 保存每个 slot 的位置信息（支持 location 和 handwritingArea）
        $slotIdx = 0;
        foreach ($imageResults as $imageResult) {
            foreach ($imageResult['result'] ?? [] as $q) {
                foreach ($q['slot'] ?? [] as $slot) {
                    $correctSlots[] = $slot;
                    // 优先使用 location，其次 handwritingArea（格式：{left_x, top, right_x, right_y}）
                    if (!empty($slot['location'])) {
                        $slotLocations[$slotIdx] = $slot['location'];
                    } elseif (!empty($slot['handwritingArea'])) {
                        $ha = $slot['handwritingArea'];
                        // 将 handwritingArea 转换为 location 格式（保留完整矩形信息）
                        $slotLocations[$slotIdx] = [
                            'left_x' => $ha['left_x'] ?? 0,
                            'left_y' => $ha['left_y'] ?? 0,
                            'right_x' => $ha['right_x'] ?? 0,
                            'right_y' => $ha['right_y'] ?? 0,
                            'left' => $ha['left_x'] ?? 0,
                            'top' => $ha['left_y'] ?? 0,
                            'width' => ($ha['right_x'] ?? 0) - ($ha['left_x'] ?? 0),
                            'height' => ($ha['right_y'] ?? 0) - ($ha['left_y'] ?? 0),
                            'x' => $ha['left_x'] ?? 0,
                            'y' => $ha['left_y'] ?? 0,
                        ];
                    } else {
                        $slotLocations[$slotIdx] = [];
                    }
                    $slotIdx++;
                }
            }
        }

        $cutQuestions = [];
        foreach ($cutData['qus_result'] ?? [] as $q) {
            // 提取题目文字
            $stem = '';
            foreach ($q['qus_element'] ?? [] as $elem) {
                foreach ($elem['elem_word'] ?? [] as $word) {
                    $stem .= $word['word'] ?? '';
                }
            }
            $cutQuestions[] = [
                'stem' => $stem,
                'location' => $q['qus_location'] ?? [],
            ];
        }

        // 判断是否为旧格式（details），旧格式使用 question_text 和 solution 字段
        $isOldFormat = isset($questions[0]['question_text']) || isset($questions[0]['solution']);
        
        // 规范化每道题，同时收集位置信息用于排序
        $normalized = [];
        foreach ($questions as $idx => $item) {
            // 旧格式字段映射
            if ($isOldFormat) {
                // 旧格式转换
                $num = $item['id'] ?? ($idx + 1);
                $stem = $item['question_text'] ?? '';
                $reason = $item['solution'] ?? '';
                $studentAnswer = $item['student_answer'] ?? '';
                $correctAnswer = $item['correct_answer'] ?? '';
                $typeCode = $item['type_code'] ?? null;
            } else {
                // 新格式
                $num = $item['num'] ?? $item['question_id'] ?? ($idx + 1);
                $stem = $item['stem'] ?? '';
                $reason = $item['reason'] ?? '';
                $studentAnswer = $item['student_answer'] ?? '';
                $correctAnswer = $item['correct_answer'] ?? '';
                $typeCode = $item['type_code'] ?? null;
            }
            
            $correctResult = isset($item['correct_result']) ? intval($item['correct_result']) : 0;
            $isCorrect = $item['is_correct'] ?? null;
            
            // 1. 如果 stem 为空，尝试从 cutQuestions 中获取
            // 注意：cutQuestions 只有部分题目，且顺序可能与批改结果不一致
            // 当 cutQuestions 数量少于 questions 数量时，跳过直接匹配
            $cutCount = count($cutQuestions);
            $questionCount = count($questions);
            
            if (empty($stem) && $cutCount >= $questionCount && isset($cutQuestions[$idx])) {
                // 只有当切题结果数量足够时才使用
                $stem = $cutQuestions[$idx]['stem'] ?? '';
            }
            
            // 2. 如果 stem 仍然为空，从 slot.reason 提取
            // 注意：slot.reason 包含完整的分析，但可能不是完整的题干
            // 优先提取题目要求部分
            if (empty($stem)) {
                $matchedSlot = $correctSlots[$idx] ?? null;
                if ($matchedSlot) {
                    $slotReason = $matchedSlot['reason'] ?? '';
                    // 尝试提取题目的核心要求
                    // 常见格式：
                    // - "本题要求选出与其他两种计算方法不同的选项，A和C..." - 选择题
                    // - "题干要求填写...的积是几位数，用户填..." - 填空题
                    // - "识别到用户选B，题干中..." - 格式不一致
                    
                    // 方案1：匹配 "本题要求..." 或 "题干要求..."
                    if (preg_match('/^(?:本题要求|题干要求)[^，,用户]+/u', $slotReason, $descMatch)) {
                        $stem = trim($descMatch[0]);
                    }
                    // 方案2：匹配 "识别到用户...，题干中..." - 提取 "题干中" 之后的内容
                    elseif (preg_match('/题干中[^。，]+/u', $slotReason, $descMatch)) {
                        $stem = trim($descMatch[0]);
                    }
                    // 方案3：提取到 "用户" 之前的内容
                    elseif (preg_match('/^([^，,用户]+)/u', $slotReason, $descMatch)) {
                        $desc = trim($descMatch[1]);
                        if (mb_strlen($desc) >= 5) {
                            $stem = $desc;
                        }
                    }
                }
            }
            
            // 2. 如果学生答案或正确答案为空，尝试从 raw_correct slot 中提取
            if (empty($studentAnswer) || empty($correctAnswer)) {
                $matchedSlot = $correctSlots[$idx] ?? null;
                if ($matchedSlot) {
                    $slotReason = $matchedSlot['reason'] ?? '';

                    // 提取学生答案
                    if (empty($studentAnswer) && !empty($slotReason)) {
                        $patterns = [
                            // "用户作答"千万"" (中文引号包裹的答案)
                            '/用户作答[\x{201C}\x{201D}\x{300C}]([^\x{201D}\x{201C}\x{300D}]+)[\x{201D}\x{201C}\x{300D}]/u',
                            // "用户选A"、"用户填写XX" 等格式
                            '/用户(?:选|作答|填写|填)(?:择)?(?:为)?([A-Za-z0-9一-龥]+)/u',
                            // "作答中36851" 格式
                            '/作答中(\d+)/u',
                            // "作答为X"
                            '/作答(?:为|：|:)([^，。；;、]+)/u',
                        ];
                        foreach ($patterns as $pattern) {
                            if (preg_match($pattern, $slotReason, $matches)) {
                                $studentAnswer = trim($matches[1]);
                                if (!in_array($studentAnswer, ['正确', '错误', '一致', '不符', '与计算结果一致'])) {
                                    break;
                                }
                                $studentAnswer = '';
                            }
                        }
                    }

                    // 提取正确答案
                    if (empty($correctAnswer) && !empty($slotReason)) {
                        $patterns = [
                            '/正确答案应为?([^，。；;、]+)/u',
                            '/正确结果应为?([^，。；;、]+)/u',
                            '/正确计算结果应为?([^，。；;、]+)/u',
                            '/与正确答案([A-Z0-9一-龥]+)不符/u',
                            // "面积应为440000平方米"、"应为720000" 等数字答案
                            '/应为(\d+(?:\.\d+)?)/u',
                        ];
                        foreach ($patterns as $pattern) {
                            if (preg_match($pattern, $slotReason, $matches)) {
                                $extracted = trim($matches[1]);
                                if (!in_array($extracted, ['一致', '不符', '错误', '正确'])) {
                                    $correctAnswer = $extracted;
                                    break;
                                }
                            }
                        }
                    }
                }
            }
            
            // 3. 如果 reason 为空且是旧格式，从 solution 中提取
            if (empty($reason) && !empty($item['solution'])) {
                $reason = $item['solution'];
            }
            
            // 4. 生成题目类型名称
            $type = $this->detectQuestionType([
                'type_code' => $typeCode,
                'type' => $item['type'] ?? null,
                'stem' => $stem,
            ]);
            
            // 获取该题目的位置信息
            // 优先从 raw_paper_cut 的 qus_location 获取（格式：{'points': [{'x':..., 'y':...}]}）
            // 其次从 raw_correct 的 slot.location 获取（格式：{'top':..., 'left':...}）
            $location = [];
            
            // 方法1：从 raw_correct slot 获取
            $slotLoc = $slotLocations[$idx] ?? [];
            if (!empty($slotLoc)) {
                $top = $slotLoc['top'] ?? null;
                $left = $slotLoc['left'] ?? null;
                // 如果有完整的矩形坐标（来自 handwritingArea），直接使用
                if (isset($slotLoc['left_x'], $slotLoc['right_x'])) {
                    $location = $slotLoc;
                } elseif ($top !== null && $top > 0) {
                    $location = ['y' => $top, 'x' => $left ?? 0];
                }
            }
            
            // 方法2：从 raw_paper_cut qus_location 获取（更可靠）
            // qus_location 格式：{'points': [{'x': 240, 'y': 756}, ...]}
            if (empty($location) && isset($cutQuestions[$idx])) {
                $cutLoc = $cutQuestions[$idx]['location'] ?? [];
                if (!empty($cutLoc) && isset($cutLoc['points']) && isset($cutLoc['points'][0])) {
                    $firstPoint = $cutLoc['points'][0];
                    $location = [
                        'x' => $firstPoint['x'] ?? 0,
                        'y' => $firstPoint['y'] ?? 0,
                        'points' => $cutLoc['points'],
                    ];
                }
            }
            
            // 返回前端期望的格式，同时保存位置信息用于排序
            $normalized[] = [
                'num'             => $num,
                'question_id'     => $num,
                'type'            => $type,
                'type_code'       => $typeCode,
                'stem'            => $stem,
                'options_array'   => $item['options_array'] ?? [],
                'student_answer'  => $studentAnswer,
                'correct_answer'  => $correctAnswer,
                'reference_answer'=> $correctAnswer,
                'correct_result'  => $correctResult,
                'is_correct'      => $isCorrect,
                'reason'          => $reason,
                'score'           => $item['score'] ?? 0,
                // 保存位置信息
                '_location'       => $location,
                '_original_index' => $idx,
            ];
        }

        // 按位置排序：从上到下、从左到右、先左半边后右半边
        // 修复：如果题目已有 num 字段（来自 API 的正确顺序），优先使用 num 排序
        // 支持字符串 num（如 "1_1", "2_1"）和数字 num
        $hasNumField = !empty($normalized) && isset($normalized[0]['num']);
        if ($hasNumField) {
            usort($normalized, function($a, $b) {
                $na = $a['num'] ?? '';
                $nb = $b['num'] ?? '';
                // 支持 "1_1" 格式的字符串排序：拆分后按数字部分比较
                if (is_string($na) && is_string($nb) && strpos($na, '_') !== false && strpos($nb, '_') !== false) {
                    $pa = explode('_', $na);
                    $pb = explode('_', $nb);
                    $cmp = intval($pa[0]) - intval($pb[0]);
                    return $cmp !== 0 ? $cmp : (intval($pa[1] ?? 0) - intval($pb[1] ?? 0));
                }
                // 数字排序
                return floatval($na) - floatval($nb);
            });
        } else {
            $normalized = $this->sortQuestionsByLocation($normalized);
        }

        // 移除内部使用的临时字段，转换为前端期望的 location_points 格式
        foreach ($normalized as &$item) {
            $loc = $item['_location'] ?? [];
            if (!empty($loc)) {
                // 转换为 location_points 数组格式 [{x, y}, ...]
                if (isset($loc['points']) && is_array($loc['points'])) {
                    $item['location_points'] = array_map(function($p) {
                        return ['x' => intval($p['x'] ?? 0), 'y' => intval($p['y'] ?? 0)];
                    }, $loc['points']);
                } elseif (isset($loc['left_x'], $loc['left_y'], $loc['right_x'], $loc['right_y'])) {
                    // 从 handwritingArea 矩形坐标转为 4 个点
                    $lx = intval($loc['left_x']);
                    $ly = intval($loc['left_y']);
                    $rx = intval($loc['right_x']);
                    $ry = intval($loc['right_y']);
                    $item['location_points'] = [
                        ['x' => $lx, 'y' => $ly], // 左上
                        ['x' => $rx, 'y' => $ly], // 右上
                        ['x' => $rx, 'y' => $ry], // 右下
                        ['x' => $lx, 'y' => $ry], // 左下
                    ];
                    // 同时设置 location 字段供前端备用
                    $item['location'] = [
                        'left_x' => $lx, 'left_y' => $ly,
                        'right_x' => $rx, 'right_y' => $ry,
                    ];
                } else {
                    // 单个点，转为数组
                    $item['location_points'] = !empty($loc) ? [['x' => intval($loc['x'] ?? 0), 'y' => intval($loc['y'] ?? 0)]] : [];
                }
            } else {
                $item['location_points'] = [];
            }
            unset($item['_location']);
            unset($item['_original_index']);
        }

        return $normalized;
    }

    /**
     * 对正则无法提取正确答案的题目，调用千帆 LLM 批量生成答案
     *
     * @param array $questions normalizeQuestionsForFrontend 返回的题目列表
     * @param string $subject 科目
     * @param int $gradeLevel 年级
     * @return array 生成结果数组，用于持久化
     */
    private function generateMissingAnswers(&$questions, $subject, $gradeLevel)
    {
        // 收集缺失正确答案的题目
        $missingStems = [];
        foreach ($questions as $q) {
            if (empty($q['correct_answer']) && !empty($q['stem'])) {
                $missingStems[] = [
                    'num' => $q['num'] ?? $q['question_id'] ?? 0,
                    'stem' => $q['stem'],
                ];
            }
        }

        if (empty($missingStems)) {
            return [];
        }

        Yii::info('调用千帆LLM生成缺失答案，共 ' . count($missingStems) . ' 题', 'tutor');

        $answers = QianfanServiceV2::generateCorrectAnswers($missingStems, $subject, $gradeLevel);

        if (empty($answers)) {
            return [];
        }

        // 回填到 questions 数组
        foreach ($questions as &$q) {
            $num = $q['num'] ?? $q['question_id'] ?? null;
            foreach ($answers as $ans) {
                $ansNum = $ans['num'] ?? null;
                if ($ansNum !== null && $num == $ansNum && !empty($ans['correct_answer'])) {
                    $q['correct_answer'] = $ans['correct_answer'];
                    $q['reference_answer'] = $ans['correct_answer'];
                }
            }
        }
        unset($q);

        return $answers;
    }

    /**
     * 从 raw_paper_cut 数据中提取题目信息
     * 
     * 当 results.details/questions 为空时，尝试从 raw_paper_cut 中提取
     * 
     * @param array $cutData raw_paper_cut 解析后的数据
     * @param array $correctData raw_correct 解析后的数据（用于获取批改结果）
     * @return array 题目数组
     */
    private function extractQuestionsFromPaperCut($cutData, $correctData = [])
    {
        $questions = [];
        $qusResults = $cutData['qus_result'] ?? [];
        
        // 题目类型映射
        $typeMap = [
            0 => '选择题',
            1 => '判断题',
            2 => '填空题',
            3 => '问答题',
            4 => '其他',
        ];
        
        // 元素类型映射
        $elemTypeNames = [
            0 => '题干',
            1 => '子题',
            2 => '答案',
            3 => '选项',
            4 => '分数',
            5 => '其他',
        ];
        
        // 提取批改结果槽（用于获取学生答案和批改结果）
        $correctSlots = [];
        foreach ($correctData['imageResults'] ?? [] as $imageResult) {
            foreach ($imageResult['result'] ?? [] as $q) {
                foreach ($q['slot'] ?? [] as $slot) {
                    $correctSlots[] = $slot;
                }
            }
        }
        
        foreach ($qusResults as $idx => $q) {
            $typeCode = intval($q['qus_type'] ?? 4);
            $type = $typeMap[$typeCode] ?? '其他';
            
            // 提取题目文字（题干 + 子题）
            $stem = '';
            $subqText = '';
            $elemDetails = $q['qus_element'] ?? [];
            
            foreach ($elemDetails as $elem) {
                $elemType = $elem['elem_type'] ?? 0;
                $elemTypeName = $elemTypeNames[$elemType] ?? '其他';
                
                // 提取文本行
                $words = [];
                $wordInfos = $elem['elem_word'] ?? [];
                foreach ($wordInfos as $wordInfo) {
                    $wordText = $wordInfo['word'] ?? '';
                    if (!empty($wordText)) {
                        $words[] = $wordText;
                    }
                }
                
                $elemText = implode('', $words);
                
                if ($elemType === 0 || $elemType === 1) {
                    // 题干或子题
                    if ($elemType === 0) {
                        $stem = $elemText;
                    } else {
                        $subqText = $elemText;
                    }
                }
            }
            
            // 拼接子题
            if (!empty($subqText)) {
                $stem = trim($stem) . "\n" . trim($subqText);
            }
            
            // 从批改结果中获取学生答案和批改结果
            $studentAnswer = '';
            $correctAnswer = '';
            $correctResult = 0;
            $isCorrect = null;
            $reason = '';
            
            $slot = $correctSlots[$idx] ?? null;
            if ($slot) {
                // 从 reason 字段提取学生答案
                $slotReason = $slot['result'] ?? $slot['reason'] ?? '';
                
                // 提取学生答案
                if (preg_match('/用户(?:选|作答|填写)(?:为)?([A-Za-z0-9a-zA-Z\u4e00-\u9fa5]+)/u', $slotReason, $matches)) {
                    $studentAnswer = trim($matches[1]);
                }
                
                // 提取正确答案
                if (preg_match('/正确(?:答案是?|答)(?:为)?([A-Za-z0-9a-zA-Z\u4e00-\u9fa5]+)/u', $slotReason, $matches)) {
                    $correctAnswer = trim($matches[1]);
                }
                
                // 判断是否正确
                if (isset($slot['result']) && is_numeric($slot['result'])) {
                    $correctResult = intval($slot['result']);
                    $isCorrect = ($correctResult === 1);
                } elseif (isset($slot['correct'])) {
                    $isCorrect = boolval($slot['correct']);
                    $correctResult = $isCorrect ? 1 : 2;
                }
            }
            
            // 尝试从 raw_paper_cut 的 elem_text 中提取更多信息
            $elemText = $q['elem_text'] ?? [];
            if (!empty($elemText) && is_array($elemText)) {
                $elemTextStr = implode('', $elemText);
                // 如果 stem 为空但 elem_text 有内容，使用 elem_text
                if (empty($stem) && !empty($elemTextStr)) {
                    $stem = $elemTextStr;
                }
            }
            
            $questions[] = [
                'type_code' => $typeCode,
                'type' => $type,
                'stem' => $stem,
                'student_answer' => $studentAnswer,
                'correct_answer' => $correctAnswer,
                'correct_result' => $correctResult,
                'is_correct' => $isCorrect,
                'reason' => $reason,
                'score' => 0,
                // 保存位置信息
                'qus_location' => $q['qus_location'] ?? [],
            ];
        }
        
        return $questions;
    }
    
    /**
     * 按试卷物理位置排序题目
     * 
     * 排序逻辑：
     * 1. 首先按 top（纵向位置）排序
     * 2. 然后按 left（横向位置）排序
     * 3. 如果是 A3 双页扫描的试卷（左右两页），优先排左半边，再排右半边
     * 
     * @param array $questions 题目数组
     * @return array 排序后的题目数组
     */
    private function sortQuestionsByLocation($questions)
    {
        if (empty($questions)) {
            return [];
        }

        // 提取所有题目的位置信息
        $validY = 0;  // y 坐标（上到下）
        $validX = 0;  // x 坐标（左到右）
        
        foreach ($questions as $idx => $q) {
            $loc = $q['_location'] ?? [];
            // 优先使用 x/y 格式（百度 API 新格式），兼容 top/left 格式
            $y = $loc['y'] ?? $loc['top'] ?? null;
            $x = $loc['x'] ?? $loc['left'] ?? null;
            
            if ($y !== null && $y > 0) {
                $validY++;
            }
            if ($x !== null && $x > 0) {
                $validX++;
            }
        }

        // 如果大部分题目的位置都是有效的，使用位置排序
        $hasValidLocation = ($validY > count($questions) * 0.5);
        
        if ($hasValidLocation && $validX > 0) {
            // 固定阈值：x < 1000 为左半边，x >= 1000 为右半边
            $leftThreshold = 1000;
            
            // 按位置排序：先左右分组，再按 y 排序
            usort($questions, function($a, $b) use ($leftThreshold) {
                $locA = $a['_location'] ?? [];
                $locB = $b['_location'] ?? [];
                
                // 优先使用 x/y 格式
                $xA = $locA['x'] ?? $locA['left'] ?? 0;
                $xB = $locB['x'] ?? $locB['left'] ?? 0;
                $yA = $locA['y'] ?? $locA['top'] ?? 0;
                $yB = $locB['y'] ?? $locB['top'] ?? 0;
                
                // 判断是左半边还是右半边
                $isLeftA = $xA < $leftThreshold;
                $isLeftB = $xB < $leftThreshold;
                
                // 如果不在同一半边，左半边优先（isLeft=0 排前面）
                if ($isLeftA != $isLeftB) {
                    return $isLeftA ? -1 : 1;
                }
                
                // 在同一半边内，先按 y（上到下）再按 x（左到右）
                if ($yA != $yB) {
                    return $yA - $yB;
                }
                return $xA - $xB;
            });
            
            return $questions;
        }
        
        // 位置信息无效，保持原有顺序
        return $questions;
    }

    /**
     * 检测题目类型
     */
    private function detectQuestionType($item)
    {
        $questionText = $item['question_text'] ?? '';
        $options = $item['options'] ?? $item['options_array'] ?? [];
        $typeCode = $item['type_code'] ?? null;
        $typeName = $item['type'] ?? '';

        // 优先使用 type_code 字段（百度 API 的类型代码）
        // 0: 选择题, 1: 判断题, 2: 填空题, 3: 问答题, 4: 其他
        if ($typeCode !== null) {
            $typeMap = [
                0 => '选择题',
                1 => '判断题',
                2 => '填空题',
                3 => '问答题',
                4 => '解答题',
            ];
            if (isset($typeMap[$typeCode])) {
                return $typeMap[$typeCode];
            }
        }

        // 如果有 type_name 且不是"未知"，直接使用
        if (!empty($typeName) && $typeName !== '未知' && $typeName !== '其他') {
            return $typeName;
        }

        // 根据内容判断题目类型
        if (stripos($questionText, '选择') !== false || count($options) >= 2) {
            return '选择题';
        }
        if (stripos($questionText, '填空') !== false) {
            return '填空题';
        }
        if (stripos($questionText, '解答') !== false || stripos($questionText, '计算') !== false) {
            return '解答题';
        }
        if (stripos($questionText, '判断') !== false) {
            return '判断题';
        }

        return '未知';
    }

    /**
     * 解析选项
     */
    private function parseOptions($item)
    {
        $options = $item['options'] ?? $item['options_array'] ?? [];

        if (is_string($options)) {
            // 如果是字符串，尝试解析
            $options = json_decode($options, true) ?? [];
        }

        if (is_array($options) && !empty($options)) {
            return $options;
        }

        // 尝试从 question_text 中提取选项
        $questionText = $item['question_text'] ?? '';
        if (preg_match_all('/([A-F])\.\s*([^A-F\n]+?)(?=[A-F]\.|$)/i', $questionText, $matches)) {
            return $matches[0];
        }

        return [];
    }

    /**
     * 映射批改结果
     * @return int 1=正确, 0=错误, -1=未批改
     */
    private function mapCorrectResult($item)
    {
        // 优先使用 is_correct 字段
        if (isset($item['is_correct'])) {
            return $item['is_correct'] ? 1 : 0;
        }

        // 检查是否有明确的批改结果
        $result = $item['correct_result'] ?? null;
        if ($result !== null) {
            return (int)$result;
        }

        // 如果有正确答案和学生答案，可以判断
        $studentAnswer = $item['student_answer'] ?? '';
        $correctAnswer = $item['correct_answer'] ?? '';

        if (empty($studentAnswer) || $studentAnswer === '未批改') {
            return -1;
        }

        if (!empty($correctAnswer) && $studentAnswer === $correctAnswer) {
            return 1;
        }

        // 如果有 solution 且包含"正确"，认为是正确的
        $solution = $item['solution'] ?? '';
        if (stripos($solution, '正确') !== false && stripos($solution, '错误') === false) {
            return 1;
        }

        return -1;
    }

    /**
     * 解析 BaiduCorrectionService 返回的批改结果
     * 
     * @param array $correctionResult BaiduCorrectionService::correct() 返回的结果
     * @return array 标准化后的结果格式
     */
    private function parseBaiduCorrectionResult($correctionResult, $taskId, $subject, $gradeLevel, $studentId, $studentName)
    {
        $questions = $correctionResult['questions'] ?? [];
        $summary = $correctionResult['summary'] ?? [];
        
        $subjectMap = [
            'math' => '数学', 'chinese' => '语文', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
        ];
        $subjectName = $subjectMap[$subject] ?? '数学';
        
        // 转换为前端期望的格式 - 兼容前端 uses questions 数组
        $frontendQuestions = [];
        foreach ($questions as $idx => $q) {
            $isCorrect = $q['correct'] ?? null;
            $correctResult = 0;
            if ($isCorrect === true) {
                $correctResult = 1;
            } elseif ($isCorrect === false) {
                $correctResult = 2;
            }
            
            // 题干：优先使用 student_answer_extracted（从 reason 中提取的作答内容）
            // 如果没有，使用 "题目 " + 序号
            $stem = $q['student_answer_extracted'] ?? $q['reason'] ?? ('题目 ' . ($idx + 1));
            // 清理 stem，如果是哈希值或太长，截取
            if (preg_match('/^[a-f0-9]{32}$/', $stem) || mb_strlen($stem) > 100) {
                $stem = '题目 ' . ($idx + 1);
            }
            
            // 从 reason 中提取学生答案和正确答案
            $studentAnswer = $q['student_answer'] ?? $this->extractStudentAnswerFromReason($q['reason'] ?? '');
            $correctAnswer = $q['reference_answer'] ?? $this->extractCorrectAnswerFromReason($q['reason'] ?? '');
            
            $frontendQuestions[] = [
                'question_id' => $idx + 1,
                'num' => $idx + 1,
                'type' => '计算题',
                'stem' => $stem,
                'options_array' => [],
                'student_answer' => $studentAnswer,
                'correct_answer' => $correctAnswer,
                'reference_answer' => $correctAnswer,
                'correct_result' => $correctResult,
                'is_correct' => $isCorrect,
                'reason' => $q['reason'] ?? '',
                'correction_mark' => $correctResult === 1 ? '√' : ($correctResult === 2 ? '×' : ''),
                'location' => $q['location'] ?? [],
            ];
        }
        
        $total = $summary['total'] ?? count($frontendQuestions);
        $correctCount = $summary['correct'] ?? 0;
        $wrongCount = $summary['wrong'] ?? 0;
        $unansweredCount = $summary['unanswered'] ?? 0;
        $score = $summary['accuracy'] ?? ($total > 0 ? round($correctCount / $total * 100) : 0);
        
        return [
            'task_id' => $taskId,
            'batch_id' => $taskId,
            'subject' => $subject,
            'subject_name' => $subjectName,
            'grade_level' => $gradeLevel,
            'student_id' => $studentId,
            'student_name' => $studentName,
            'upload_type' => 'homework',
            // 前端期望的格式
            'questions' => $frontendQuestions,
            'summary' => [
                'total' => $total,
                'total_score' => $total,
                'earned_score' => $correctCount,
                'correct' => $correctCount,
                'wrong' => $wrongCount,
                'wrong_count' => $wrongCount,
                'unanswered_count' => $unansweredCount,
                'score' => $score,
                'api_type' => 'correct_edu',
            ],
            // 兼容旧格式
            'details' => $frontendQuestions,
            'cut_success' => false,
            'correct_success' => $correctionResult['success'] ?? true,
            'corrected_image_url' => '',
            'mistakes_saved' => 0,
            'has_mistakes' => $wrongCount > 0,
            'created_at' => date('Y-m-d H:i:s'),
        ];
    }
    
    /**
     * 从 reason 中提取学生答案
     */
    private function extractStudentAnswerFromReason($reason)
    {
        if (empty($reason)) return '';
        
        // 匹配 "用户作答为XX" 或 "用户作答为XX，与"
        if (preg_match('/用户作答为([^，。；；、]+)/u', $reason, $matches)) {
            return trim($matches[1]);
        }
        // 匹配 "用户填写XX"
        if (preg_match('/用户填写([^，。；；、]+)/u', $reason, $matches)) {
            return trim($matches[1]);
        }
        // 匹配 "作答为XX"
        if (preg_match('/作答为([^，。；；、]+)/u', $reason, $matches)) {
            return trim($matches[1]);
        }
        // 匹配 "计算结果XX"
        if (preg_match('/(?:计算)?结果[为是]?([^\s，。；；、]+)/u', $reason, $matches)) {
            return trim($matches[1]);
        }
        
        return '';
    }
    
    /**
     * 从 reason 中提取正确答案
     */
    private function extractCorrectAnswerFromReason($reason)
    {
        if (empty($reason)) return '';
        
        // 匹配 "正确答案为XX"
        if (preg_match('/正确答案为([^，。；；、]+)/u', $reason, $matches)) {
            return trim($matches[1]);
        }
        // 匹配 "正确结果为XX"
        if (preg_match('/正确结果为([^，。；；、]+)/u', $reason, $matches)) {
            return trim($matches[1]);
        }
        // 匹配 "应为XX" 或 "应该是XX"
        if (preg_match('/应[为是]?([^\s，。；；、]+)/u', $reason, $matches)) {
            return trim($matches[1]);
        }
        
        return '';
    }

    /**
     * 解析作文识别结果
     */
    private function parseCompositionResult($compositionResult, $taskId, $subject, $gradeLevel, $studentId, $studentName)
    {
        $success = $compositionResult['success'] ?? false;
        $title = $compositionResult['title'] ?? '';
        $content = $compositionResult['content'] ?? '';
        $paragraphs = $compositionResult['paragraphs'] ?? [];
        $wordCount = $compositionResult['word_count'] ?? 0;
        $paragraphCount = $compositionResult['paragraph_count'] ?? count($paragraphs);
        
        $subjectMap = [
            'math' => '数学', 'chinese' => '语文', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
        ];
        $subjectName = $subjectMap[$subject] ?? '数学';
        
        return [
            'task_id' => $taskId,
            'batch_id' => $taskId,
            'subject' => $subject,
            'subject_name' => $subjectName,
            'grade_level' => $gradeLevel,
            'student_id' => $studentId,
            'student_name' => $studentName,
            'upload_type' => 'composition',
            'details' => [
                'type' => 'composition',
                'title' => $title,
                'content' => $content,
                'paragraphs' => $paragraphs,
                'word_count' => $wordCount,
                'paragraph_count' => $paragraphCount,
            ],
            'summary' => [
                'type' => 'composition',
                'success' => $success,
                'title' => $title,
                'word_count' => $wordCount,
                'paragraph_count' => $paragraphCount,
            ],
            'cut_success' => $success,
            'correct_success' => false,
            'mistakes_saved' => 0,
            'has_mistakes' => false,
            'created_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * 解析批改结果
     */
    private function parseAnalyzeResult($analyzeResult, $taskId, $subject, $gradeLevel, $studentId, $studentName)
    {
        $questions = $analyzeResult['questions'] ?? [];
        $details = [];
        $correctCount = 0;
        $wrongCount = 0;
        $unansweredCount = 0;
        
        $subjectMap = [
            'math' => '数学', 'chinese' => '语文', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
        ];
        $subjectName = $subjectMap[$subject] ?? '数学';
        
        foreach ($questions as $idx => $q) {
            // 优先使用 correct_result（整数值），其次使用 is_correct（布尔值）
            $correctResult = isset($q['correct_result']) && $q['correct_result'] !== '' 
                ? intval($q['correct_result']) 
                : null;
            
            // 如果 correct_result 为 null，从 is_correct 推断
            if ($correctResult === null && isset($q['is_correct'])) {
                if ($q['is_correct'] === true || $q['is_correct'] === 1 || $q['is_correct'] === '1') {
                    $correctResult = 1;
                } elseif ($q['is_correct'] === false || $q['is_correct'] === 0 || $q['is_correct'] === '0') {
                    $correctResult = 2;
                }
            }
            
            $isCorrect = null;
            if ($correctResult !== null) {
                if ($correctResult === 1) {
                    $correctCount++;
                    $isCorrect = true;
                } elseif ($correctResult === 2) {
                    $wrongCount++;
                    $isCorrect = false;
                } elseif ($correctResult === 3) {
                    $unansweredCount++;
                }
            }
            
            $details[] = [
                'id' => $idx + 1,
                'question_text' => $q['stem'] ?? $q['content'] ?? '',
                'correct_result' => $correctResult,  // 添加：正确结果代码（1=正确, 2=错误, 3=未作答）
                'is_correct' => $isCorrect,
                'student_answer' => $q['student_answer'] ?? $q['answer'] ?? '',
                'correct_answer' => $q['correct_answer'] ?? $q['reference_answer'] ?? '',
                'solution' => $q['reason'] ?? null,
            ];
        }
        
        $total = count($details);
        $score = $total > 0 ? round(($correctCount + $unansweredCount) / $total * 100) : 0;
        
        return [
            'task_id' => $taskId,
            'batch_id' => $taskId,
            'subject' => $subject,
            'subject_name' => $subjectName,
            'grade_level' => $gradeLevel,
            'student_id' => $studentId,
            'student_name' => $studentName,
            'upload_type' => 'homework',
            'details' => $details,
            'summary' => [
                'total_questions' => $total,
                'correct_count' => $correctCount,
                'wrong_count' => $wrongCount,
                'unanswered_count' => $unansweredCount,
                'score' => $score,
                'cut_api' => $analyzeResult['api_type'] ?? 'unknown',
            ],
            'cut_success' => $analyzeResult['cut_success'] ?? false,
            'correct_success' => $analyzeResult['correct_success'] ?? false,
            'corrected_image_url' => $analyzeResult['corrected_image_url'] ?? '',  // 批改标注图片
            'mistakes_saved' => 0,
            'has_mistakes' => $wrongCount > 0,
            'created_at' => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * 保存错题到错题本
     */
    private function saveMistakes($result, $taskId, $userId, $studentId, $studentName, $subject, $gradeLevel)
    {
        try {
            $details = $result['details'] ?? [];
            $mistakesSaved = 0;
            
            foreach ($details as $q) {
                if (isset($q['is_correct']) && $q['is_correct'] === false) {
                    $this->saveMistake($q, $taskId, $userId, $studentId, $studentName, $subject, $gradeLevel);
                    $mistakesSaved++;
                }
            }
            
            return $mistakesSaved;
            
        } catch (\Exception $e) {
            Yii::error("保存错题失败: " . $e->getMessage(), 'tutor');
            return 0;
        }
    }
    
    /**
     * 保存单条错题
     */
    private function saveMistake($question, $taskId, $userId, $studentId, $studentName, $subject, $gradeLevel)
    {
        $columns = [
            'task_id' => $taskId,
            'user_id' => $userId,
            'student_id' => $studentId,
            'student_name' => $studentName,
            'subject' => $subject,
            'grade_level' => $gradeLevel,
            'question_id' => $question['question_id'] ?? uniqid('q_'),
            'question_content' => $question['question_content'] ?? $question['stem'] ?? '',
            'student_answer' => $question['student_answer'] ?? '',
            'correct_answer' => $question['correct_answer'] ?? '',
            'reason' => $question['solution'] ?? '',
            'created_at' => time(),
            'updated_at' => time(),
        ];
        
        try {
            Yii::$app->db->createCommand()->insert('rf_addon_tutor_mistake', $columns)->execute();
        } catch (\Exception $e) {
            Yii::error("保存错题记录失败: " . $e->getMessage(), 'tutor');
        }
    }

    /**
     * 获取文件MIME类型
     */
    private function getMimeType($filePath)
    {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mimeTypes = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'bmp' => 'image/bmp',
        ];
        return $mimeTypes[$ext] ?? 'image/jpeg';
    }

    /**
     * 文件转Base64
     */
    private function fileToBase64($filePath, $mimeType)
    {
        if (!file_exists($filePath)) {
            return null;
        }
        $content = file_get_contents($filePath);
        return 'data:' . $mimeType . ';base64,' . base64_encode($content);
    }
    
    /**
     * 获取科目名称
     */
    private function getSubjectName($subject)
    {
        $subjectMap = [
            'math' => '数学', 'chinese' => '语文', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        return $subjectMap[$subject] ?? '数学';
    }

    /**
     * 保存原始API数据到数据库
     * 
     * @param string $taskId
     * @param array $analyzeResult EduTutorService::analyzeHomework 返回的结果
     */
    private function saveRawApiData($taskId, $analyzeResult)
    {
        try {
            $task = Task::findByTaskId($taskId);
            if (!$task) {
                return;
            }
            
            // 保存 paper_cut 原始数据
            if (isset($analyzeResult['raw_paper_cut']) && is_array($analyzeResult['raw_paper_cut'])) {
                $task->raw_paper_cut = json_encode($analyzeResult['raw_paper_cut'], JSON_UNESCAPED_UNICODE);
            }
            
            // 保存 correct 原始数据
            if (isset($analyzeResult['raw_correct']) && is_array($analyzeResult['raw_correct'])) {
                $task->raw_correct = json_encode($analyzeResult['raw_correct'], JSON_UNESCAPED_UNICODE);
            }
            
            // 保存 handwriting 原始数据（如果有）
            if (isset($analyzeResult['raw_handwriting']) && is_array($analyzeResult['raw_handwriting'])) {
                $task->raw_handwriting = json_encode($analyzeResult['raw_handwriting'], JSON_UNESCAPED_UNICODE);
            }
            
            $task->save(false);
            Yii::info("原始API数据已保存到任务: {$taskId}", 'tutor');
            
        } catch (\Exception $e) {
            Yii::error("保存原始API数据失败: " . $e->getMessage(), 'tutor');
        }
    }

    /**
     * 从原始API数据重新分析批改结果
     * 
     * 使用保存的 raw_paper_cut 和 raw_correct 数据重新解析
     * 
     * @param string $taskId
     * @return array 重新分析后的结果
     */
    public function reanalyzeFromRawData($taskId)
    {
        $task = Task::findByTaskId($taskId);
        if (!$task) {
            throw new \Exception('任务不存在');
        }
        
        // 获取原始数据
        $rawPaperCut = json_decode($task->raw_paper_cut ?? '{}', true);
        $rawCorrect = json_decode($task->raw_correct ?? '{}', true);
        
        if (empty($rawPaperCut) && empty($rawCorrect)) {
            throw new \Exception('没有保存的原始API数据');
        }
        
        Yii::info("开始从原始数据重新分析任务: {$taskId}", 'tutor');
        Yii::info("rawPaperCut 存在: " . (!empty($rawPaperCut) ? 'YES' : 'NO'), 'tutor');
        Yii::info("rawCorrect 存在: " . (!empty($rawCorrect) ? 'YES' : 'NO'), 'tutor');
        
        // 如果有 raw_correct，直接使用它（包含完整的批改结果）
        if (!empty($rawCorrect)) {
            $correctQuestions = $this->parseRawCorrectResult($rawCorrect);
            Yii::info("从 raw_correct 解析出 " . count($correctQuestions) . " 道题", 'tutor');
            
            // 如果也有 raw_paper_cut，尝试合并
            if (!empty($rawPaperCut)) {
                $cutQuestions = $this->parseRawPaperCutResult($rawPaperCut);
                Yii::info("从 raw_paper_cut 解析出 " . count($cutQuestions) . " 道题", 'tutor');
                
                // 使用 paper_cut 结果增强 correct 结果
                $mergedQuestions = $this->mergeRawResults($cutQuestions, $correctQuestions);
                Yii::info("合并后得到 " . count($mergedQuestions) . " 道题", 'tutor');
                
                return $this->buildResultFromQuestions($mergedQuestions, $task->subject, $task->grade_level);
            }
            
            return $this->buildResultFromQuestions($correctQuestions, $task->subject, $task->grade_level);
        }
        
        // 只有 raw_paper_cut
        if (!empty($rawPaperCut)) {
            $cutQuestions = $this->parseRawPaperCutResult($rawPaperCut);
            return $this->buildResultFromQuestions($cutQuestions, $task->subject, $task->grade_level);
        }
        
        throw new \Exception('无法解析原始数据');
    }

    /**
     * 解析 raw_correct 数据
     */
    private function parseRawCorrectResult($rawCorrect)
    {
        $questions = [];
        $imageResults = $rawCorrect['imageResults'] ?? [];
        
        foreach ($imageResults as $imageResult) {
            $items = $imageResult['result'] ?? [];
            
            foreach ($items as $index => $item) {
                $typeCode = $item['type'] ?? 0;
                $correctResult = isset($item['correctResult']) ? intval($item['correctResult']) : 0;
                
                // 处理 slots
                $slots = $item['slot'] ?? [];
                if (!empty($slots)) {
                    foreach ($slots as $slotIndex => $slot) {
                        $slotResult = isset($slot['correctResult']) ? intval($slot['correctResult']) : $correctResult;
                        $slotReason = $slot['reason'] ?? $item['reason'] ?? '';
                        
                        // 提取学生答案
                        $studentAnswer = $slot['studentAnswer'] ?? '';
                        if (empty($studentAnswer) && preg_match('/用户作答为([^，。；;、]+)/u', $slotReason, $matches)) {
                            $studentAnswer = trim($matches[1]);
                        }
                        
                        // 提取正确答案
                        $correctAnswer = $slot['correctAnswer'] ?? '';
                        if (empty($correctAnswer) && preg_match('/正确结果为([^，。；;、]+)/u', $slotReason, $matches)) {
                            $correctAnswer = trim($matches[1]);
                        } elseif (empty($correctAnswer) && preg_match('/正确答案为([^，。；;、]+)/u', $slotReason, $matches)) {
                            $correctAnswer = trim($matches[1]);
                        }
                        
                        $questions[] = [
                            'num' => count($questions) + 1,
                            'type_code' => $typeCode,
                            'correct_result' => $slotResult,
                            'is_correct' => ($slotResult === 1),
                            'student_answer' => $studentAnswer,
                            'correct_answer' => $correctAnswer,
                            'reason' => $slotReason,
                            'location' => $slot['location'] ?? $slot['handwritingArea'] ?? [],
                            'content' => $item['question'] ?? '',
                        ];
                    }
                } else {
                    // 没有 slots 的情况
                    $reason = $item['reason'] ?? '';
                    
                    // 提取学生答案
                    $studentAnswer = $item['studentAnswer'] ?? '';
                    if (empty($studentAnswer) && preg_match('/用户作答为([^，。；;、]+)/u', $reason, $matches)) {
                        $studentAnswer = trim($matches[1]);
                    }
                    
                    // 提取正确答案
                    $correctAnswer = $item['correctAnswer'] ?? '';
                    if (empty($correctAnswer) && preg_match('/正确结果为([^，。；;、]+)/u', $reason, $matches)) {
                        $correctAnswer = trim($matches[1]);
                    } elseif (empty($correctAnswer) && preg_match('/正确答案为([^，。；;、]+)/u', $reason, $matches)) {
                        $correctAnswer = trim($matches[1]);
                    }
                    
                    $questions[] = [
                        'num' => count($questions) + 1,
                        'type_code' => $typeCode,
                        'correct_result' => $correctResult,
                        'is_correct' => ($correctResult === 1),
                        'student_answer' => $studentAnswer,
                        'correct_answer' => $correctAnswer,
                        'reason' => $reason,
                        'location' => $item['location'] ?? [],
                        'content' => $item['question'] ?? '',
                    ];
                }
            }
        }
        
        return $questions;
    }

    /**
     * 解析 raw_paper_cut 数据
     */
    private function parseRawPaperCutResult($rawPaperCut)
    {
        $questions = [];
        $qusResults = $rawPaperCut['qus_result'] ?? [];
        
        foreach ($qusResults as $index => $item) {
            $typeCode = $item['type'] ?? 4;
            $probability = $item['probability'] ?? 0;
            
            // 获取文本内容
            $content = $item['text'] ?? '';
            $answerText = '';
            $interpretationText = '';
            
            $elements = $item['element'] ?? [];
            foreach ($elements as $elem) {
                $type = $elem['type_code'] ?? -1;
                $text = $elem['combined_text'] ?? $elem['text'] ?? '';
                
                if ($type === 2) { // 答案
                    $answerText = $text;
                } elseif ($type === 5) { // 参考答案
                    $interpretationText = $text;
                }
            }
            
            $questions[] = [
                'num' => $index + 1,
                'type_code' => $typeCode,
                'correct_result' => 0, // 切题接口没有批改结果
                'is_correct' => null,
                'student_answer' => $answerText,
                'correct_answer' => $interpretationText,
                'reason' => '未批改',
                'location' => $item['location'] ?? [],
                'content' => $content,
            ];
        }
        
        return $questions;
    }

    /**
     * 合并切题和批改结果
     */
    private function mergeRawResults($cutQuestions, $correctQuestions)
    {
        // 按位置匹配
        $merged = [];
        
        foreach ($cutQuestions as $cutQ) {
            $cutLocation = $cutQ['location'] ?? [];
            $bestMatch = null;
            $bestDistance = PHP_INT_MAX;
            
            foreach ($correctQuestions as $correctQ) {
                $correctLocation = $correctQ['location'] ?? [];
                $distance = $this->calculateLocationDistance($cutLocation, $correctLocation);
                
                if ($distance < $bestDistance && $distance < 200) { // 距离阈值200像素
                    $bestDistance = $distance;
                    $bestMatch = $correctQ;
                }
            }
            
            if ($bestMatch) {
                // 合并数据
                $merged[] = [
                    'num' => count($merged) + 1,
                    'type_code' => $cutQ['type_code'],
                    'correct_result' => $bestMatch['correct_result'],
                    'is_correct' => $bestMatch['is_correct'],
                    'student_answer' => $bestMatch['student_answer'] ?: $cutQ['student_answer'],
                    'correct_answer' => $bestMatch['correct_answer'] ?: $cutQ['correct_answer'],
                    'reason' => $bestMatch['reason'],
                    'location' => $cutQ['location'],
                    'content' => $cutQ['content'],
                ];
            } else {
                // 没有匹配到，使用切题结果
                $merged[] = $cutQ;
            }
        }
        
        // 如果合并后数量太少，直接使用批改结果
        if (count($merged) < count($correctQuestions) * 0.5) {
            return $correctQuestions;
        }
        
        return $merged;
    }

    /**
     * 计算两个位置的距离
     */
    private function calculateLocationDistance($loc1, $loc2)
    {
        if (empty($loc1) || empty($loc2)) {
            return PHP_INT_MAX;
        }
        
        // 位置格式: {left_x, left_y, right_x, right_y}
        $x1 = ($loc1['left_x'] ?? 0) + ($loc1['right_x'] ?? 0) / 2;
        $y1 = ($loc1['left_y'] ?? 0) + ($loc1['right_y'] ?? 0) / 2;
        $x2 = ($loc2['left_x'] ?? 0) + ($loc2['right_x'] ?? 0) / 2;
        $y2 = ($loc2['left_y'] ?? 0) + ($loc2['right_y'] ?? 0) / 2;
        
        return sqrt(pow($x1 - $x2, 2) + pow($y1 - $y2, 2));
    }

    /**
     * 从题目列表构建结果
     */
    private function buildResultFromQuestions($questions, $subject, $gradeLevel)
    {
        $details = [];
        $correctCount = 0;
        $wrongCount = 0;
        $unansweredCount = 0;
        
        $subjectMap = [
            'math' => '数学', 'chinese' => '语文', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
        ];
        $subjectName = $subjectMap[$subject] ?? '数学';
        
        foreach ($questions as $idx => $q) {
            $correctResult = $q['correct_result'] ?? 0;
            $isCorrect = null;
            
            if ($correctResult === 1) {
                $correctCount++;
                $isCorrect = true;
            } elseif ($correctResult === 2) {
                $wrongCount++;
                $isCorrect = false;
            } elseif ($correctResult === 3) {
                $unansweredCount++;
            }
            
            // 生成 reason
            $reason = $q['reason'] ?? '';
            if (empty($reason)) {
                if ($correctResult === 1) {
                    $reason = '作答正确';
                } elseif ($correctResult === 2) {
                    $reason = '作答错误';
                } elseif ($correctResult === 3) {
                    $reason = '未作答';
                } else {
                    $reason = '未批改';
                }
            }
            
            $details[] = [
                'id' => $idx + 1,
                'question_text' => $q['content'] ?? '',
                'correct_result' => $correctResult,
                'is_correct' => $isCorrect,
                'student_answer' => $q['student_answer'] ?? '',
                'correct_answer' => $q['correct_answer'] ?? '',
                'solution' => $reason,
            ];
        }
        
        $total = count($details);
        $score = $total > 0 ? round(($correctCount + $unansweredCount) / $total * 100) : 0;
        
        return [
            'details' => $details,
            'summary' => [
                'total_questions' => $total,
                'correct_count' => $correctCount,
                'wrong_count' => $wrongCount,
                'unanswered_count' => $unansweredCount,
                'score' => $score,
            ],
            'has_mistakes' => $wrongCount > 0,
        ];
    }

    /**
     * 重新分析指定任务
     * 
     * @param int $taskId
     * @return array
     */
    public function actionReanalyze()
    {
        $taskId = Yii::$app->request->get('task_id') ?? Yii::$app->request->post('task_id');
        
        if (empty($taskId)) {
            return ResultHelper::json(422, '请提供 task_id');
        }
        
        try {
            $result = $this->reanalyzeFromRawData($taskId);
            
            // 更新数据库中的 results
            $task = Task::findByTaskId($taskId);
            if ($task) {
                $existingResults = json_decode($task->results ?? '{}', true);
                $existingResults = array_merge($existingResults, $result);
                $task->results = json_encode($existingResults, JSON_UNESCAPED_UNICODE);
                $task->save(false);
            }
            
            return ResultHelper::json(200, '重新分析完成', $result);
            
        } catch (\Exception $e) {
            return ResultHelper::json(500, '重新分析失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取当前用户组别
     * 
     * @return string 'student', 'parent', 'teacher', 或空字符串
     */
    private function getUserGroup()
    {
        try {
            // 直接从 Authorization Header 获取 token 并查询数据库
            $authHeader = Yii::$app->request->headers->get('Authorization', '');
            if (strpos($authHeader, 'Bearer ') === 0) {
                $token = substr($authHeader, 7);
            } else {
                $token = Yii::$app->request->get('access_token', '');
            }
            
            if (!empty($token)) {
                $row = Yii::$app->db->createCommand(
                    "SELECT `group`, member_id FROM rf_member_access_token WHERE token = :token AND status = 1 LIMIT 1"
                )->bindParam(':token', $token)->queryOne();
                if ($row && !empty($row['group'])) {
                    return $row['group'];
                }
            }
        } catch (\Exception $e) {
            Yii::warning('获取用户组别失败: ' . $e->getMessage(), 'tutor');
        }
        return '';
    }
    
    /**
     * 获取当前用户ID（通过token）
     * 
     * @return int
     */
    private function getUserIdFromToken()
    {
        try {
            $authHeader = Yii::$app->request->headers->get('Authorization', '');
            if (strpos($authHeader, 'Bearer ') === 0) {
                $token = substr($authHeader, 7);
            } else {
                $token = Yii::$app->request->get('access_token', '');
            }
            
            if (!empty($token)) {
                $row = Yii::$app->db->createCommand(
                    "SELECT member_id FROM rf_member_access_token WHERE token = :token AND status = 1 LIMIT 1"
                )->bindParam(':token', $token)->queryOne();
                if ($row && !empty($row['member_id'])) {
                    return (int)$row['member_id'];
                }
            }
        } catch (\Exception $e) {
            Yii::warning('获取用户ID失败: ' . $e->getMessage(), 'tutor');
        }
        return 0;
    }

    /**
     * 测试API：试卷切题
     */
    public function actionTestCut()
    {
        $post = Yii::$app->request->post();
        $image = $post['image'] ?? '';
        
        if (empty($image)) {
            return ResultHelper::json(422, '请提供图片');
        }
        
        try {
            $result = EduTutorService::cutQuestions($image, true, true);
            return ResultHelper::json(200, '试卷切题完成', $result);
        } catch (\Exception $e) {
            return ResultHelper::json(500, '试卷切题失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 测试API：作业批改
     */
    public function actionTestCorrect()
    {
        $post = Yii::$app->request->post();
        $image = $post['image'] ?? '';
        $subject = $post['subject'] ?? 'math';
        
        if (empty($image)) {
            return ResultHelper::json(422, '请提供图片');
        }
        
        try {
            $result = EduTutorService::correctHomework($image, $subject);
            return ResultHelper::json(200, '作业批改完成', $result);
        } catch (\Exception $e) {
            return ResultHelper::json(500, '作业批改失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 测试API：文档分析
     */
    public function actionTestDoc()
    {
        $post = Yii::$app->request->post();
        $image = $post['image'] ?? '';
        
        if (empty($image)) {
            return ResultHelper::json(422, '请提供图片');
        }
        
        try {
            $result = EduTutorService::docAnalysis($image);
            return ResultHelper::json(200, '文档分析完成', $result);
        } catch (\Exception $e) {
            return ResultHelper::json(500, '文档分析失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 测试API：综合分析
     */
    public function actionTestAnalyze()
    {
        $post = Yii::$app->request->post();
        $image = $post['image'] ?? '';
        $subject = $post['subject'] ?? 'math';
        $gradeLevel = intval($post['grade_level'] ?? 7);
        
        if (empty($image)) {
            return ResultHelper::json(422, '请提供图片');
        }
        
        try {
            $result = EduTutorService::analyzeHomework($image, $subject, $gradeLevel);
            return ResultHelper::json(200, '综合分析完成', $result);
        } catch (\Exception $e) {
            return ResultHelper::json(500, '综合分析失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 测试API：千帆大模型（仅分析错题）
     * 
     * 使用 QianfanServiceV2 独立服务层
     */
    public function actionTestQianfan()
    {
        $post = Yii::$app->request->post();
        $image = $post['image'] ?? '';
        $subject = $post['subject'] ?? 'math';
        $gradeLevel = intval($post['grade_level'] ?? 7);
        
        // 检查配置
        if (!QianfanServiceV2::isConfigured()) {
            return ResultHelper::json(500, '千帆 API 未配置，请检查数据库配置');
        }
        
        // 测试模式：如果有 test_mode 参数，直接用模拟数据测试千帆
        if (!empty($post['test_mode'])) {
            try {
                // 使用模拟错题数据直接测试千帆
                $mistakes = [
                    [
                        'question' => '1+1=?',
                        'student_answer' => '3',
                        'correct_answer' => '2',
                        'is_correct' => false
                    ],
                    [
                        'question' => '5×6=?',
                        'student_answer' => '28',
                        'correct_answer' => '30',
                        'is_correct' => false
                    ]
                ];
                
                // 使用 QianfanServiceV2 独立服务层
                $qianfanResult = QianfanServiceV2::analyzeMistakes($mistakes, $subject, $gradeLevel);
                
                return ResultHelper::json(200, '千帆分析完成', [
                    'total_questions' => 2,
                    'mistakes' => $mistakes,
                    'qianfan_analysis' => $qianfanResult,
                    'qianfan_success' => !empty($qianfanResult['success']),
                    'service' => 'QianfanServiceV2',
                    'test_mode' => true,
                ]);
            } catch (\Exception $e) {
                return ResultHelper::json(500, '千帆分析失败: ' . $e->getMessage());
            }
        }
        
        if (empty($image)) {
            return ResultHelper::json(422, '请提供图片');
        }
        
        // 如果是 URL，下载到临时文件
        $localImagePath = $image;
        if (strpos($image, 'http://') === 0 || strpos($image, 'https://') === 0) {
            $localImagePath = self::downloadImageToTemp($image);
            if (!$localImagePath) {
                return ResultHelper::json(500, '图片下载失败: ' . $image);
            }
        }
        
        try {
            // 先获取批改结果，优先使用 EduTutorService，失败则使用 BaiduCorrectionService
            $correctResult = null;
            $correctionService = '';
            
            try {
                $correctResult = EduTutorService::correctHomework($image, $subject, $gradeLevel);
                $correctionService = 'EduTutorService';
            } catch (\Exception $e) {
                // EduTutorService 失败，尝试使用 BaiduCorrectionService
                if (BaiduCorrectionService::isConfigured()) {
                    $correctResult = BaiduCorrectionService::correct($localImagePath);
                    $correctionService = 'BaiduCorrectionService';
                } else {
                    throw new Exception('EduTutorService 和 BaiduCorrectionService 均不可用: ' . $e->getMessage());
                }
            }
            
            // 提取错题（兼容多种字段名）
            $questions = $correctResult['questions'] ?? $correctResult['details'] ?? [];
            $mistakes = [];
            foreach ($questions as $q) {
                // 兼容 is_correct（EduTutorService）和 correct（BaiduCorrectionService）
                $isCorrect = $q['is_correct'] ?? $q['correct'] ?? null;
                if ($isCorrect === false || $isCorrect === 0) {
                    $mistakes[] = $q;
                }
            }
            
            // 如果有错题，用 QianfanServiceV2 生成解题思路
            $qianfanResult = null;
            if (!empty($mistakes)) {
                // 使用 QianfanServiceV2 独立服务层
                $qianfanResult = QianfanServiceV2::analyzeMistakes($mistakes, $subject, $gradeLevel);
            }
            
            return ResultHelper::json(200, '千帆分析完成', [
                'total_questions' => count($questions),
                'mistakes' => $mistakes,
                'qianfan_analysis' => $qianfanResult,
                'qianfan_success' => !empty($qianfanResult['success']),
                'service' => 'QianfanServiceV2',
                'correction_service' => $correctionService,
            ]);
        } catch (\Exception $e) {
            return ResultHelper::json(500, '千帆分析失败: ' . $e->getMessage());
        }
    }

    /**
     * 测试API：千帆大模型 V2（使用独立服务层）
     *
     * 使用 QianfanServiceV2 独立服务层进行测试
     * @deprecated 请使用 actionTestQianfan()，已统一使用 QianfanServiceV2
     */
    public function actionTestQianfanV2()
    {
        $post = Yii::$app->request->post();
        $subject = $post['subject'] ?? 'math';
        $gradeLevel = intval($post['grade_level'] ?? 7);

        // 检查配置
        if (!QianfanServiceV2::isConfigured()) {
            return ResultHelper::json(500, '千帆 API 未配置，请检查数据库配置');
        }

        // 获取配置信息（不包含敏感内容）
        $config = QianfanServiceV2::getConfig();

        try {
            // 使用模拟错题数据测试
            $mistakes = [
                [
                    'question' => '1+1=?',
                    'student_answer' => '3',
                    'correct_answer' => '2',
                    'is_correct' => false
                ],
                [
                    'question' => '5×6=?',
                    'student_answer' => '28',
                    'correct_answer' => '30',
                    'is_correct' => false
                ]
            ];

            $result = QianfanServiceV2::analyzeMistakes($mistakes, $subject, $gradeLevel);

            return ResultHelper::json(200, '千帆 V2 测试完成', [
                'config' => [
                    'model' => $config['model'] ?? 'ernie-4.0-8k-latest',
                    'has_api_key' => !empty($config['api_key']),
                ],
                'result' => $result,
                'test_mode' => true,
            ]);
        } catch (\Exception $e) {
            return ResultHelper::json(500, '千帆 V2 测试失败: ' . $e->getMessage());
        }
    }

    /**
     * 测试API：千帆大模型配置检查
     *
     * 检查千帆 API 配置是否正确
     */
    public function actionTestQianfanConfig()
    {
        $config = QianfanServiceV2::getConfig();

        return ResultHelper::json(200, '千帆配置状态', [
            'is_configured' => QianfanServiceV2::isConfigured(),
            'config' => [
                'model' => $config['model'] ?? 'ernie-4.0-8k-latest',
                'api_key_length' => isset($config['api_key']) ? strlen($config['api_key']) : 0,
                'api_key_prefix' => isset($config['api_key']) ? substr($config['api_key'], 0, 20) : '',
            ],
            'test_result' => QianfanServiceV2::test(),
        ]);
    }

    /**
     * 测试API：百度独立批改服务（BaiduCorrectionService）
     * 
     * 使用独立的 BaiduCorrectionService 进行批改，直接调用百度 correct_edu API
     * 同时调用文档解析获取完整题目结构
     */
    public function actionTestBaiduCorrect()
    {
        $post = Yii::$app->request->post();
        $image = $post['image'] ?? '';
        $includeDocParse = isset($post['include_doc_parse']) ? (bool)$post['include_doc_parse'] : true;
        
        if (empty($image)) {
            return ResultHelper::json(422, '请提供图片');
        }
        
        try {
            // 检查服务是否配置
            if (!BaiduCorrectionService::isConfigured()) {
                return ResultHelper::json(500, '百度批改服务未配置，请检查百度 API 凭证');
            }
            
            // 如果是 URL，下载到临时文件
            $tempFile = null;
            if (strpos($image, 'http') === 0) {
                $tempFile = tempnam(sys_get_temp_dir(), 'baidu_') . '.jpg';
                file_put_contents($tempFile, file_get_contents($image));
                $imagePath = $tempFile;
            } elseif (strpos($image, 'data:') === 0) {
                // Base64 格式
                if (preg_match('/^data:image\/\w+;base64,(.+)$/', $image, $matches)) {
                    $tempFile = tempnam(sys_get_temp_dir(), 'baidu_') . '.jpg';
                    file_put_contents($tempFile, base64_decode($matches[1]));
                    $imagePath = $tempFile;
                } else {
                    return ResultHelper::json(422, '图片格式不正确');
                }
            } else {
                // 假设是本地路径或完整 URL
                $imagePath = $image;
            }
            
            if (!file_exists($imagePath)) {
                return ResultHelper::json(422, '图片文件不存在: ' . $imagePath);
            }
            
            // 1. 调用文档解析获取题目结构
            $docParseResult = null;
            if ($includeDocParse) {
                try {
                    $paddleService = new PaddleVLService();
                    $docParseResult = $paddleService->analyze($imagePath);
                } catch (\Exception $e) {
                    Yii::warning('文档解析失败，继续使用批改结果: ' . $e->getMessage(), 'tutor');
                }
            }
            
            // 2. 调用独立的 BaiduCorrectionService
            $startTime = microtime(true);
            $correctionResult = BaiduCorrectionService::correct($imagePath);
            $elapsed = round(microtime(true) - $startTime, 2);
            
            // 3. 融合数据：整合文档解析和批改结果
            $fusedResult = $this->fuseCorrectionWithDocParse($correctionResult, $docParseResult);
            
            // 清理临时文件
            if ($tempFile && file_exists($tempFile)) {
                @unlink($tempFile);
            }
            
            return ResultHelper::json(200, '百度独立批改完成', [
                'elapsed' => $elapsed . 's',
                'service' => 'BaiduCorrectionService',
                'api' => 'correct_edu',
                'result' => $fusedResult,
            ]);
            
        } catch (\Exception $e) {
            Yii::error('百度独立批改测试失败: ' . $e->getMessage(), 'tutor');
            return ResultHelper::json(500, '百度独立批改失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 融合批改结果和文档解析结果
     * 
     * 严格按"百度API试卷分析融合方案"文档实现：
     * 1. 以批改的slot为基准单元
     * 2. 题干原文从文档解析Markdown获取（最优来源）
     * 3. 学生答案：批改reason > 文档解析括号 > 切题handwriting
     * 4. 正确答案：文档解析括号 > 批改reason推理
     * 5. 分值：从文档解析提取"每空X分,共Y分"规则
     * 
     * @param array $correctionResult 批改结果
     * @param array|null $docParseResult 文档解析结果
     * @return array 融合后的标准化结果
     */
    private function fuseCorrectionWithDocParse($correctionResult, $docParseResult)
    {
        // ========== 第一阶段：提取各API数据 ==========
        
        $markdownContent = '';
        $markdownData = [
            'questions' => [],
            'sections' => [],
            'score_rule' => [],
        ];
        $paperInfo = [
            'title' => '',
            'subject' => '',
            'grade' => '',
            'total_score' => 0,
            'bonus_score' => 0,
            'time_limit' => '',
        ];
        $scoringRules = [];  // 分值规则
        
        // 【关键】从文档解析下载并解析Markdown
        if ($docParseResult && isset($docParseResult['success']) && $docParseResult['success']) {
            $markdownUrl = $docParseResult['markdown_url'] ?? null;
            if ($markdownUrl) {
                try {
                    $paddleService = new PaddleVLService();
                    
                    // 1. 下载Markdown内容
                    $mdResult = $paddleService->downloadMarkdown($markdownUrl);
                    if ($mdResult['success'] && !empty($mdResult['content'])) {
                        $markdownContent = $mdResult['content'];
                        
                        // 2. 提取试卷信息（paper_info + scoring_rules）
                        $paperInfoData = $paddleService->extractPaperInfo($markdownContent);
                        $paperInfo = array_merge($paperInfo, $paperInfoData['paper_info']);
                        $scoringRules = $paperInfoData['scoring_rules'];
                        
                        // 3. 提取题目结构
                        $markdownData = $paddleService->parseMarkdownQuestions($markdownContent);
                        
                        Yii::info("融合方案：从Markdown提取到 " . count($markdownData['questions']) . " 道题目", 'tutor');
                    }
                } catch (\Exception $e) {
                    Yii::warning('Markdown解析失败: ' . $e->getMessage(), 'tutor');
                }
            }
            
        }
        
        $markdownQuestions = $markdownData['questions'] ?? [];
        
        // ========== 第二阶段：按方案要求的融合策略构建最终JSON ==========
        
        $mergedSlots = [];  // 所有槽位（扁平结构，用于统计）
        $questions = [];    // 最终题目结构（嵌套结构）
        $slotGroups = [];  // 按大题分组
        
        // ---- Step 1: 以批改的slot为基准骨架 ----
        $correctionSlots = $correctionResult['questions'] ?? [];
        
        foreach ($correctionSlots as $slotIndex => $slot) {
            $questionId = $slot['question_id'] ?? '';
            // question_id 格式如 "xxx_01"、"xxx_02"，取最后一个数字作为大题号
            $qNum = 1;
            if (preg_match('/_(\d+)$/', $questionId, $m)) {
                $qNum = intval($m[1]);
            }
            
            if (!isset($slotGroups[$qNum])) {
                $slotGroups[$qNum] = [];
            }
            $slotGroups[$qNum][] = [
                'slot_index' => count($slotGroups[$qNum]),
                'raw_slot' => $slot,
            ];
        }
        
        // ---- Step 2: 从Markdown匹配每道大题的题干 ----
        $defaultScorePerSlot = 2;  // 默认每空2分
        foreach ($scoringRules as $rule) {
            if (isset($rule['score_per_slot'])) {
                $defaultScorePerSlot = $rule['score_per_slot'];
                break;
            }
        }
        
        // ---- Step 3: 构建最终结构 ----
        foreach ($slotGroups as $qNum => $slots) {
            // 从Markdown匹配题干
            $stem = '';
            $stemLatex = '';
            $section = '';
            
            foreach ($markdownQuestions as $mdQ) {
                if (($mdQ['num'] ?? 0) === $qNum) {
                    $stem = $mdQ['stem'] ?? '';
                    $stemLatex = $mdQ['full_stem'] ?? $stem;
                    $section = $mdQ['section'] ?? '';
                    break;
                }
            }
            
            // 清理LaTeX公式（保留可读格式）
            $stem = preg_replace('/\$\$([^\$]+)\$\$/', '$1', $stem);
            $stemLatex = preg_replace('/\$([^\$]+)\$/', '$1', $stemLatex);
            
            $questionSlots = [];
            $earnedScore = 0;
            
            foreach ($slots as $slotInfo) {
                $slot = $slotInfo['raw_slot'];
                $slotIdx = $slotInfo['slot_index'];
                $reason = $slot['reason'] ?? '';
                $location = $slot['location'] ?? [];
                $handwritingArea = $slot['handwriting_area'] ?? [];
                
                // ===== 学生答案提取 =====
                // 注意：题干括号是空的，不能作为学生答案来源！
                // 优先级：1.批改reason提取  2.切题handwriting
                $studentAnswer = '';
                $studentAnswerSource = '';
                
                // 【第一优先级】从智能作业批改的reason中正则提取
                if (!empty($reason)) {
                    $patterns = [
                        '/用户(?:作答|填写)为["""]?(\S+?)["""]?[，,。]/u',
                        '/识别作答为(\S+?)[，,。]/u',
                        '/作答内容为(.+?)[，,。]/u',
                        '/疑似为(\S+?)[，,。]/u',
                    ];
                    foreach ($patterns as $pattern) {
                        if (preg_match($pattern, $reason, $m)) {
                            $studentAnswer = trim($m[1]);
                            $studentAnswerSource = 'correct_edu_reason';
                            break;
                        }
                    }
                }
                
                // 【第二优先级】从切题handwriting words提取
                // 注意：这通常是OCR质量较差的来源，仅作为备选
                if (empty($studentAnswer) && !empty($slot['handwriting_words'])) {
                    $words = $slot['handwriting_words'];
                    if (is_array($words) && isset($words[$slotIdx])) {
                        $studentAnswer = trim($words[$slotIdx]);
                        $studentAnswerSource = 'paper_cut_handwriting';
                    }
                }
                
                // ===== 正确答案提取 =====
                // 优先级：1.reason推理提取  2.文档解析括号（很少有）
                $correctAnswer = '';
                $correctAnswerSource = '';
                
                // 【第一优先级】从批改reason推理提取
                // 模式包括：直接给出正确答案、计算结果推理
                if (!empty($reason)) {
                    $patterns = [
                        '/正确结果为(\S+?)[，,。]/u',
                        '/正确结果应为(\S+?)[，,。]/u',
                        '/答案是(\S+?)[，,。]/u',
                        '/商为(\d+)/u',
                        '/商是(\d+)/u',
                        '/积为(\d+)/u',
                        '/差为(\d+)/u',
                        '/和为(\d+)/u',
                        '/是(\d+)位数/u',  // 如"是三位数" → 提取3
                        '/末尾有(\d+)个0/u', // 如"末尾有3个0" → 提取3
                        '/填[入对]?([><=])/u',  // 比较符号
                    ];
                    foreach ($patterns as $pattern) {
                        if (preg_match($pattern, $reason, $m)) {
                            $correctAnswer = trim($m[1]);
                            $correctAnswerSource = 'correct_edu_reason';
                            break;
                        }
                    }
                }
                
                // 【第二优先级】从Markdown的括号内提取（如有）
                // 仅当reason无法提取时尝试，且只匹配非空数值
                if (empty($correctAnswer) && !empty($stem)) {
                    // 匹配行尾的填充括号，如 "(578)" 或 "(3)"
                    if (preg_match('/\(([\d\><=\s]+)\)\s*$/', trim($stem), $m)) {
                        $candidate = trim($m[1]);
                        // 只接受有内容的数值或符号
                        if (preg_match('/^[\d\><=]+$/', $candidate) && !empty($candidate)) {
                            $correctAnswer = $candidate;
                            $correctAnswerSource = 'doc_parse_bracket';
                        }
                    }
                }
                
                // ===== 对错判断 =====
                $isCorrect = ($slot['correct_result'] ?? 0) === 1;
                $correctResult = intval($slot['correct_result'] ?? 0);
                
                // ===== 错误类型分析 =====
                $errorType = '';
                if (!$isCorrect && !empty($reason)) {
                    if (preg_match('/未按照要求/u', $reason)) {
                        $errorType = '答非所问';
                    } elseif (preg_match('/计算错误/u', $reason)) {
                        $errorType = '计算错误';
                    } elseif (preg_match('/涂改/u', $reason)) {
                        $errorType = '涂改答案';
                    }
                }
                
                // ===== 分值 =====
                $score = $defaultScorePerSlot;
                if ($isCorrect) {
                    $earnedScore += $score;
                }
                
                // ===== 构建slot数据 ====
                $questionSlots[] = [
                    'slot_index' => $slotIdx,
                    'sub_stem' => '',
                    'student_answer' => $studentAnswer,
                    'student_answer_source' => $studentAnswerSource,
                    'correct_answer' => $correctAnswer,
                    'correct_answer_source' => $correctAnswerSource,
                    'is_correct' => $isCorrect,
                    'correct_result' => $correctResult,
                    'error_type' => $errorType,
                    'reason' => $reason,
                    'solution' => '',
                    'score' => $score,
                    'earned' => $isCorrect ? $score : 0,
                    'handwriting_area' => !empty($handwritingArea) ? [
                        'x' => $handwritingArea['left'] ?? $handwritingArea['x'] ?? 0,
                        'y' => $handwritingArea['top'] ?? $handwritingArea['y'] ?? 0,
                        'width' => $handwritingArea['width'] ?? 100,
                        'height' => $handwritingArea['height'] ?? 50,
                    ] : [
                        'x' => $location['left'] ?? 0,
                        'y' => $location['top'] ?? 0,
                        'width' => $location['width'] ?? 100,
                        'height' => $location['height'] ?? 50,
                    ],
                ];
                
                // 收集到扁平slots数组（用于统计）
                $mergedSlots[] = [
                    'question_num' => count($questions) + 1,
                    'slot_index' => $slotIdx,
                    'student_answer' => $studentAnswer,
                    'correct_answer' => $correctAnswer,
                    'is_correct' => $isCorrect,
                ];
            }
            
            // 构建questions数组（嵌套结构）
            $questions[] = [
                'question_num' => count($questions) + 1,
                'type' => '填空题',
                'stem' => $stem,
                'stem_latex' => $stemLatex,
                'section' => $section,
                'score' => count($questionSlots) * $defaultScorePerSlot,
                'slots' => $questionSlots,
                'earned_score' => $earnedScore,
            ];
        }
        
        // ========== 第三阶段：计算统计信息 ==========
        
        $totalSlots = count($mergedSlots);
        $correctSlots = count(array_filter($mergedSlots, fn($s) => $s['is_correct']));
        $wrongSlots = $totalSlots - $correctSlots - count(array_filter($mergedSlots, fn($s) => ($s['is_correct'] ?? true) === null));
        $totalScore = count($mergedSlots) * $defaultScorePerSlot;
        $earnedScoreTotal = count(array_filter($mergedSlots, fn($s) => $s['is_correct'])) * $defaultScorePerSlot;
        $accuracy = $totalSlots > 0 ? round($earnedScoreTotal / $totalScore * 100, 1) : 0;
        
        // ========== 第四阶段：构建最终输出结构 ==========
        
        $fusedResult = [
            'success' => true,
            'paper_info' => $paperInfo,
            'scoring_rules' => $scoringRules,
            'summary' => [
                'total_slots' => $totalSlots,
                'correct' => $correctSlots,
                'wrong' => $wrongSlots,
                'accuracy' => $accuracy . '%',
                'earned_score' => $earnedScoreTotal,
                'total_score' => $totalScore,
                'section_score' => $scoringRules['section_1']['section_total'] ?? $totalScore,
            ],
            'questions' => $questions,
            '_debug' => [
                'markdown_questions_count' => count($markdownQuestions),
                'slot_groups_count' => count($slotGroups),
                'default_score_per_slot' => $defaultScorePerSlot,
                'slot_details' => array_map(function($s) {
                    return [
                        'q_num' => $s['question_num'],
                        'slot_idx' => $s['slot_index'],
                        'sa_source' => $s['student_answer_source'],
                        'ca_source' => $s['correct_answer_source'],
                        'is_correct' => $s['is_correct'],
                    ];
                }, $mergedSlots),
                'source_stats' => [
                    'sa_from_reason' => count(array_filter($mergedSlots, fn($s) => $s['student_answer_source'] === 'correct_edu_reason')),
                    'sa_from_cut' => count(array_filter($mergedSlots, fn($s) => $s['student_answer_source'] === 'paper_cut_handwriting')),
                    'ca_from_reason' => count(array_filter($mergedSlots, fn($s) => $s['correct_answer_source'] === 'correct_edu_reason')),
                    'ca_from_bracket' => count(array_filter($mergedSlots, fn($s) => $s['correct_answer_source'] === 'doc_parse_bracket')),
                    'ca_empty' => count(array_filter($mergedSlots, fn($s) => empty($s['correct_answer']))),
                    'sa_empty' => count(array_filter($mergedSlots, fn($s) => empty($s['student_answer']))),
                ],
            ],
        ];
        
        return $fusedResult;
    }

    /**
            $type = $layout['type'];
            $text = $layout['text'];
            $position = $layout['position'];
            $y = $layout['y'];
            $x = $layout['x'];

            // 策略1：从 display_formula 提取（如 $$ 260\times3=780 $$）
            if ($type === 'display_formula') {
                if (preg_match('/\$\$\s*([^\$]+)\s*\$\$/', $text, $matches)) {
                    $formula = $matches[1];
                    // 清理 LaTeX 命令
                    $formula = preg_replace('/\\\\+/', '', $formula);
                    $formula = trim($formula);

                    // 标准化运算符号
                    $formula = str_replace(['×', '÷'], ['×', '÷'], $formula);

                    if (!empty($formula) && !in_array($formula, $formulaTexts)) {
                        $formulas[] = [
                            'formula' => $formula,
                            'position' => $position,
                            'y' => $y,
                            'x' => $x,
                            'source' => 'display_formula',
                        ];
                        $formulaTexts[] = $formula;
                    }
                }
            }

            // 策略2：从 text 布局提取纯算式（如 "260×3=780"）
            if ($type === 'text') {
                // 跳过太短或太长的文本
                if (mb_strlen($text) < 5 || mb_strlen($text) > 100) {
                    continue;
                }

                // 检测是否包含完整算式模式：数字 运算符 数字 [= 结果]
                // 例如: 260×3=780, 395×2=790, 105×6=630
                if (preg_match('/^\s*[\d\.\,]+[\s×x÷*\/\-\+]+[\d\.\,]+(?:[\s=]+[\d\.\,]+)?\s*$/', $text)) {
                    // 提取算式部分并标准化
                    if (preg_match('/(\d+[\s×x÷\-\+]+[\d\.\,]+(?:[\s×x÷\-\+]+[\d\.\,]+)*)/u', $text, $matches)) {
                        $formula = preg_replace('/\s+/', '', $matches[1]);
                        // 标准化 x 为 ×
                        $formula = str_replace(['x', 'X'], '×', $formula);
                        $formula = str_replace(['/', '÷'], '÷', $formula);

                        // 去重
                        if (!empty($formula) && !in_array($formula, $formulaTexts)) {
                            $formulas[] = [
                                'formula' => $formula,
                                'position' => $position,
                                'y' => $y,
                                'x' => $x,
                                'source' => 'text_calc',
                            ];
                            $formulaTexts[] = $formula;
                        }
                    }
                }
            }
        }

        // 将文档解析信息添加到批改结果中
        $correctionResult['doc_parse'] = [
            'success' => true,
            'formulas' => $formulas,
            'print_lines' => $printLines,
            'question_blocks' => $questionBlocks,
            'markdown_questions' => $markdownQuestions, // Markdown中提取的题目（最优题干来源）
            'raw' => $docParseResult,
        ];

        // 标准化处理每个批改题目
        if (isset($correctionResult['questions']) && is_array($correctionResult['questions'])) {
            foreach ($correctionResult['questions'] as $idx => &$question) {
                $reason = $question['reason'] ?? '';
                $slot = $question['slot'] ?? [];
                $location = $question['location'] ?? [];
                $handwritingArea = $question['handwriting_area'] ?? [];

                // ===== 1. 提取/匹配题干 =====
                $questionText = '';

                // 【最优策略0】从 Markdown 题目列表匹配（文档解析的 Markdown 是最优题干来源）
                // 根据方案文档：题干原文应从"文档解析"获取
                if (!empty($markdownQuestions)) {
                    // 获取当前 slot 的题号（从 question_id 推断）
                    $questionId = $question['question_id'] ?? '';
                    // question_id 格式如 "xxx_01"、"xxx_02"，取最后一个数字作为题号
                    $slotNum = 0;
                    if (preg_match('/_(\d+)$/', $questionId, $m)) {
                        $slotNum = intval($m[1]);
                    }
                    
                    // 遍历 Markdown 中的题目，找匹配题号
                    foreach ($markdownQuestions as $mdQ) {
                        $mdNum = $mdQ['num'] ?? 0;
                        // 匹配题号（考虑 slot 可能对应同一大题下的多个空）
                        if ($mdNum === $slotNum || $mdNum === $idx + 1) {
                            $questionText = $mdQ['stem'] ?? $mdQ['full_stem'] ?? '';
                            // 清理 LaTeX 公式（保留可读格式）
                            $questionText = preg_replace('/\$\$([^\$]+)\$\$/', '$1', $questionText);
                            $questionText = preg_replace('/\$([^\$]+)\$/', '$1', $questionText);
                            break;
                        }
                    }
                }

                // 策略1: 从 slot 的 question 字段获取（备选）
                if (empty($questionText) && !empty($slot[0]['question'])) {
                    $questionText = $slot[0]['question'];
                }

                // 策略2: 从 reason 中提取算式（备选）
                if (empty($questionText) && !empty($reason)) {
                    $calcPatterns = [
                        '/除法算式(\d+[÷×x\*]\d+[=\-]\d+)中/u',
                        '/算式(\d+[÷×x\*]\d+[=\-]\d+)/u',
                        '/(\d+[÷×x\*]\d+(?:[=\-]\d+)?)/u',
                    ];
                    foreach ($calcPatterns as $pattern) {
                        if (preg_match($pattern, $reason, $matches)) {
                            $questionText = $matches[1];
                            break;
                        }
                    }
                }

                // 策略3: 从公式列表匹配（Y坐标相近的公式作为题干）（备选）
                if (empty($questionText) && !empty($formulas)) {
                    $slotY = $location['top'] ?? $handwritingArea['top'] ?? 0;
                    foreach ($formulas as $f) {
                        if (abs(($f['y'] ?? 0) - $slotY) < 100) {
                            $questionText = $f['formula'];
                            break;
                        }
                    }
                }

                // 策略4: 从题目块匹配应用题题干（Y坐标在题目描述行下方最近的算式行之前的内容）（备选）
                if (empty($questionText) && !empty($questionBlocks)) {
                    $slotY = $location['top'] ?? $handwritingArea['top'] ?? 0;

                    // 找到最近的上方题目块
                    $nearestBlock = null;
                    foreach ($questionBlocks as $block) {
                        if (($block['y'] ?? 0) < $slotY) {
                            if ($nearestBlock === null || ($block['y'] ?? 0) > ($nearestBlock['y'] ?? 0)) {
                                $nearestBlock = $block;
                            }
                        }
                    }

                    if ($nearestBlock) {
                        // 题目块文本作为题干（去掉分值部分）
                        $blockText = $nearestBlock['text'];
                        // 去掉分值部分，如 "(8 分)" -> ""
                        $blockText = preg_replace('/[（(]\d+分[)）]/', '', $blockText);
                        $blockText = trim($blockText);
                        $questionText = $blockText;
                    }
                }

                // 策略5: 收集当前slot位置上方最近的印刷体文本行作为上下文（备选）
                if (empty($questionText) && !empty($printLines)) {
                    $slotY = $location['top'] ?? $handwritingArea['top'] ?? 0;
                    $contextLines = [];
                    foreach ($printLines as $line) {
                        // 只取slot位置上方的文本
                        if (($line['y'] ?? 0) < $slotY && ($slotY - ($line['y'] ?? 0)) < 150) {
                            $contextLines[] = $line;
                        }
                    }
                    // 取最近的上下文
                    if (!empty($contextLines)) {
                        usort($contextLines, function($a, $b) {
                            return ($b['y'] ?? 0) - ($a['y'] ?? 0);
                        });
                        // 组合上下文作为题干
                        $questionText = implode(' ', array_column(array_slice($contextLines, 0, 3), 'text'));
                    }
                }

                $question['question'] = $questionText;
                $question['formula'] = $questionText; // 保持向后兼容

                // ===== 更新题目块索引（标记已使用的题目块）=====
                if (!empty($questionText) && !empty($questionBlocks)) {
                    $slotY = $location['top'] ?? $handwritingArea['top'] ?? 0;
                    foreach ($questionBlocks as $blockIdx => $block) {
                        if (($block['y'] ?? 0) < $slotY && ($slotY - ($block['y'] ?? 0)) < 150) {
                            if (!isset($questionBlocks[$blockIdx]['used'])) {
                                $questionBlocks[$blockIdx]['used'] = true;
                                $questionBlocks[$blockIdx]['matched_slot'] = $idx;
                            }
                        }
                    }
                }

                // ===== 2. 提取学生答案 =====
                $studentAnswer = $slot[0]['answer_text'] ?? $slot[0]['answer'] ?? '';
                $studentAnswer = trim($studentAnswer);

                // 从 reason 提取学生答案
                if (empty($studentAnswer) && !empty($reason)) {
                    $patterns = [
                        '/作答为([^，。；;，一致\d]+)/u',
                        '/用户作答为([^，。；;，一致\d]+)/u',
                        '/用户填写([^，。；;，一致\d]+)/u',
                        '/用户选([A-Za-z\d])/u',
                        '/商为(\d+)/u',
                        '/被除数为(\d+)/u',
                        '/除数为(\d+)/u',
                        '/结果为(\d+)/u',
                    ];
                    foreach ($patterns as $pattern) {
                        if (preg_match($pattern, $reason, $matches)) {
                            $studentAnswer = trim($matches[1]);
                            break;
                        }
                    }
                }

                // 过滤无效答案
                if (in_array($studentAnswer, $invalidAnswers)) {
                    $studentAnswer = '';
                }
                // 过滤太短或太长的答案
                if (mb_strlen($studentAnswer) > 50) {
                    $studentAnswer = '';
                }

                $question['student_answer'] = $studentAnswer;
                $question['student_answer_is_handwriting'] = !empty($handwritingArea); // 有手写区域坐标说明是手写

                // ===== 3. 提取正确答案 =====
                $correctAnswer = $slot[0]['correct_text'] ?? '';

                // 从 reason 提取正确答案
                if (empty($correctAnswer) && !empty($reason)) {
                    $patterns = [
                        '/正确(?:答案|结果)(?:为|:|：|\s*)([^\s，。；;，一致]+?)(?:，|。|$)/u',
                        '/正确结果为(\d+)/u',
                        '/商应为(\d+)/u',
                        '/结果应为(\d+)/u',
                    ];
                    foreach ($patterns as $pattern) {
                        if (preg_match($pattern, $reason, $matches)) {
                            $extracted = trim($matches[1]);
                            // 过滤无效答案
                            if (!in_array($extracted, $invalidAnswers) && mb_strlen($extracted) <= 20) {
                                $correctAnswer = $extracted;
                                break;
                            }
                        }
                    }
                }

                // 从公式中提取正确答案
                if (empty($correctAnswer) && !empty($questionText)) {
                    if (preg_match('/[=＝]\s*(\d+)\s*$/', $questionText, $matches)) {
                        $correctAnswer = $matches[1];
                    }
                }

                $question['correct_answer'] = $correctAnswer;

                // ===== 4. 提取分值 =====
                // 尝试从 reason 中提取分值，如"（5分）"
                $score = 5; // 默认每题5分
                if (preg_match('/[（(](\d+)分[)）]/u', $reason, $matches)) {
                    $score = intval($matches[1]);
                }
                $question['score'] = $score;

                // ===== 5. 手写区域坐标（用于截图） =====
                if (!empty($handwritingArea)) {
                    $question['handwriting_area'] = [
                        'x' => $handwritingArea['left'] ?? $handwritingArea['x'] ?? 0,
                        'y' => $handwritingArea['top'] ?? $handwritingArea['y'] ?? 0,
                        'width' => $handwritingArea['width'] ?? 100,
                        'height' => $handwritingArea['height'] ?? 50,
                    ];
                } else {
                    // 从 location 构建手写区域
                    $question['handwriting_area'] = [
                        'x' => $location['left'] ?? 0,
                        'y' => $location['top'] ?? 0,
                        'width' => $location['width'] ?? 100,
                        'height' => $location['height'] ?? 50,
                    ];
                }

                // ===== 6. 添加 slot_id =====
                $question['slot_id'] = $idx + 1;
            }
        }

        // ===== 7. 去重处理：过滤重复的题目 =====
        if (isset($correctionResult['questions']) && is_array($correctionResult['questions'])) {
            $seenQuestions = []; // 已见过的题干
            $uniqueQuestions = [];
            $duplicateCount = 0;

            foreach ($correctionResult['questions'] as $question) {
                $qText = $question['question'] ?? '';
                $qKey = '';

                // 生成去重键：标准化题干文本
                if (!empty($qText)) {
                    // 提取算式核心部分（去掉结果）
                    $coreText = preg_replace('/[=＝]\d+\s*$/', '', $qText);
                    $coreText = trim($coreText);
                    $qKey = preg_replace('/\s+/', '', $coreText); // 去除空格
                }

                // 如果没有题干，使用 slot_id 作为键（不同slot即使题干相同也保留）
                if (empty($qKey)) {
                    $qKey = 'slot_' . ($question['slot_id'] ?? $question['slot']['slot_id'] ?? uniqid());
                }

                // 检查是否重复（相同算式且相同批改结果的题目）
                if (!isset($seenQuestions[$qKey])) {
                    $seenQuestions[$qKey] = [
                        'correct_result' => $question['correct_result'] ?? 0,
                    ];
                    $uniqueQuestions[] = $question;
                } else {
                    // 相同算式但不同批改结果的题目，保留（可能一个是计算过程，一个是最终结果）
                    $prevResult = $seenQuestions[$qKey]['correct_result'];
                    $currResult = $question['correct_result'] ?? 0;

                    // 如果批改结果不同，保留当前题目
                    if ($prevResult !== $currResult) {
                        $uniqueQuestions[] = $question;
                    } else {
                        // 完全相同的题目，跳过
                        $duplicateCount++;
                    }
                }
            }

            // 如果有去重，更新 questions 列表并重新编号
            if ($duplicateCount > 0) {
                $correctionResult['questions'] = $uniqueQuestions;
                // 重新编号
                foreach ($correctionResult['questions'] as $newIdx => &$q) {
                    $q['slot_id'] = $newIdx + 1;
                }
                $correctionResult['duplicate_count'] = $duplicateCount;
                Yii::info("去重处理：过滤了 {$duplicateCount} 个重复题目，保留 " . count($uniqueQuestions) . " 个", 'tutor');
            }
        }

        // 计算统计信息
        if (isset($correctionResult['questions']) && is_array($correctionResult['questions'])) {
            $questions = $correctionResult['questions'];
            $total = count($questions);
            $correct = 0;
            $wrong = 0;
            $unanswered = 0;
            $totalScore = 0;
            $earnedScore = 0;

            foreach ($questions as $q) {
                $resultCode = $q['correct_result'] ?? 0;
                $score = intval($q['score'] ?? 5);

                $totalScore += $score;

                if ($resultCode === 1) {
                    $correct++;
                    $earnedScore += $score;
                } elseif ($resultCode === 2) {
                    $wrong++;
                } elseif ($resultCode === 3) {
                    $unanswered++;
                }
            }

            $accuracy = $total > 0 ? round(($correct + $unanswered) / $total * 100) : 0;

            $correctionResult['summary'] = [
                'total' => $total,
                'correct' => $correct,
                'wrong' => $wrong,
                'unanswered' => $unanswered,
                'total_score' => $totalScore,
                'earned_score' => $earnedScore,
                'accuracy' => $accuracy,
            ];
        }

        return $correctionResult;
    }

    /**
     * 测试API：获取百度 Token 状态
     */
    public function actionTestToken()
    {
        try {
            if (!BaiduCorrectionService::isConfigured()) {
                return ResultHelper::json(500, '百度批改服务未配置');
            }
            
            $token = BaiduCorrectionService::getAccessToken();
            
            return ResultHelper::json(200, 'Token 获取成功', [
                'token' => substr($token, 0, 20) . '...',
                'length' => strlen($token),
            ]);
        } catch (\Exception $e) {
            return ResultHelper::json(500, 'Token 获取失败: ' . $e->getMessage());
        }
    }

    /**
     * 测试API：清除百度 Token 缓存
     */
    public function actionClearToken()
    {
        try {
            $result = BaiduCorrectionService::clearTokenCache();
            
            return ResultHelper::json(200, $result ? 'Token 缓存已清除' : '清除失败（可能没有缓存）');
        } catch (\Exception $e) {
            return ResultHelper::json(500, '清除失败: ' . $e->getMessage());
        }
    }

    /**
     * 测试API：PaddleOCR-VL 文档解析
     * 
     * 支持三种模式：
     * 1. 文件上传 (multipart/form-data, field: image)
     * 2. HTTP URL: {"image": "http://example.com/image.jpg"}
     * 3. data URL: {"image": "data:image/jpeg;base64,..."}
     * 4. 本地文件路径: {"image_path": "/path/to/image.jpg"}
     */
    public function actionTestPaddleVl()
    {
        try {
            $paddleVl = new \addons\TutorPro\common\services\PaddleVLService();
            
            // 检查配置
            if (!$paddleVl->isConfigured()) {
                return ResultHelper::json(500, 'PaddleOCR-VL 服务未配置');
            }
            
            // 获取图片路径/URL
            $imagePath = null;
            $tempFile = null;
            
            // 方式1: 文件上传
            $file = \yii\web\UploadedFile::getInstanceByName('image');
            if ($file) {
                $tempFile = Yii::$app->runtimePath . '/uploads/paddle_vl_' . uniqid() . '.' . $file->extension;
                $dir = dirname($tempFile);
                if (!is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $file->saveAs($tempFile);
                $imagePath = $tempFile;
            }
            
            // 方式2: JSON body 中的 image (HTTP URL 或 data URL)
            if (!$imagePath) {
                $post = Yii::$app->request->bodyParams;
                
                if (!empty($post['image'])) {
                    $imageData = $post['image'];
                    
                    // HTTP/HTTPS URL
                    if (preg_match('/^https?:\/\//i', $imageData)) {
                        $tempFile = Yii::$app->runtimePath . '/uploads/paddle_vl_url_' . uniqid() . '.jpg';
                        $dir = dirname($tempFile);
                        if (!is_dir($dir)) {
                            mkdir($dir, 0755, true);
                        }
                        $content = @file_get_contents($imageData);
                        if ($content === false) {
                            return ResultHelper::json(422, '无法下载图片: ' . $imageData);
                        }
                        file_put_contents($tempFile, $content);
                        $imagePath = $tempFile;
                    }
                    // data:image/...;base64,...
                    elseif (preg_match('/^data:image\/(\w+);base64,(.+)$/', $imageData, $matches)) {
                        $tempFile = Yii::$app->runtimePath . '/uploads/paddle_vl_base64_' . uniqid() . '.' . $matches[1];
                        $dir = dirname($tempFile);
                        if (!is_dir($dir)) {
                            mkdir($dir, 0755, true);
                        }
                        $decoded = base64_decode($matches[2]);
                        if ($decoded === false) {
                            return ResultHelper::json(422, 'Base64 解码失败');
                        }
                        file_put_contents($tempFile, $decoded);
                        $imagePath = $tempFile;
                    }
                    // 纯 base64 字符串
                    elseif (preg_match('/^[A-Za-z0-9+\/=]+$/', $imageData) && strlen($imageData) > 100) {
                        $tempFile = Yii::$app->runtimePath . '/uploads/paddle_vl_raw_' . uniqid() . '.jpg';
                        $dir = dirname($tempFile);
                        if (!is_dir($dir)) {
                            mkdir($dir, 0755, true);
                        }
                        $decoded = base64_decode($imageData);
                        if ($decoded === false) {
                            return ResultHelper::json(422, 'Base64 解码失败');
                        }
                        file_put_contents($tempFile, $decoded);
                        $imagePath = $tempFile;
                    }
                }
                // 方式3: 本地文件路径（向后兼容）
                elseif (!empty($post['image_path'])) {
                    $imagePath = $post['image_path'];
                }
            }
            
            if (!$imagePath || !file_exists($imagePath)) {
                return ResultHelper::json(422, '请上传图片、HTTP URL 或提供有效的本地文件路径');
            }
            
            // 解析文档
            $analyzeChart = !empty($post['analyze_chart']);
            $result = $paddleVl->analyze($imagePath, $analyzeChart);
            
            // 清理临时文件
            if ($tempFile && file_exists($tempFile)) {
                @unlink($tempFile);
            }
            
            if (!$result['success']) {
                return ResultHelper::json(500, 'PaddleOCR-VL 解析失败: ' . ($result['error'] ?? '未知错误'), [
                    'stage' => $result['stage'] ?? 'unknown',
                    'task_id' => $result['task_id'] ?? null,
                ]);
            }
            
            // 返回解析结果
            $document = $result['document'] ?? null;
            
            return ResultHelper::json(200, '解析成功', [
                'task_id' => $result['task_id'] ?? null,
                'status' => $result['status'] ?? 'success',
                'markdown_url' => $result['markdown_url'] ?? null,
                'parse_result_url' => $result['parse_result_url'] ?? null,
                'document' => $document ? [
                    'file_name' => $document['file_name'] ?? '',
                    'summary' => $document['summary'] ?? [],
                    'pages_count' => count($document['pages'] ?? []),
                ] : null,
            ]);
            
        } catch (\Exception $e) {
            Yii::error('PaddleOCR-VL 测试失败: ' . $e->getMessage(), 'tutor');
            return ResultHelper::json(500, 'PaddleOCR-VL 测试失败: ' . $e->getMessage());
        }
    }

    /**
     * 测试API：PaddleOCR-VL 状态检查
     */
    public function actionTestPaddleVlStatus()
    {
        try {
            $paddleVl = new \addons\TutorPro\common\services\PaddleVLService();
            
            return ResultHelper::json(200, 'PaddleOCR-VL 服务状态', [
                'configured' => $paddleVl->isConfigured(),
                'test_result' => $paddleVl->test(),
            ]);
            
        } catch (\Exception $e) {
            return ResultHelper::json(500, '检查失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 下载远程图片到本地临时文件
     *
     * @param string $imageUrl 远程图片URL
     * @return string|false 本地文件路径，失败返回 false
     */
    private static function downloadImageToTemp($imageUrl)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $imageUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $imageData = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode !== 200 || empty($imageData)) {
            return false;
        }
        
        // 生成临时文件
        $tempFile = tempnam(sys_get_temp_dir(), 'img_') . '.jpg';
        if (file_put_contents($tempFile, $imageData) === false) {
            return false;
        }
        
        return $tempFile;
    }
    
    /**
     * 保存原始API数据到数据库（调试用）
     * 
     * 接收前端传递的各API返回值，直接保存到任务记录
     */
    public function actionSaveRawData()
    {
        $post = Yii::$app->request->post();
        
        $taskId = $post['task_id'] ?? '';
        if (empty($taskId)) {
            return ResultHelper::json(422, '缺少 task_id 参数');
        }
        
        Yii::info("========== 保存原始API数据 ==========", 'tutor');
        Yii::info("task_id: {$taskId}", 'tutor');
        
        // 获取任务记录
        $task = Task::findByTaskId($taskId);
        if (!$task) {
            return ResultHelper::json(404, '任务不存在');
        }
        
        // 准备更新数据
        $updateData = ['updated_at' => time()];
        $savedFields = [];
        $failedFields = [];
        
        // 1. PaddleVL 数据
        if (!empty($post['paddle_vl'])) {
            $data = is_array($post['paddle_vl']) ? $post['paddle_vl'] : json_decode($post['paddle_vl'], true);
            if ($data && isset($data['data'])) {
                $data = $data['data']; // 取 data 字段
            }
            $json = is_array($data) ? json_encode($data, JSON_UNESCAPED_UNICODE) : ($data ?? '');
            if (!empty($json)) {
                $updateData['raw_paddle_vl'] = $json;
                $savedFields['raw_paddle_vl'] = strlen($json) . ' 字节';
                Yii::info("raw_paddle_vl: " . strlen($json) . " 字节", 'tutor');
            } else {
                $failedFields[] = 'raw_paddle_vl (空数据)';
            }
        }
        
        // 2. PaperCut 数据
        if (!empty($post['paper_cut'])) {
            $data = is_array($post['paper_cut']) ? $post['paper_cut'] : json_decode($post['paper_cut'], true);
            if ($data && isset($data['data'])) {
                $data = $data['data'];
            }
            $json = is_array($data) ? json_encode($data, JSON_UNESCAPED_UNICODE) : ($data ?? '');
            if (!empty($json)) {
                $updateData['raw_paper_cut'] = $json;
                $savedFields['raw_paper_cut'] = strlen($json) . ' 字节';
                Yii::info("raw_paper_cut: " . strlen($json) . " 字节", 'tutor');
            } else {
                $failedFields[] = 'raw_paper_cut (空数据)';
            }
        }
        
        // 3. Correct 数据
        if (!empty($post['correct'])) {
            $data = is_array($post['correct']) ? $post['correct'] : json_decode($post['correct'], true);
            if ($data && isset($data['data'])) {
                $data = $data['data'];
            }
            $json = is_array($data) ? json_encode($data, JSON_UNESCAPED_UNICODE) : ($data ?? '');
            if (!empty($json)) {
                $updateData['raw_correct'] = $json;
                $savedFields['raw_correct'] = strlen($json) . ' 字节';
                Yii::info("raw_correct: " . strlen($json) . " 字节", 'tutor');
            } else {
                $failedFields[] = 'raw_correct (空数据)';
            }
        }
        
        // 4. DocAnalysis 数据
        if (!empty($post['doc_analysis'])) {
            $data = is_array($post['doc_analysis']) ? $post['doc_analysis'] : json_decode($post['doc_analysis'], true);
            if ($data && isset($data['data'])) {
                $data = $data['data'];
            }
            $json = is_array($data) ? json_encode($data, JSON_UNESCAPED_UNICODE) : ($data ?? '');
            if (!empty($json)) {
                $updateData['raw_doc_analysis'] = $json;
                $savedFields['raw_doc_analysis'] = strlen($json) . ' 字节';
                Yii::info("raw_doc_analysis: " . strlen($json) . " 字节", 'tutor');
            } else {
                $failedFields[] = 'raw_doc_analysis (空数据)';
            }
        }
        
        Yii::info("保存字段: " . json_encode(array_keys($updateData)), 'tutor');
        
        // 执行更新
        try {
            $tableName = Task::getTableName();
            $rows = Yii::$app->db->createCommand()
                ->update($tableName, $updateData, ['task_id' => $taskId])
                ->execute();
            
            Yii::info("========== 保存结果 ==========", 'tutor');
            Yii::info("受影响的行数: {$rows}", 'tutor');
            Yii::info("已保存字段: " . json_encode($savedFields), 'tutor');
            if (!empty($failedFields)) {
                Yii::info("失败字段: " . json_encode($failedFields), 'tutor');
            }
            
            return ResultHelper::json(200, '保存完成', [
                'task_id' => $taskId,
                'affected_rows' => $rows,
                'saved_fields' => $savedFields,
                'failed_fields' => $failedFields,
            ]);
            
        } catch (\Exception $e) {
            Yii::error("保存失败: " . $e->getMessage(), 'tutor');
            return ResultHelper::json(500, '保存失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 检查数据库中任务的原始API数据保存状态
     */
    public function actionCheckSavedData()
    {
        $taskId = Yii::$app->request->get('task_id') ?? Yii::$app->request->post('task_id');
        
        if (empty($taskId)) {
            return ResultHelper::json(422, '缺少 task_id 参数');
        }
        
        $task = Task::findByTaskId($taskId);
        if (!$task) {
            return ResultHelper::json(404, '任务不存在');
        }
        
        $result = [
            'task_id' => $task->task_id,
            'student_name' => $task->student_name,
            'status' => $task->status,
            'raw_paddle_vl' => [
                'saved' => !empty($task->raw_paddle_vl),
                'length' => strlen($task->raw_paddle_vl ?? ''),
                'preview' => mb_substr($task->raw_paddle_vl ?? '', 0, 200),
            ],
            'raw_paper_cut' => [
                'saved' => !empty($task->raw_paper_cut),
                'length' => strlen($task->raw_paper_cut ?? ''),
                'preview' => mb_substr($task->raw_paper_cut ?? '', 0, 200),
            ],
            'raw_correct' => [
                'saved' => !empty($task->raw_correct),
                'length' => strlen($task->raw_correct ?? ''),
                'preview' => mb_substr($task->raw_correct ?? '', 0, 200),
            ],
            'raw_doc_analysis' => [
                'saved' => !empty($task->raw_doc_analysis),
                'length' => strlen($task->raw_doc_analysis ?? ''),
                'preview' => mb_substr($task->raw_doc_analysis ?? '', 0, 200),
            ],
            'standard_result' => [
                'saved' => !empty($task->standard_result),
                'length' => strlen($task->standard_result ?? ''),
                'preview' => mb_substr($task->standard_result ?? '', 0, 200),
            ],
            'results' => [
                'saved' => !empty($task->results),
                'length' => strlen($task->results ?? ''),
            ],
        ];
        
        return ResultHelper::json(200, '查询完成', $result);
    }
}
