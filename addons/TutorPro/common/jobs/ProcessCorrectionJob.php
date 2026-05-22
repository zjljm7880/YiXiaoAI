<?php

namespace addons\TutorPro\common\jobs;

use Yii;
use yii\base\BaseObject;
use yii\queue\JobInterface;
use addons\TutorPro\common\models\Task;
use addons\TutorPro\common\services\EduTutorService;
use addons\TutorPro\common\services\DataFusionService;
use addons\TutorPro\common\services\DataFusionServiceV2;
use addons\TutorPro\common\services\DataFusionServiceV3;
use addons\TutorPro\common\services\PaddleVLService;
use addons\TutorPro\common\services\BaiduCorrectionService;

/**
 * 批改任务异步处理Job
 * 
 * 职责：
 * 1. 提交识别任务到百度API
 * 2. 轮询获取识别结果
 * 3. 更新任务状态
 * 4. 处理失败重试
 */
class ProcessCorrectionJob extends BaseObject implements JobInterface
{
    /**
     * 任务ID
     */
    public $taskId;
    
    /**
     * 最大重试次数
     */
    const MAX_RETRY = 10;
    
    /**
     * 轮询间隔（秒）
     */
    const POLL_INTERVAL = 3;
    
    /**
     * 最大等待时间（秒）
     */
    const MAX_WAIT_TIME = 120;

    /**
     * 获取 Webroot 路径（包含回退逻辑）
     * 
     * @return string
     */
    private function getWebroot()
    {
        // 1. 尝试 @webroot（Web 环境）
        try {
            $alias = Yii::getAlias('@webroot');
            if (!empty($alias) && strpos($alias, '@') === false) {
                return str_replace('\\\\', '/', $alias);
            }
        } catch (\Exception $e) {
            // 忽略
        }
        
        // 2. macOS MAMP Pro 路径（默认）
        $mampWebPath = '/Users/liujiaming/Sites/localhost/www/YiXiaoAi/web';
        if (is_dir($mampWebPath)) {
            return $mampWebPath;
        }
        
        // 3. 如果 @app 不可用，检查其他常见路径
        $commonPaths = [
            '/Applications/MAMP/htdocs/YiXiaoAi/web',
            '/var/www/html/YiXiaoAi/web',
        ];
        
        foreach ($commonPaths as $path) {
            if (is_dir($path)) {
                return $path;
            }
        }
        
        // 4. 最后回退到 phpstudy（仅用于 Windows 开发）
        return 'H:/phpstudy_pro/WWW/YiXiaoAi/web';
    }

    /**
     * 执行任务
     */
    public function execute($queue)
    {
        Yii::info("开始处理任务: {$this->taskId}", 'tutor');
        
        try {
            // 获取任务记录
            $task = Task::findByTaskId($this->taskId);
            if (!$task) {
                Yii::error("任务不存在: {$this->taskId}", 'tutor');
                return;
            }
            
            // 获取图片路径（相对路径，如 uploads/correction/xxx.jpg）
            $imagePaths = $task->getImageList();
            if (empty($imagePaths)) {
                Task::markFailed($this->taskId, '没有找到图片');
                return;
            }
            
            // 图片保存在 web/uploads/correction/ 下
            // 拼完整路径：webroot/uploads/correction/xxx.jpg
            $relativePath = $imagePaths[0];
            $webroot = $this->getWebroot();
            $imagePath = rtrim($webroot, '/') . '/' . ltrim($relativePath, '/');
            
            if (!file_exists($imagePath)) {
                Yii::error("图片文件不存在: {$imagePath}", 'tutor');
                Task::markFailed($this->taskId, '图片文件不存在: ' . $relativePath);
                return;
            }
            
            // 转换为 Base64
            $mimeType = $this->getMimeType($imagePath);
            $imageBase64 = $this->fileToBase64($imagePath, $mimeType);
            
            // 更新状态为提交中
            Task::updateTaskStatus($this->taskId, Task::STATUS_SUBMITTING);
            
            // 根据上传类型调用不同的API
            $apiType = $task->api_type ?? Task::API_TYPE_HOMEWORK;
            
            // 作文识别走专用流程，作业/试卷统一走 V2 算法（DataFusionServiceV2）
            if ($apiType === Task::API_TYPE_COMPOSITION) {
                $this->processComposition($task, $imageBase64);
            } else {
                // 统一使用 V2 融合算法（与原 processHomeworkV2 一致）
                $this->processHomeworkV2($task, $imageBase64, $imagePath);
            }
            
            Yii::info("任务处理完成: {$this->taskId}", 'tutor');
            
        } catch (\Exception $e) {
            Yii::error("任务处理异常: {$this->taskId} - " . $e->getMessage(), 'tutor');
            Task::incrementRetryCount($this->taskId);
            
            $task = Task::findByTaskId($this->taskId);
            
            // 如果重试次数已满，标记失败
            if ($task && $task->retry_count >= self::MAX_RETRY) {
                Task::markFailed($this->taskId, $e->getMessage());
                return;
            }
            
            // 尝试重新入队（但如果队列不可用，捕获异常并直接标记失败）
            try {
                $delay = min(30, $task->retry_count * 5); // 递增延迟
                Yii::$app->queue->delay($delay)->push(new self(['taskId' => $this->taskId]));
                Yii::info("任务重新入队: {$this->taskId}，延迟 {$delay} 秒", 'tutor');
            } catch (\Exception $qe) {
                // 队列不可用，尝试直接处理
                Yii::warning("队列不可用，尝试直接处理: " . $qe->getMessage(), 'tutor');
                try {
                    $this->executeDirectly();
                } catch (\Exception $de) {
                    // 直接处理也失败，标记失败
                    Task::markFailed($this->taskId, $de->getMessage());
                }
            }
        }
    }
    
    /**
     * 直接同步执行任务（不依赖队列）
     * 
     * 当队列不可用时，复制 execute 方法的核心逻辑
     * 使用与 processHomework 相同的简化流程
     * 
     * @throws \Exception
     */
    public function executeDirectly()
    {
        Yii::info("直接同步处理任务: {$this->taskId}", 'tutor');
        
        // 获取任务记录
        $task = Task::findByTaskId($this->taskId);
        if (!$task) {
            throw new \Exception("任务不存在: {$this->taskId}");
        }
        
        // 获取图片路径
        $imagePaths = $task->getImageList();
        if (empty($imagePaths)) {
            throw new \Exception('没有找到图片');
        }
        
        // 拼完整路径
        $relativePath = $imagePaths[0];
        $webroot = $this->getWebroot();
        $imagePath = rtrim($webroot, '/') . '/' . ltrim($relativePath, '/');
        
        if (!file_exists($imagePath)) {
            throw new \Exception('图片文件不存在: ' . $imagePath);
        }
        
        // 转换为 Base64
        $mimeType = $this->getMimeType($imagePath);
        $imageBase64 = $this->fileToBase64($imagePath, $mimeType);
        
        // 更新状态为提交中
        Task::updateTaskStatus($this->taskId, Task::STATUS_SUBMITTING);
        
        // 根据上传类型调用不同的API
        $apiType = $task->api_type ?? Task::API_TYPE_HOMEWORK;
        
        if ($apiType === Task::API_TYPE_COMPOSITION) {
            // 作文识别（保持原有逻辑）
            $result = EduTutorService::recognizeComposition($imageBase64, 'line');
            
            if ($result['success']) {
                $parsedResult = $this->parseCompositionResult($result, $task);
                Task::updateResultStatus($this->taskId, Task::RESULT_SUCCESS, $parsedResult);
                $this->saveMistakes($parsedResult, $task);
            } else {
                throw new \Exception('作文识别失败');
            }
        } else {
            // 作业/试卷批改 - 统一使用 V2 算法（DataFusionServiceV2）
            $this->processHomeworkV2($task, $imageBase64, $imagePath);
        }
        
        Yii::info("直接同步处理完成: {$this->taskId}", 'tutor');
    }
    
    /**
     * 处理作文识别
     */
    private function processComposition($task, $imageBase64)
    {
        try {
            // 调用作文识别API
            $result = EduTutorService::recognizeComposition($imageBase64, 'line');
            
            if ($result['success']) {
                // 解析结果
                $parsedResult = $this->parseCompositionResult($result, $task);
                
                // 更新结果
                Task::updateResultStatus($this->taskId, Task::RESULT_SUCCESS, $parsedResult);
                // 修复：作文识别成功后同步更新 submit_status
                Yii::$app->db->createCommand()->update('rf_addon_tutor_task', [
                    'submit_status' => Task::SUBMIT_SUCCESS,
                    'submit_at' => time(),
                    'updated_at' => time(),
                ], ['task_id' => $this->taskId])->execute();
                
                // 自动保存错题（如果有）
                $this->saveMistakes($parsedResult, $task);
                
                Yii::info("作文识别成功: {$this->taskId}", 'tutor');
            } else {
                throw new \Exception('作文识别失败');
            }
            
        } catch (\Exception $e) {
            Yii::error("作文识别异常: " . $e->getMessage(), 'tutor');
            throw $e;
        }
    }
    
    /**
     * 处理作业/试卷批改
     * 
     * 简化流程：每个API成功返回后立即保存，全部完成后统一融合
     */
    private function processHomework($task, $imageBase64, $imagePath)
    {
        try {
            $gradeLevel = $task->grade_level ?? 8;
            $subject = $task->subject ?? 'math';
            $taskId = $this->taskId;
            
            // ============================================================
            // 阶段1: 依次调用各API，每个成功即保存
            // ============================================================
            
            // 1.1 PaddleVL 文档解析
            Yii::info("开始 PaddleVL 文档解析: {$taskId}", 'tutor');
            $paddleResult = $this->callPaddleVL($imagePath);
            if ($paddleResult['success']) {
                $this->saveRawApiData('paddle_vl', $paddleResult['raw_result'], $task);
                $this->updateApiSuccessFlag($taskId, 'paddle_vl', true);
                Yii::info("PaddleVL 成功，已保存原始数据", 'tutor');
            } else {
                $this->updateApiSuccessFlag($taskId, 'paddle_vl', false);
                Yii::warning("PaddleVL 失败: " . ($paddleResult['error'] ?? '未知错误'), 'tutor');
            }
            
            // 1.2 PaperCut 试卷切题
            Yii::info("开始 PaperCut 试卷切题: {$taskId}", 'tutor');
            $paperCutResult = $this->callPaperCut($imageBase64);
            if ($paperCutResult['success']) {
                $this->saveRawApiData('paper_cut', $paperCutResult['raw_result'], $task);
                $this->updateApiSuccessFlag($taskId, 'paper_cut', true);
                Yii::info("PaperCut 成功，已保存原始数据", 'tutor');
            } else {
                $this->updateApiSuccessFlag($taskId, 'paper_cut', false);
                Yii::warning("PaperCut 失败: " . ($paperCutResult['error'] ?? '未知错误'), 'tutor');
            }
            
            // 1.3 Correct 智能批改（核心API）
            Yii::info("开始 Correct 智能批改: {$taskId}", 'tutor');
            $correctResult = $this->callCorrect($imagePath);
            if ($correctResult['success']) {
                // 保存完整数据（包含 questions + raw_result）
                $this->saveRawApiData('correct', $correctResult, $task);
                $this->updateApiSuccessFlag($taskId, 'correct', true);
                Yii::info("Correct 成功，已保存原始数据", 'tutor');
            } else {
                $errorMsg = $correctResult['error'] ?? '未知错误';
                $this->updateApiSuccessFlag($taskId, 'correct', false);
                $this->saveApiError($taskId, 'correct', $errorMsg);
                Yii::warning("Correct 失败: {$errorMsg}", 'tutor');
            }
            
            // 1.4 DocAnalysis 文档分析
            Yii::info("开始 DocAnalysis 文档分析: {$taskId}", 'tutor');
            $docAnalysisResult = $this->callDocAnalysis($imageBase64);
            if ($docAnalysisResult['success']) {
                $this->saveRawApiData('doc_analysis', $docAnalysisResult['raw_result'], $task);
                $this->updateApiSuccessFlag($taskId, 'doc_analysis', true);
                Yii::info("DocAnalysis 成功，已保存原始数据", 'tutor');
            } else {
                $this->updateApiSuccessFlag($taskId, 'doc_analysis', false);
                Yii::warning("DocAnalysis 失败: " . ($docAnalysisResult['error'] ?? '未知错误'), 'tutor');
            }
            
            // ============================================================
            // 阶段2: 检查是否有任何API成功
            // ============================================================
            
            $hasAnySuccess = $correctResult['success'] || $paperCutResult['success'];
            
            if (!$hasAnySuccess) {
                throw new \Exception('所有核心API均失败');
            }
            
            // ============================================================
            // 阶段3: 数据融合（使用已保存的数据）
            // ============================================================
            
            Yii::info("开始数据融合: {$taskId}", 'tutor');
            $fusionService = new DataFusionService();
            
            // 直接传入已获取的API结果（完整数据，包含 questions + raw_result）
            // fuseWithResults 会自动检测格式并提取 raw_result
            $fusionResult = $fusionService->fuseWithResults(
                $taskId,
                $paddleResult['success'] ? $paddleResult : null,
                $paperCutResult['success'] ? $paperCutResult : null,
                $correctResult['success'] ? $correctResult : null,
                $docAnalysisResult['success'] ? $docAnalysisResult : null,
                ['subject' => $subject, 'grade_level' => $gradeLevel]
            );
            
            if (!empty($fusionResult['slots'])) {
                $parsedResult = $this->parseFusionResult($fusionResult, $task);
                $totalScore = $parsedResult['summary']['total_score'] ?? 0;
                
                Task::updateResultStatus($taskId, Task::RESULT_SUCCESS, $parsedResult, null, $totalScore);
                // 修复：批改成功后同步更新 submit_status
                Yii::$app->db->createCommand()->update('rf_addon_tutor_task', [
                    'submit_status' => Task::SUBMIT_SUCCESS,
                    'submit_at' => time(),
                    'updated_at' => time(),
                ], ['task_id' => $taskId])->execute();
                $this->saveMistakes($parsedResult, $task);
                
                Yii::info("作业批改成功: {$taskId}，共 {$parsedResult['summary']['total']} 题", 'tutor');
            } else {
                throw new \Exception('数据融合失败，未生成有效结果');
            }

        } catch (\Exception $e) {
            Yii::error("作业批改异常: " . $e->getMessage(), 'tutor');
            throw $e;
        }
    }

    /**
     * 使用V2融合服务处理作业
     *
     * V2融合策略：
     * 1. 以paper_cut大题为骨架
     * 2. correct slot按Y坐标匹配
     * 3. 竖式计算2个slot合并为1道题
     */
    private function processHomeworkV2($task, $imageBase64, $imagePath)
    {
        try {
            $gradeLevel = $task->grade_level ?? 8;
            $subject = $task->subject ?? 'math';
            $taskId = $this->taskId;

            // ============================================================
            // 阶段1: 依次调用各API，每个成功即保存
            // ============================================================

            // 1.1 PaddleVL 文档解析
            Yii::info("开始 PaddleVL 文档解析: {$taskId}", 'tutor');
            $paddleResult = $this->callPaddleVL($imagePath);
            if ($paddleResult['success']) {
                $this->saveRawApiData('paddle_vl', $paddleResult['raw_result'], $task);
                $this->updateApiSuccessFlag($taskId, 'paddle_vl', true);
            }

            // 1.2 PaperCut 试卷切题
            Yii::info("开始 PaperCut 试卷切题: {$taskId}", 'tutor');
            $paperCutResult = $this->callPaperCut($imageBase64);
            if ($paperCutResult['success']) {
                $this->saveRawApiData('paper_cut', $paperCutResult['raw_result'], $task);
                $this->updateApiSuccessFlag($taskId, 'paper_cut', true);
            }

            // 1.3 Correct 智能批改
            Yii::info("开始 Correct 智能批改: {$taskId}", 'tutor');
            $correctResult = $this->callCorrect($imagePath);
            if ($correctResult['success']) {
                $this->saveRawApiData('correct', $correctResult['raw_result'], $task);
                $this->updateApiSuccessFlag($taskId, 'correct', true);
            } else {
                // 修复：即使失败也保存错误信息，方便调试
                $errorMsg = $correctResult['error'] ?? '未知错误';
                Yii::error("Correct 批改失败: {$taskId}, 错误: {$errorMsg}", 'tutor');
                $this->updateApiSuccessFlag($taskId, 'correct', false);
                // 保存错误信息到 results 字段
                $this->saveApiError($taskId, 'correct', $errorMsg);
            }

            // 1.4 DocAnalysis 文档分析
            Yii::info("开始 DocAnalysis 文档分析: {$taskId}", 'tutor');
            $docAnalysisResult = $this->callDocAnalysis($imageBase64);
            if ($docAnalysisResult['success']) {
                $this->saveRawApiData('doc_analysis', $docAnalysisResult['raw_result'], $task);
                $this->updateApiSuccessFlag($taskId, 'doc_analysis', true);
            }

            // ============================================================
            // 阶段2: 检查是否有任何API成功
            // ============================================================

            $hasAnySuccess = ($correctResult['success'] ?? false) || ($paperCutResult['success'] ?? false);

            if (!$hasAnySuccess) {
                throw new \Exception('所有核心API均失败');
            }

            // ============================================================
            // 阶段3: V3数据融合
            // ============================================================

            Yii::info("开始V3数据融合: {$taskId}", 'tutor');
            $fusionServiceV3 = new DataFusionServiceV3();

            $fusionResult = $fusionServiceV3->fuse(
                $taskId,
                $paddleResult['success'] ? $paddleResult : null,
                $paperCutResult['success'] ? $paperCutResult : null,
                $correctResult['success'] ? $correctResult : null,
                $docAnalysisResult['success'] ? $docAnalysisResult : null,
                ['subject' => $subject, 'grade_level' => $gradeLevel]
            );

            if (!empty($fusionResult['questions'])) {
                // 转换为前端期望格式
                $parsedResult = $this->parseFusionResultV2($fusionResult, $task);
                $totalScore = $parsedResult['summary']['total_score'] ?? 0;
                
                // 🔴【关键修复】先保存 standard_result 到数据库，再调用 V1.0 转换
                $task->standard_result = json_encode($fusionResult, JSON_UNESCAPED_UNICODE);
                $task->save(false);
                
                // 用 V1.0 的 convertStandardV2ToLegacy 生成正确的 slots
                $legacyResult = $task->convertStandardV2ToLegacy($fusionResult);
                if (!empty($legacyResult['slots'])) {
                    $parsedResult['slots'] = $legacyResult['slots'];
                    Yii::info("✅ V1.0 convertStandardV2ToLegacy 成功生成 " . count($legacyResult['slots']) . " 个 slots", 'tutor');
                }
                
                // 合并 API 错误信息到最终结果中（防止被 updateResultStatus 覆盖）
                $taskForError = Task::findByTaskId($taskId);
                if ($taskForError) {
                    $currentResults = json_decode($taskForError->results, true) ?: [];
                    // 合并所有 *_error 字段
                    foreach ($currentResults as $key => $value) {
                        if (substr($key, -6) === '_error') {
                            $parsedResult[$key] = $value;
                        }
                    }
                }

                Task::updateResultStatus($taskId, Task::RESULT_SUCCESS, $parsedResult, null, $totalScore);
                $this->saveMistakes($parsedResult, $task);

                Yii::info("V2作业批改成功: {$taskId}，共 " . count($fusionResult['questions']) . " 个大题", 'tutor');
            } else {
                throw new \Exception('V2数据融合失败，未生成有效结果');
            }

        } catch (\Exception $e) {
            Yii::error("V2作业批改异常: " . $e->getMessage(), 'tutor');
            throw $e;
        }
    }

    /**
     * 解析V2融合结果
     */
    private function parseFusionResultV2($fusionResult, $task)
    {
        $questions = $fusionResult['questions'] ?? [];
        $summary = $fusionResult['summary'] ?? [];
        $apiFlags = $fusionResult['api_success_flags'] ?? [];

        // 转换为前端期望格式
        $frontendQuestions = [];
        $questionNum = 1;

        foreach ($questions as $q) {
            // 如果 correct_slots 为空，但有大题数据，创建一个默认 slot
            $slotsToProcess = $q['correct_slots'] ?? [];
            
            if (empty($slotsToProcess) && (!empty($q['student_answer']) || !empty($q['stem']))) {
                // 创建一个默认 slot，使用大题级别的数据
                $slotsToProcess = [[
                    'student_answer' => $q['student_answer'] ?? '',
                    'correct_answer' => $q['correct_answer'] ?? '',
                    'correctResult' => 0, // 未知
                    'merged_reason' => $q['reason'] ?? '',
                    'solution_approach' => $q['analysis'] ?? '',
                ]];
            }
            
            foreach ($slotsToProcess as $slot) {
                $correctResult = $slot['correctResult'] ?? 0;
                $isCorrect = ($correctResult === 1);
                
                $frontendQuestions[] = [
                    'question_id' => $questionNum++,
                    'num' => $questionNum - 1,
                    'type' => $q['type_name'] ?? '未知',
                    'stem' => $slot['stem'] ?? $q['stem'] ?? '',
                    'full_stem' => $q['full_stem'] ?? '',
                    'options_array' => [],
                    'student_answer' => $slot['student_answer'] ?? $q['student_answer'] ?? '',
                    'correct_answer' => $slot['correct_answer'] ?? $q['correct_answer'] ?? '',
                    'reference_answer' => $slot['correct_answer'] ?? $q['correct_answer'] ?? '',
                    'correct_result' => $correctResult,
                    'is_correct' => $isCorrect,
                    'answer' => $slot['student_answer'] ?? $q['student_answer'] ?? '',
                    'reason' => $slot['merged_reason'] ?? $slot['reason'] ?? $q['reason'] ?? '',
                    'correction_mark' => $isCorrect ? '√' : '×',
                    'location' => $q['area'] ?? [],
                    'handwriting_areas' => $q['handwriting_areas'] ?? [],
                    'analysis' => $q['analysis'] ?? '',
                    'solution_approach' => $slot['solution_approach'] ?? $slot['merged_reason'] ?? $slot['reason'] ?? $q['analysis'] ?? '',
                    'from_paper_cut' => $apiFlags['paper_cut'] ?? false,
                    'from_correct' => $apiFlags['correct'] ?? false,
                ];
            }
        }

        return [
            'task_id' => $this->taskId,
            'batch_id' => $this->taskId,
            'subject' => $task->subject,
            'subject_name' => $this->getSubjectName($task->subject),
            'grade_level' => $task->grade_level,
            'student_id' => $task->student_id,
            'student_name' => $task->student_name,
            'upload_type' => $task->api_type,
            'corrected_image_url' => '',
            'slots' => $frontendQuestions,
            'questions' => $frontendQuestions,
            'summary' => [
                'total' => $summary['total'] ?? 0,
                'total_score' => 0,
                'earned_score' => 0,
                'correct' => $summary['correct'] ?? 0,
                'wrong' => $summary['wrong'] ?? 0,
                'wrong_count' => $summary['wrong'] ?? 0,
                'unanswered_count' => $summary['unanswered'] ?? 0,
                'score' => $summary['accuracy'] ?? 0,
                'cut_api' => ($apiFlags['paper_cut'] ?? false) ? 'paper_cut_edu' : 'none',
                'doc_api' => ($apiFlags['doc_analysis'] ?? false) ? 'doc_analysis_edu' : 'none',
                'correct_api' => ($apiFlags['correct'] ?? false) ? 'correct_edu' : 'none',
            ],
            'cut_success' => $apiFlags['paper_cut'] ?? false,
            'doc_analysis_success' => $apiFlags['doc_analysis'] ?? false,
            'correct_success' => $apiFlags['correct'] ?? false,
            'mistakes_saved' => 0,
            'has_mistakes' => ($summary['wrong'] ?? 0) > 0,
            'created_at' => date('Y-m-d H:i:s'),
            'standard_result' => $fusionResult['standard_result'] ?? null,
            'fusion_version' => 'v2',
        ];
    }
    
    /**
     * 调用 PaddleVL 文档解析
     * 
     * 使用 PaddleVLService::analyze() 方法进行文档解析
     * analyze 是 parse 的完整封装，会自动下载并解析结果
     * 
     * @param string $imagePath 本地图片路径
     * @return array ['success', 'raw_result', 'error']
     */
    private function callPaddleVL($imagePath)
    {
        try {
            $paddleService = new PaddleVLService();
            
            // 直接传递本地文件路径，PaddleVLService 会自动转为 base64 上传
            // 不构造 HTTP URL，避免百度API无法访问本地网络的问题
            $result = $paddleService->analyze($imagePath, false);
            
            return [
                'success' => $result['success'] ?? false,
                'raw_result' => $result['raw_result'] ?? $result,
                'error' => $result['error'] ?? ($result['success'] ? null : 'PaddleVL解析失败'),
            ];
        } catch (\Exception $e) {
            Yii::error("PaddleVL调用失败: " . $e->getMessage(), 'tutor');
            return ['success' => false, 'raw_result' => null, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * 调用 PaperCut 试卷切题
     * 
     * 使用 EduTutorService::cutQuestions() 方法进行题目切割
     * cutQuestions 返回格式：
     * - success: bool
     * - questions: array 题目列表
     * - summary: array 统计信息
     * - raw_response: array 百度API原始返回
     */
    private function callPaperCut($imageBase64)
    {
        try {
            // cutQuestions 接受 base64 格式的图片
            $result = EduTutorService::cutQuestions($imageBase64, true, false);
            
            // 保存完整的返回结果（包括 raw_response）
            $rawData = [
                'success' => $result['success'] ?? false,
                'questions' => $result['questions'] ?? [],
                'summary' => $result['summary'] ?? [],
                'raw_response' => $result['raw_response'] ?? $result,
            ];
            
            return [
                'success' => $result['success'] ?? false,
                'raw_result' => $rawData,
                'error' => $result['error_msg'] ?? ($result['success'] ? null : '试卷切题失败'),
            ];
        } catch (\Exception $e) {
            Yii::error("PaperCut调用失败: " . $e->getMessage(), 'tutor');
            return ['success' => false, 'raw_result' => null, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * 调用 Correct 智能批改
     * 
     * 使用 BaiduCorrectionService::correct() 方法进行作业批改
     */
    private function callCorrect($imagePath)
    {
        try {
            $result = BaiduCorrectionService::correct($imagePath);
            return [
                'success' => $result['success'] ?? false,
                'raw_result' => $result['raw_result'] ?? null, // 保存百度API原始返回
                'error' => $result['error_msg'] ?? null,
            ];
        } catch (\Exception $e) {
            Yii::error("Correct调用失败: " . $e->getMessage(), 'tutor');
            return ['success' => false, 'raw_result' => null, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * 调用 DocAnalysis 文档分析
     * 
     * 使用 EduTutorService::cutQuestions() 返回的 raw_response 作为文档分析结果
     * cutQuestionsDocAnalysis 返回格式：
     * - success: bool
     * - questions: array
     * - formulas: array
     * - raw_response: array 百度API原始返回（包含 words_result 等）
     */
    private function callDocAnalysis($imageBase64)
    {
        try {
            // 使用 cutQuestions 获取文档内容
            $result = EduTutorService::cutQuestions($imageBase64, true, false);
            
            if ($result['success']) {
                // 保存完整的返回结果（包括 raw_response）
                $docAnalysisResult = [
                    'success' => true,
                    'questions' => $result['questions'] ?? [],
                    'formulas' => $result['formulas'] ?? [],
                    'summary' => $result['summary'] ?? [],
                    'raw_response' => $result['raw_response'] ?? $result,
                ];
                
                return [
                    'success' => true,
                    'raw_result' => $docAnalysisResult,
                    'error' => null,
                ];
            }
            
            return [
                'success' => false,
                'raw_result' => null,
                'error' => '文档分析失败',
            ];
        } catch (\Exception $e) {
            Yii::error("DocAnalysis调用失败: " . $e->getMessage(), 'tutor');
            return ['success' => false, 'raw_result' => null, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * 保存原始API数据（直接SQL更新，不依赖ActiveRecord属性）
     * 
     * @param string $apiType paddle_vl|paper_cut|correct|doc_analysis
     * @param mixed $rawResult 原始API返回数据
     * @param Task $task 任务模型
     */
    private function saveRawApiData($apiType, $rawResult, $task)
    {
        if ($rawResult === null) {
            return;
        }
        
        try {
            $jsonData = is_array($rawResult) ? json_encode($rawResult, JSON_UNESCAPED_UNICODE) : $rawResult;
            $taskId = $task->task_id ?? $this->taskId;
            
            // 字段映射
            $fieldMap = [
                'paddle_vl' => 'raw_paddle_vl',
                'paper_cut' => 'raw_paper_cut',
                'correct' => 'raw_correct',
                'doc_analysis' => 'raw_doc_analysis',
            ];
            
            $field = $fieldMap[$apiType] ?? null;
            if (!$field) {
                return;
            }
            
            // 直接使用SQL更新
            $tableName = Task::getTableName();
            Yii::$app->db->createCommand()
                ->update($tableName, [
                    $field => $jsonData,
                    'updated_at' => time(),
                ], ['task_id' => $taskId])
                ->execute();
            
            Yii::info("原始API数据已保存: {$apiType}, 长度: " . strlen($jsonData), 'tutor');
        } catch (\Exception $e) {
            Yii::error("保存原始API数据失败 [{$apiType}]: " . $e->getMessage(), 'tutor');
        }
    }
    
    /**
     * 更新API成功标志
     */
    private function updateApiSuccessFlag($taskId, $apiType, $success)
    {
        try {
            $task = Task::findByTaskId($taskId);
            if (!$task) return;
            
            // 获取现有标志
            $flags = [];
            if (!empty($task->api_success_flags)) {
                $pairs = explode(',', $task->api_success_flags);
                foreach ($pairs as $pair) {
                    $parts = explode(':', $pair);
                    if (count($parts) === 2) {
                        $flags[trim($parts[0])] = trim($parts[1]);
                    }
                }
            }
            
            $flags[$apiType] = $success ? '1' : '0';
            
            // 重新构建字符串
            $flagStrings = [];
            foreach ($flags as $key => $val) {
                $flagStrings[] = "{$key}:{$val}";
            }
            $task->api_success_flags = implode(',', $flagStrings);
            $task->save(false);
            
            Yii::info("API标志已更新: {$apiType}=" . ($success ? '1' : '0'), 'tutor');
        } catch (\Exception $e) {
            Yii::error("更新API标志失败: " . $e->getMessage(), 'tutor');
        }
    }
    
    /**
     * 保存API错误信息到 results 字段
     */
    private function saveApiError($taskId, $apiType, $errorMsg)
    {
        try {
            $task = Task::findByTaskId($taskId);
            if (!$task) return;
            
            $results = json_decode($task->results, true) ?: [];
            $errorKey = $apiType . '_error';
            $results[$errorKey] = $errorMsg;
            
            $task->results = json_encode($results, JSON_UNESCAPED_UNICODE);
            $task->updated_at = time();
            $task->save(false, ['results', 'updated_at']);
            
            Yii::info("API错误已保存: {$apiType}_error={$errorMsg}", 'tutor');
        } catch (\Exception $e) {
            Yii::error("保存API错误失败: " . $e->getMessage(), 'tutor');
        }
    }
    
    /**
     * 解析作文识别结果
     */
    private function parseCompositionResult($compositionResult, $task)
    {
        $success = $compositionResult['success'] ?? false;
        $title = $compositionResult['title'] ?? '';
        $content = $compositionResult['content'] ?? '';
        $paragraphs = $compositionResult['paragraphs'] ?? [];
        $wordCount = $compositionResult['word_count'] ?? 0;
        $paragraphCount = $compositionResult['paragraph_count'] ?? count($paragraphs);
        
        return [
            'task_id' => $this->taskId,
            'batch_id' => $this->taskId,
            'subject' => $task->subject,
            'subject_name' => $this->getSubjectName($task->subject),
            'grade_level' => $task->grade_level,
            'student_id' => $task->student_id,
            'student_name' => $task->student_name,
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
     * 
     * EduTutorService::analyzeHomework 返回字段：
     * - corrected_image_url: 标注图片URL
     * - questions: merged questions（含 stem/student_answer/reference_answer/correct_result/is_correct/location）
     * - summary: total/correct/wrong/unanswered/uncorrected/score
     * - paper_cut_success/correct_success
     */
    private function parseAnalyzeResult($analyzeResult, $task)
    {
        $questions = $analyzeResult['questions'] ?? [];
        $summary = $analyzeResult['summary'] ?? [];
        
        $correctCount = intval($summary['correct'] ?? 0);
        $wrongCount   = intval($summary['wrong'] ?? 0);
        $unansweredCount = intval($summary['unanswered'] ?? 0);
        $total = count($questions);
        $score = intval($summary['score'] ?? 0);
        
        // 前端期望 questions 数组格式
        $frontendQuestions = [];
        foreach ($questions as $idx => $q) {
            $correctResult = isset($q['correct_result']) ? intval($q['correct_result']) : 0;
            $isCorrect = isset($q['is_correct']) ? ($q['is_correct'] ? true : false) : null;
            
            $frontendQuestions[] = [
                'question_id'  => $idx + 1,
                'num'          => $q['num'] ?? ($idx + 1),
                'type'         => $q['type'] ?? '未知',
                'stem'         => $q['stem'] ?? $q['content'] ?? '',
                'options_array'=> $q['options_array'] ?? [],
                'student_answer'=> $q['student_answer'] ?? '',
                'correct_answer'=> $q['correct_answer'] ?? $q['reference_answer'] ?? '',
                'reference_answer' => $q['reference_answer'] ?? '',
                'correct_result'   => $correctResult,  // 1=正确 2=错误 3=未答 0=未批改
                'is_correct'   => $isCorrect,
                'answer'        => $q['answer'] ?? $q['student_answer'] ?? '',
                'reason'       => $q['reason'] ?? '',
                'correction_mark' => $q['correction_mark'] ?? '',  // 批改标记（√、×等）
                'location'     => $q['location'] ?? [],
                'from_paper_cut' => $q['from_paper_cut'] ?? false,
                'from_correct'   => $q['from_correct'] ?? false,
            ];
        }
        
        return [
            'task_id' => $this->taskId,
            'batch_id' => $this->taskId,
            'subject' => $task->subject,
            'subject_name' => $this->getSubjectName($task->subject),
            'grade_level' => $task->grade_level,
            'student_id' => $task->student_id,
            'student_name' => $task->student_name,
            'upload_type' => $task->api_type,
            // 标注图片URL
            'corrected_image_url' => $analyzeResult['corrected_image_url'] ?? '',
            // 前端期望 questions
            'questions' => $frontendQuestions,
            'summary' => [
                'total'         => $total,
                'total_score'   => $summary['total_score'] ?? 0,       // 总分
                'earned_score'  => $summary['earned_score'] ?? 0,      // 得分
                'correct'       => $correctCount,
                'wrong'         => $wrongCount,                         // 答错题数
                'wrong_count'   => $wrongCount,                         // 兼容旧字段名
                'unanswered_count' => $unansweredCount,
                'score'         => $score,                              // 正确率百分比
                'cut_api'       => $summary['cut_api'] ?? 'paper_cut_edu',
                'doc_api'       => $summary['doc_api'] ?? 'doc_analysis_edu',
                'correct_api'   => $summary['correct_api'] ?? 'none',
            ],
            'cut_success'    => $analyzeResult['paper_cut_success'] ?? false,
            'doc_analysis_success' => $analyzeResult['doc_analysis_success'] ?? false,
            'correct_success'=> $analyzeResult['correct_success'] ?? false,
            'mistakes_saved' => 0,
            'has_mistakes'   => $wrongCount > 0,
            'created_at'     => date('Y-m-d H:i:s'),
            // 原始API数据（用于综合分析）
            'raw_paper_cut' => $analyzeResult['raw_paper_cut'] ?? null,
            'raw_doc_analysis' => $analyzeResult['raw_doc_analysis'] ?? null,
            'raw_correct' => $analyzeResult['raw_correct'] ?? null,
        ];
    }
    
    /**
     * 保存错题到错题本
     */
    private function saveMistakes($result, $task)
    {
        try {
            // 修复：使用 questions 而不是 details
            $questions = $result['questions'] ?? [];
            $mistakesSaved = 0;
            
            foreach ($questions as $q) {
                // 判断是否为错题：correct_result === 2 表示错误
                $correctResult = isset($q['correct_result']) ? intval($q['correct_result']) : 0;
                if ($correctResult === 2 || ($q['is_correct'] ?? null) === false) {
                    // 保存错题
                    $this->saveMistake($q, $task);
                    $mistakesSaved++;
                }
            }
            
            // 更新错题保存数量
            if ($mistakesSaved > 0) {
                $result['mistakes_saved'] = $mistakesSaved;
                $result['has_mistakes'] = true;
                Task::updateResultStatus($this->taskId, Task::RESULT_SUCCESS, $result);
            }
            
        } catch (\Exception $e) {
            Yii::error("保存错题失败: " . $e->getMessage(), 'tutor');
        }
    }
    
    /**
     * 保存单条错题
     */
    private function saveMistake($question, $task)
    {
        // 获取用户ID（如果有的话）
        $userId = 0;
        try {
            $userId = Yii::$app->user->id ?? 0;
        } catch (\Exception $e) {
            // 队列环境下可能无法获取用户ID
        }
        
        // 从前端期望格式中获取数据
        // stem -> question_content, student_answer, correct_answer, reason
        $questionContent = $question['stem'] ?? $question['content'] ?? '';
        $studentAnswer = $question['student_answer'] ?? '';
        $correctAnswer = $question['correct_answer'] ?? $question['reference_answer'] ?? '';
        $reason = $question['reason'] ?? '';
        $location = $question['location'] ?? [];
        
        $studentId = $task->student_id ?? 0;
        $questionId = $question['question_id'] ?? $question['num'] ?? '';
        $subject = $task->subject ?? 'math';
        $now = time();
        
        $tableName = 'rf_addon_tutor_mistake';
        
        try {
            // 检查是否已存在相同的错题记录（同一学生 + 同一题目）
            $existing = Yii::$app->db->createCommand(
                "SELECT id, mistake_count FROM {$tableName} 
                 WHERE student_id = :sid AND question_id = :qid AND subject = :subject
                 ORDER BY created_at DESC LIMIT 1",
                [':sid' => $studentId, ':qid' => $questionId, ':subject' => $subject]
            )->queryOne();
            
            if ($existing) {
                // 记录已存在，累加错误次数
                $newCount = intval($existing['mistake_count']) + 1;
                Yii::$app->db->createCommand()->update($tableName, [
                    'mistake_count' => $newCount,
                    'student_answer' => mb_substr($studentAnswer, 0, 500),
                    'reason' => mb_substr($reason, 0, 1000),
                    'task_id' => $this->taskId,
                    'updated_at' => $now,
                    // 如果之前标记为已掌握，取消掌握（再次做错）
                    'mastered' => 0,
                ], ['id' => $existing['id']])->execute();
                
                Yii::info("错题已更新: student_id={$studentId}, question_id={$questionId}, mistake_count={$newCount}", 'tutor');
            } else {
                // 新增错题记录
                $columns = [
                    'task_id' => $this->taskId,
                    'user_id' => $userId,
                    'student_id' => $studentId,
                    'student_name' => $task->student_name ?? '',
                    'subject' => $subject,
                    'grade_level' => $task->grade_level ?? 1,
                    'question_id' => $questionId,
                    'question_content' => mb_substr($questionContent, 0, 1000),
                    'student_answer' => mb_substr($studentAnswer, 0, 500),
                    'correct_answer' => mb_substr($correctAnswer, 0, 500),
                    'reason' => mb_substr($reason, 0, 1000),
                    'location' => is_array($location) ? json_encode($location, JSON_UNESCAPED_UNICODE) : $location,
                    'mistake_count' => 1,
                    'mastered' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                
                Yii::$app->db->createCommand()->insert($tableName, $columns)->execute();
                Yii::info("错题已保存: task_id={$this->taskId}, question_id={$questionId}", 'tutor');
            }
        } catch (\Exception $e) {
            Yii::error("保存错题记录失败: " . $e->getMessage(), 'tutor');
        }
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
     * 解析 DataFusionService 的融合结果
     *
     * DataFusionService 返回字段：
     * - slots: 标准化后的题目数组
     * - summary: total/correct/wrong/unanswered/accuracy
     * - api_success_flags: 各API成功标志
     * - standard_result: 完整的标准化JSON
     */
    private function parseFusionResult($fusionResult, $task)
    {
        $slots = $fusionResult['slots'] ?? [];
        $summary = $fusionResult['summary'] ?? [];
        $apiFlags = $fusionResult['api_success_flags'] ?? [];
        
        // 转换为前端期望格式
        $frontendQuestions = [];
        foreach ($slots as $slot) {
            $correctResult = isset($slot['correct_result']) ? intval($slot['correct_result']) : 0;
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
                'correct_result'   => $correctResult,
                'is_correct'   => $isCorrect,
                'answer'        => $slot['student_answer'] ?? '',
                'reason'       => $slot['reason'] ?? '',
                'correction_mark' => $slot['correction_mark'] ?? '',
                'location'     => $slot['location'] ?? [],
                'analysis'     => $slot['analysis'] ?? '',
                'solution_approach' => $slot['solution_approach'] ?? $slot['reason'] ?? '',
                'from_paper_cut' => $apiFlags['paper_cut'] ?? false,
                'from_correct'   => $apiFlags['correct'] ?? false,
            ];
        }
        
        return [
            'task_id' => $this->taskId,
            'batch_id' => $this->taskId,
            'subject' => $task->subject,
            'subject_name' => $this->getSubjectName($task->subject),
            'grade_level' => $task->grade_level,
            'student_id' => $task->student_id,
            'student_name' => $task->student_name,
            'upload_type' => $task->api_type,
            'corrected_image_url' => '',
            'slots' => $frontendQuestions,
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
            'standard_result' => $fusionResult['standard_result'] ?? null,
        ];
    }
}