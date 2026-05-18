<?php
namespace api\modules\v1\controllers\tutor;

use api\controllers\OnAuthController;
use Yii;
use common\helpers\ResultHelper;

/**
 * 调试控制器
 */
class DebugController extends OnAuthController
{
    public $modelClass = '';
    protected $authOptional = ['test-token', 'check-param', 'opcache-reset', 'refusion', 'refusion2'];  // 不需要认证的动作

    /**
     * 测试 Token 认证
     */
    public function actionTestToken()
    {
        $userId = Yii::$app->user->id;
        $isGuest = Yii::$app->user->isGuest;
        $identity = Yii::$app->user->identity;
        
        $result = [
            'is_guest' => $isGuest,
            'user_id' => $userId,
            'identity_class' => $identity ? get_class($identity) : null,
        ];
        
        if ($identity) {
            $result['identity_data'] = [
                'id' => $identity->id,
                'member_id' => $identity->member_id ?? null,
                'member_type' => $identity->member_type ?? null,
                'getId()' => $identity->getId(),
            ];
        }
        
        // 检查请求中的token
        $requestToken = Yii::$app->request->get('access-token', '');
        $result['request_token'] = $requestToken ? substr($requestToken, 0, 20) . '...' : '';
        
        // 直接查询数据库
        if ($requestToken) {
            $tokenRecord = \common\models\api\AccessToken::find()
                ->where(['access_token' => $requestToken, 'status' => 1])
                ->one();
            $result['db_query_result'] = $tokenRecord ? [
                'found' => true,
                'id' => $tokenRecord->id,
                'member_id' => $tokenRecord->member_id,
            ] : ['found' => false];
        }
        
        return ResultHelper::json(200, 'debug info', $result);
    }
    
    /**
     * 检查参数
     */
    public function actionCheckParam()
    {
        $tokenValidity = Yii::$app->params['user.accessTokenValidity'] ?? null;
        $tokenExpire = Yii::$app->params['user.accessTokenExpire'] ?? null;
        
        return ResultHelper::json(200, 'params', [
            'accessTokenValidity' => $tokenValidity,
            'accessTokenValidity_type' => gettype($tokenValidity),
            'accessTokenValidity === true' => $tokenValidity === true,
            'accessTokenExpire' => $tokenExpire,
        ]);
    }
    
    /**
     * 测试带认证的请求
     */
    public function actionTestAuth()
    {
        $userId = Yii::$app->user->id;
        $isGuest = Yii::$app->user->isGuest;

        return ResultHelper::json(200, 'auth test', [
            'is_guest' => $isGuest,
            'user_id' => $userId,
        ]);
    }

    /**
     * 重置OPcache（仅开发环境使用）
     * GET /v1/tutor/debug/opcache-reset
     */
    public function actionOpcacheReset()
    {
        if (function_exists('opcache_reset')) {
            $result = opcache_reset();
            $status = opcache_get_status(false);
            return ResultHelper::json(200, 'OPcache已重置', [
                'reset' => $result,
                'opcache_enabled' => $status['opcache_enabled'] ?? false,
                'cached_scripts' => $status['opcache_statistics']['num_cached_scripts'] ?? 0,
            ]);
        }
        return ResultHelper::json(500, 'OPcache未启用');
    }

    /**
     * 重新融合任务 - 详细调试版（直接内联模拟 fuse 流程，追踪每步slot数量）
     * GET /api/v1/tutor/debug/refusion2?task_id=xxx
     */
    public function actionRefusion2()
    {
        $taskId = Yii::$app->request->get('task_id');
        if (empty($taskId)) {
            return ResultHelper::json(422, '请提供 task_id');
        }

        if (function_exists('opcache_reset')) {
            opcache_reset();
        }

        $task = \addons\TutorPro\common\models\Task::findByTaskId($taskId);
        if (!$task) {
            return ResultHelper::json(404, '任务不存在');
        }

        // 解析原始数据
        $paperCutResult = json_decode($task->raw_paper_cut ?? '{}', true);
        $correctResult = json_decode($task->raw_correct ?? '{}', true);
        $docAnalysisResult = json_decode($task->raw_doc_analysis ?? '{}', true);

        $debug = [];

        // === Step 1: setApiResults 模拟 ===
        $rawData = $paperCutResult;
        $rawPaperCutElements = [];
        if (isset($rawData['questions']) && is_array($rawData['questions'])) {
            $rawPaperCutElements = $rawData['questions'];
        }
        $paperCutInternal = [];
        if (isset($rawData['raw_response'])) {
            $paperCutInternal = $rawData['raw_response'];
        } else {
            $paperCutInternal = $rawData;
        }
        $rawPaperCutQuestions = [];
        if (isset($paperCutInternal['qus_result'])) {
            $rawPaperCutQuestions = $paperCutInternal['qus_result'];
        }
        $debug['step1_setApiResults'] = [
            'paper_cut_is_all_finished' => $paperCutInternal['is_all_finished'] ?? 'NOT SET',
            'qus_result_count' => count($paperCutInternal['qus_result'] ?? []),
            'rawPaperCutElements_count' => count($rawPaperCutElements),
        ];

        // === Step 2: buildSkeleton ===
        $questions = [];
        foreach ($paperCutInternal['qus_result'] ?? [] as $index => $q) {
            $locData = $q['qus_location'] ?? [];
            $locPoints = $locData['points'] ?? [];
            $xs = array_column($locPoints, 'x');
            $ys = array_column($locPoints, 'y');
            $questions[] = [
                'index' => $index,
                'type' => $q['qus_type'] ?? '0',
                'stem' => $q['elem_text']['stem_text'] ?? '',
                'full_stem' => $q['elem_text']['stem_text'] ?? '',
                'area' => [
                    'x_min' => min($xs) ?: 0,
                    'x_max' => max($xs) ?: 0,
                    'y_min' => min($ys) ?: 0,
                    'y_max' => max($ys) ?: 0,
                ],
                'correct_slots' => [],
            ];
        }
        $debug['step2_skeleton'] = ['question_count' => count($questions)];

        // === Step 3: extractCorrectSlots ===
        $isFinished = $correctResult['is_all_finished'] ?? $correctResult['isAllFinished'] ?? true;
        $correctSlots = [];
        foreach ($correctResult['imageResults'] as $imageResult) {
            foreach ($imageResult['result'] ?? [] as $result) {
                $questionArea = $result['questionArea'] ?? null;
                if (is_array($questionArea) && !empty($questionArea)) {
                    $questionArea = $questionArea[0];
                }
                $subItems = $result['slot'] ?? [];
                if (!empty($subItems)) {
                    $correctSlots[] = [
                        'questionArea' => $questionArea,
                        'type' => $result['type'] ?? '0',
                        'questionId' => $result['questionId'] ?? null,
                        'slot' => $subItems,
                    ];
                }
            }
        }
        $debug['step3_extractSlots'] = [
            'isFinished' => $isFinished,
            'extracted_count' => count($correctSlots),
        ];

        // === Step 4: Y-overlap matching ===
        $allEmptyArea = true;
        foreach ($correctSlots as $slot) {
            if (!empty($slot['questionArea'])) {
                $allEmptyArea = false;
                break;
            }
        }
        $debug['step4_matching'] = ['allEmptyArea' => $allEmptyArea, 'strategy' => $allEmptyArea ? 'order' : 'y_overlap'];

        $matchDetails = [];
        if (!$allEmptyArea) {
            foreach ($correctSlots as $si => $slot) {
                $slotArea = $slot['questionArea'] ?? [];
                $qaYMin = $slotArea['left_y'] ?? 0;
                $qaYMax = $slotArea['right_y'] ?? 0;

                $bestIdx = -1;
                $bestOverlap = 0;
                foreach ($questions as $qi => &$q) {
                    $qArea = $q['area'];
                    if ($qaYMax <= $qArea['y_min'] || $qArea['y_max'] <= $qaYMin) {
                        $overlap = 0;
                    } else {
                        $overlap = min($qaYMax, $qArea['y_max']) - max($qaYMin, $qArea['y_min']);
                        $minH = min($qaYMax - $qaYMin, $qArea['y_max'] - $qArea['y_min']);
                        $overlap = $minH > 0 ? $overlap / $minH : 0;
                    }
                    if ($overlap > $bestOverlap) {
                        $bestOverlap = $overlap;
                        $bestIdx = $qi;
                    }
                }
                unset($q);

                $matchDetails[] = [
                    'slot_idx' => $si,
                    'matched_q' => $bestIdx >= 0 && $bestOverlap > 0.3 ? $bestIdx : null,
                    'overlap' => round($bestOverlap, 3),
                ];

                if ($bestIdx >= 0 && $bestOverlap > 0.3) {
                    $slot['raw_question_index'] = $bestIdx;
                    $questions[$bestIdx]['correct_slots'][] = $slot;
                }
            }
        }

        $postMatchSlots = 0;
        $postMatchPerQ = [];
        foreach ($questions as $qi => $q) {
            $sc = count($q['correct_slots']);
            $postMatchSlots += $sc;
            $postMatchPerQ[] = "Q[{$qi}]={$sc}";
        }
        $debug['step4_matching']['match_details'] = $matchDetails;
        $debug['step4_matching']['post_match_total'] = $postMatchSlots;
        $debug['step4_matching']['post_match_per_q'] = $postMatchPerQ;

        // === Now call actual DataFusionServiceV2::fuse() ===
        $paddleResult = json_decode($task->raw_paddle_vl ?? '{}', true);
        $fusionService = new \addons\TutorPro\common\services\DataFusionServiceV2();
        $result = $fusionService->fuse(
            $task->task_id,
            !empty($paddleResult) ? $paddleResult : null,
            !empty($paperCutResult) ? $paperCutResult : null,
            !empty($correctResult) ? $correctResult : null,
            !empty($docAnalysisResult) ? $docAnalysisResult : null,
            ['subject' => $task->subject, 'grade_level' => $task->grade_level]
        );

        // Read the actual standard_result from DB
        $task->refresh();
        $actualStdResult = json_decode($task->standard_result ?? '{}', true);
        $actualSlotCount = 0;
        $actualPerQ = [];
        foreach ($actualStdResult['questions'] ?? [] as $qi => $q) {
            $sc = count($q['correct_slots'] ?? []);
            $actualSlotCount += $sc;
            $actualPerQ[] = "Q[{$qi}]={$sc}";
        }

        $debug['actual_fuse_result'] = [
            'slot_count' => $fusionService->slotCount,
            'question_count' => $fusionService->questionCount,
            'per_q_slots' => $actualPerQ,
            'total_slots_in_db' => $actualSlotCount,
            'debug_trace' => $fusionService->debugTrace,
        ];

        return ResultHelper::json(200, '调试完成', $debug);
    }

    /**
     * 重新融合任务（使用 DataFusionServiceV2）
     * GET /api/v1/tutor/debug/refusion?task_id=xxx
     */
    public function actionRefusion()
    {
        $taskId = Yii::$app->request->get('task_id');
        if (empty($taskId)) {
            return ResultHelper::json(422, '请提供 task_id');
        }

        // 重置 OPcache 确保使用最新代码
        if (function_exists('opcache_reset')) {
            opcache_reset();
        }

        // 查找任务
        $task = \addons\TutorPro\common\models\Task::findByTaskId($taskId);
        if (!$task) {
            $task = \addons\TutorPro\common\models\Task::find()
                ->where(['id' => intval($taskId)])
                ->one();
        }
        if (!$task) {
            return ResultHelper::json(404, '任务不存在');
        }

        // 解析原始数据
        $paddleResult = json_decode($task->raw_paddle_vl ?? '{}', true);
        $paperCutResult = json_decode($task->raw_paper_cut ?? '{}', true);
        $correctResult = json_decode($task->raw_correct ?? '{}', true);
        $docAnalysisResult = json_decode($task->raw_doc_analysis ?? '{}', true);

        // 调用 DataFusionServiceV2 重新融合
        try {
            $fusionService = new \addons\TutorPro\common\services\DataFusionServiceV2();
            $result = $fusionService->fuse(
                $task->task_id,
                !empty($paddleResult) ? $paddleResult : null,
                !empty($paperCutResult) ? $paperCutResult : null,
                !empty($correctResult) ? $correctResult : null,
                !empty($docAnalysisResult) ? $docAnalysisResult : null,
                ['subject' => $task->subject, 'grade_level' => $task->grade_level]
            );

            return ResultHelper::json(200, '重新融合完成', [
                'task_id' => $task->task_id,
                'fusion_status' => $fusionService->fusionStatus,
                'question_count' => $fusionService->questionCount,
                'slot_count' => $fusionService->slotCount,
                'correct_keys' => !empty($correctResult) ? array_keys($correctResult) : [],
                'imageResults_count' => count($correctResult['imageResults'] ?? []),
                'result_count' => count($correctResult['imageResults'][0]['result'] ?? []),
                'isAllFinished' => $correctResult['isAllFinished'] ?? 'NOT SET',
            ]);
        } catch (\Exception $e) {
            return ResultHelper::json(500, '重新融合失败: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
        }
    }
}
