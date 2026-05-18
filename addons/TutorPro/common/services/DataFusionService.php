<?php

namespace addons\TutorPro\common\services;

use Yii;
use yii\base\Component;
use addons\TutorPro\common\models\Task;

/**
 * 数据融合服务
 *
 * 融合5个API的数据，生成标准化的JSON结构：
 * 1. PaddleVL 文档解析 - 获取文档结构、表格、公式
 * 2. PaperCut Edu 试卷切题 - 获取题目结构（题干、选项、答案区域）
 * 3. Correct Edu 智能批改 - 获取批改结果（对错、reason）
 * 4. DocAnalysis Edu 文档分析 - 识别印刷体/手写体
 * 5. Qianfan 大模型 - 生成解题分析
 *
 * 融合策略：以批改slot为基本单元，每个slot生成一道标准化题目
 *
 * @author TutorPro
 */
class DataFusionService extends Component
{
    /**
     * 融合状态常量
     */
    const FUSION_PENDING = 'pending';
    const FUSION_PROCESSING = 'processing';
    const FUSION_COMPLETED = 'completed';
    const FUSION_FAILED = 'failed';

    /**
     * 题目类型映射
     */
    const TYPE_UNKNOWN = 0;
    const TYPE_STEM = 1;        // 题干
    const TYPE_ANSWER = 2;       // 答案
    const TYPE_OPTION = 3;       // 选项
    const TYPE_SUB_QUESTION = 4; // 子题

    /**
     * 批改结果常量
     */
    const CORRECT_RIGHT = 1;      // 正确
    const CORRECT_WRONG = 2;     // 错误
    const CORRECT_UNANSWERED = 3; // 未答
    const CORRECT_UNKNOWN = 0;    // 未知

    /**
     * 数据源优先级（学生答案）
     * 1. 批改 reason 提取
     * 2. 文档解析括号内容
     * 3. 切题 handwriting 区域
     */
    const SOURCE_CORRECT_REASON = 'correct_reason';
    const SOURCE_DOC_BRACKET = 'doc_bracket';
    const SOURCE_CUT_HANDWRITING = 'cut_handwriting';

    /**
     * 数据源优先级（正确答案）
     * 1. 文档解析括号内容
     * 2. 批改 reason 推理
     */
    const ANSWER_SOURCE_DOC = 'doc_bracket';
    const ANSWER_SOURCE_REASON = 'reason';

    /**
     * 标准化融合结果字段
     */
    public $standardResult = '';
    public $slotCount = 0;
    public $fusionStatus = self::FUSION_PENDING;
    public $fusionError = '';
    public $apiSuccessFlags = [];

    /**
     * 原始API数据
     */
    protected $paddleVLResult = null;
    protected $paperCutResult = null;
    protected $correctResult = null;
    protected $docAnalysisResult = null;
    protected $qianfanResult = null;

    /**
     * 融合后的slots数组
     * @var array
     */
    protected $slots = [];

    /**
     * 统计信息
     */
    protected $summary = [
        'total' => 0,
        'correct' => 0,
        'wrong' => 0,
        'unanswered' => 0,
        'accuracy' => 0,
    ];

    /**
     * 融合中间状态（供调试）
     */
    protected $slotsCountBeforeMerge = 0;
    protected $slotsCountAfterMerge = 0;

    /**
     * 执行完整融合流程
     *
     * @param string $imagePath 图片路径
     * @param string $taskId 任务ID
     * @param array $options 配置选项
     * @return array ['success' => bool, 'slots' => array, 'summary' => array, 'errors' => array]
     */
    public function fuse($imagePath, $taskId = '', $options = [])
    {
        $this->fusionStatus = self::FUSION_PROCESSING;
        $this->slots = [];
        $this->apiSuccessFlags = [];
        $errors = [];

        Yii::info("开始数据融合，任务ID: {$taskId}", 'tutor');

        // ============================================================
        // 步骤1: 调用各个API获取原始数据
        // ============================================================

        // 1.1 文档解析 PaddleVL
        try {
            $paddleService = new PaddleVLService();
            $this->paddleVLResult = $paddleService->analyze($imagePath);
            $this->apiSuccessFlags['paddle_vl'] = $this->paddleVLResult['success'] ?? false;
            Yii::info("PaddleVL 解析完成: " . ($this->apiSuccessFlags['paddle_vl'] ? '成功' : '失败'), 'tutor');
        } catch (\Exception $e) {
            $this->apiSuccessFlags['paddle_vl'] = false;
            $errors[] = 'PaddleVL: ' . $e->getMessage();
            Yii::warning("PaddleVL 解析失败: " . $e->getMessage(), 'tutor');
        }

        // 1.2 试卷切题 PaperCut
        try {
            $imageBase64 = $this->imageToBase64($imagePath);
            $this->paperCutResult = EduTutorService::paperCutAnalyze($imageBase64);
            $this->apiSuccessFlags['paper_cut'] = $this->paperCutResult['success'] ?? false;
            Yii::info("PaperCut 切题完成: " . ($this->apiSuccessFlags['paper_cut'] ? '成功' : '失败'), 'tutor');
        } catch (\Exception $e) {
            $this->apiSuccessFlags['paper_cut'] = false;
            $errors[] = 'PaperCut: ' . $e->getMessage();
            Yii::warning("PaperCut 切题失败: " . $e->getMessage(), 'tutor');
        }

        // 1.3 智能批改 Correct
        try {
            $subject = $options['subject'] ?? 'math';
            $gradeLevel = $options['grade_level'] ?? 7;
            $this->correctResult = BaiduCorrectionService::correct($imagePath);
            $this->apiSuccessFlags['correct'] = $this->correctResult['success'] ?? false;
            Yii::info("Correct 批改完成: " . ($this->apiSuccessFlags['correct'] ? '成功' : '失败'), 'tutor');
        } catch (\Exception $e) {
            $this->apiSuccessFlags['correct'] = false;
            $errors[] = 'Correct: ' . $e->getMessage();
            Yii::warning("Correct 批改失败: " . $e->getMessage(), 'tutor');
        }

        // 1.4 文档分析 DocAnalysis
        try {
            $this->docAnalysisResult = EduTutorService::docAnalysis($imageBase64 ?? $this->imageToBase64($imagePath));
            $this->apiSuccessFlags['doc_analysis'] = $this->docAnalysisResult['success'] ?? false;
            Yii::info("DocAnalysis 完成: " . ($this->apiSuccessFlags['doc_analysis'] ? '成功' : '失败'), 'tutor');
        } catch (\Exception $e) {
            $this->apiSuccessFlags['doc_analysis'] = false;
            $errors[] = 'DocAnalysis: ' . $e->getMessage();
            Yii::warning("DocAnalysis 失败: " . $e->getMessage(), 'tutor');
        }

        // ============================================================
        // 步骤2: 按slot进行数据融合
        // ============================================================
        $this->slots = $this->fuseBySlots();
        
        // 步骤2.5: 合并竖式计算的双slot
        $this->slots = $this->mergeVerticalSlots();

        // ============================================================
        // 步骤3: 调用千帆大模型生成解题分析
        // ============================================================
        if (!empty($this->slots)) {
            try {
                $this->qianfanResult = $this->generateQianfanAnalysis($subject ?? 'math', $gradeLevel ?? 7);
                $this->apiSuccessFlags['qianfan'] = $this->qianfanResult['success'] ?? false;

                // 将千帆分析结果补充到slots
                $this->injectQianfanAnalysis();

            } catch (\Exception $e) {
                $this->apiSuccessFlags['qianfan'] = false;
                $errors[] = 'Qianfan: ' . $e->getMessage();
                Yii::warning("千帆分析失败: " . $e->getMessage(), 'tutor');
            }
        }

        // ============================================================
        // 步骤4: 计算统计信息
        // ============================================================
        $this->calculateSummary();

        // ============================================================
        // 步骤5: 构建标准输出
        // ============================================================
        $standardResult = $this->buildStandardResult();

        // 判断是否全部失败
        $allFailed = !$this->apiSuccessFlags['paddle_vl']
            && !$this->apiSuccessFlags['paper_cut']
            && !$this->apiSuccessFlags['correct']
            && !$this->apiSuccessFlags['doc_analysis'];

        if ($allFailed) {
            $this->fusionStatus = self::FUSION_FAILED;
            $this->fusionError = '所有API均失败: ' . implode('; ', $errors);
        } else {
            $this->fusionStatus = self::FUSION_COMPLETED;
        }

        // 保存到数据库
        if (!empty($taskId)) {
            $this->saveToDatabase($taskId, $standardResult);
        }

        return [
            'success' => !$allFailed,
            'slots' => $this->slots,
            'summary' => $this->summary,
            'standard_result' => $standardResult,
            'api_success_flags' => $this->apiSuccessFlags,
            'fusion_status' => $this->fusionStatus,
            'errors' => $errors,
            // 添加原始API数据（供 ProcessCorrectionJob 保存到数据库）
            'paddle_vl_result' => [
                'raw_result' => $this->paddleVLResult['raw_result'] ?? null,
                'success' => $this->apiSuccessFlags['paddle_vl'] ?? false,
            ],
            'correct_result' => [
                'raw_result' => $this->correctResult['raw_result'] ?? null,
                'success' => $this->apiSuccessFlags['correct'] ?? false,
            ],
            'paper_cut_result' => [
                'raw_result' => $this->paperCutResult['raw_result'] ?? null,
                'success' => $this->apiSuccessFlags['paper_cut'] ?? false,
            ],
            'doc_analysis_result' => [
                'raw_result' => $this->docAnalysisResult['raw_result'] ?? null,
                'success' => $this->apiSuccessFlags['doc_analysis'] ?? false,
            ],
        ];
    }

    /**
     * 按slot融合数据
     *
     * 核心策略：以批改结果的slot为基本单元，每个slot生成一道标准化题目
     *
     * @return array
     */
    protected function fuseBySlots()
    {
        $slots = [];
        $correctQuestions = $this->correctResult['questions'] ?? [];

        // 获取文档解析的文本行（用于匹配题干）
        $docLines = $this->getMergedDocLines();

        // 获取切题的元素列表
        $cutElements = $this->paperCutResult['all_elements'] ?? [];

        $slotIndex = 0;
        foreach ($correctQuestions as $q) {
            $slotIndex++;

            // 获取slot坐标
            $slotX = $q['loc_x'] ?? ($q['location']['left'] ?? 0);
            $slotY = $q['loc_y'] ?? ($q['location']['top'] ?? 0);

            // 获取批改信息
            $correctResultCode = $q['correct_result'] ?? self::CORRECT_UNKNOWN;
            $reason = $q['reason'] ?? '';

            // ============================================================
            // 匹配题目内容
            // ============================================================
            $stem = '';
            $options = [];
            $elements = [];
            $matchedSource = '';

            // 策略1: 从reason中提取算式作为题干（最可靠来源，但排除应用题场景）
            // 应用题的reason中也会包含算式片段，但不能用作题干
            $stem = $this->extractStemFromReason($reason);
            $isApplicationFromReason = $this->isApplicationQuestionFromReason($reason);
            if ($isApplicationFromReason) {
                Yii::warning("[APP_FIX_V4] slot#{$slotIndex} isApplicationFromReason=true, reason=" . mb_substr($reason, 0, 50), 'tutor');
            }
            if (!empty($stem) && !$isApplicationFromReason) {
                $matchedSource = 'reason_calc';
            } else {
                // 应用题场景：不从reason提取算式，留给后续策略处理
                $stem = '';
            }

            // 策略2: 从批改slot的question字段获取
            // 但如果是应用题场景，跳过此策略（slot中的question通常只是算式片段）
            if (empty($stem) && !$isApplicationFromReason) {
                $slotData = $q['slot'] ?? [];
                if (!empty($slotData) && isset($slotData[0]['question'])) {
                    $stem = $slotData[0]['question'];
                    $matchedSource = 'slot_question';
                }
            }

            // 策略3-6: 基于 Y 坐标的匹配策略
            // 当 reason 被识别为应用题时，跳过这些策略
            // 因为批改API和切题API的Y坐标尺度不同，Y坐标匹配在应用题场景下不可靠
            if (empty($stem) && !$isApplicationFromReason) {
                // 策略3: 从文档解析行匹配（slot上方的印刷体）
                if (empty($stem)) {
                    $matched = $this->findStemFromDocLines($slotX, $slotY, $docLines);
                    if (!empty($matched['text'])) {
                        $stem = $matched['text'];
                        $matchedSource = 'doc_line';
                    }
                }

                // 策略4: 从切题元素匹配
                if (empty($stem)) {
                    $matched = $this->findStemFromCutElements($slotX, $slotY, $cutElements);
                    if (!empty($matched['text'])) {
                        $stem = $matched['text'];
                        $elements = $matched['elements'] ?? [];
                        $matchedSource = 'cut_element';
                    }
                }

                // 策略5: 从 Paper Cut 大题文本中按位置拆分子算式匹配
                if (empty($stem)) {
                    $subFormula = $this->findStemFromPaperCutSubFormulas($slotX, $slotY);
                    if (!empty($subFormula)) {
                        $stem = $subFormula;
                        $matchedSource = 'paper_cut_sub';
                    }
                }

                // 策略6: 当已从 reason 提取到部分算式时，尝试从 Paper Cut 中找到更完整的匹配
                if (!empty($stem)) {
                    $enhancedStem = $this->enhanceStemFromPaperCut($stem, $slotY);
                    if (!empty($enhancedStem) && mb_strlen($enhancedStem) > mb_strlen($stem)) {
                        $stem = $enhancedStem;
                        $matchedSource = 'paper_cut_enhanced';
                    }
                }
            }

            // 策略7: 应用题场景——检查 Paper Cut 大题是否是应用题（而非计算题）
            // 应用题特征：包含多个标点（中英文逗号/句号/顿号 ≥3个）且总长度>40字
            // 计算题虽然也有句号（如"计算下面各题。"），但只有1-2个
            // 注意：即使前面策略已提取到算式，只要Paper Cut识别为应用题，就必须用完整文本替换
            // 重要：当 reason 被识别为应用题时，必须验证 fullSectionStem 与 reason 语义一致，
            // 否则可能是 Y 坐标尺度不同导致匹配到了错误的区域
            $fullSectionStem = $this->findFullSectionStem($slotY);
            if (!empty($fullSectionStem)) {
                $punctCount = preg_match_all('/[，。、！？；：,]/u', $fullSectionStem);
                $isAppQuestion = (mb_strlen($fullSectionStem) > 40 && $punctCount >= 3);
                // 额外判断：包含"共卖出"、"更省钱"、"哪种"等典型应用题关键词
                if (!$isAppQuestion) {
                    $appKeywords = '/共卖出|共买了?|更省钱|哪种|还剩|相差|一共|每[天个只箱千克元]|多少[钱千克米元个]/u';
                    if (preg_match($appKeywords, $fullSectionStem) && mb_strlen($fullSectionStem) > 30) {
                        $isAppQuestion = true;
                    }
                }
                if ($isAppQuestion) {
                    // 当 reason 指明是应用题时，验证 fullSectionStem 与 reason 的语义一致性
                    // 防止 Y 坐标尺度差异导致匹配到错误区域
                    if ($isApplicationFromReason && !$this->isStemSemanticallyConsistent($fullSectionStem, $reason)) {
                        // reason 说应用题但 fullSectionStem 与 reason 不一致，跳过此匹配
                        $fullSectionStem = '';
                    } else {
                        // 大题文本是应用题，使用完整文本（覆盖任何已提取的算式stem）
                        $stem = $fullSectionStem;
                        $matchedSource = 'paper_cut_full_section';
                    }
                }
            }

            // 策略7b: 当 reason 被识别为应用题，但 Y 坐标匹配未找到应用题或语义不一致时，
            // 使用语义匹配（通过 reason 中的数字/关键词与 paper cut content 交叉验证）
            // 解决批改API和切题API的Y坐标尺度不同导致Y坐标匹配失败的问题
            if (empty($stem) && $isApplicationFromReason) {
                Yii::warning("[APP_FIX_V4] slot#{$slotIndex} entering strategy 7b semantic match", 'tutor');
                $semanticStem = $this->findApplicationStemBySemantics($reason);
                if (!empty($semanticStem)) {
                    $stem = $semanticStem;
                    $matchedSource = 'paper_cut_semantic';
                    Yii::warning("[APP_FIX_V4] slot#{$slotIndex} 7b matched: " . mb_substr($semanticStem, 0, 50), 'tutor');
                } else {
                    Yii::warning("[APP_FIX_V4] slot#{$slotIndex} 7b NO match found!", 'tutor');
                }
            }
            
            // 策略8（兜底）: 不依赖Y坐标，通过应用题计数直接匹配 paper_cut 中的应用题题干
            // 解决两个API坐标尺度不同、策略7/7b均失败的问题
            if (empty($stem) && $isApplicationFromReason) {
                $paperCutQuestions = $this->paperCutResult['questions'] ?? [];
                // 找出 paperCutQuestions 中所有应用题的 content
                $appQuestions = [];
                foreach ($paperCutQuestions as $pq) {
                    $content = $pq['content'] ?? ($pq['stem'] ?? '');
                    if (empty($content) || mb_strlen($content) < 20) continue;
                    $punctCount = preg_match_all('/[，。、！？；：,]/u', $content);
                    $isApp = ($punctCount >= 3 && mb_strlen($content) > 40);
                    if (!$isApp) {
                        $appKeywords = '/共卖出|共买了?|更省钱|哪种|还剩|相差|一共|每[天个只箱千克元]|多少[钱千克米元个]/u';
                        if (preg_match($appKeywords, $content) && mb_strlen($content) > 30) {
                            $isApp = true;
                        }
                    }
                    if ($isApp) {
                        $appQuestions[] = $content;
                    }
                }
                // 统计当前 slots 中已有多少应用题（stem 包含应用题特征）
                $appCountSoFar = 0;
                foreach ($slots as $existingSlot) {
                    $existingStem = $existingSlot['stem'] ?? '';
                    if (mb_strlen($existingStem) > 30 && preg_match_all('/[，。、！？；：,]/u', $existingStem) >= 2) {
                        $appCountSoFar++;
                    }
                }
                if (!empty($appQuestions) && $appCountSoFar < count($appQuestions)) {
                    $stem = $appQuestions[$appCountSoFar];
                    $matchedSource = 'paper_cut_app_fallback';
                    Yii::warning("[APP_FIX_V4] slot#{$slotIndex} strategy 8 matched: " . mb_substr($stem, 0, 60), 'tutor');
                }
            }

            // 策略9（兜底）：从 paperCutResult.questions 中通过 correct_answer + reason 数字匹配题干
            // 解决 V1 融合 stem 经常为空的问题（V2 融合无此问题）
            if (empty($stem)) {
                $paperCutQuestions = $this->paperCutResult['questions'] ?? [];
                $bestMatch = '';
                $bestScore = -1;
                $ca = $q['correct_answer'] ?? '';
                $sa = $q['student_answer'] ?? '';
                $reasonText = $reason;

                foreach ($paperCutQuestions as $pq) {
                    $content = $pq['content'] ?? ($pq['stem'] ?? '');
                    if (mb_strlen($content) < 3) continue;
                    $score = 0;

                    // correct_answer 的数字在 content 中出现
                    preg_match_all('/\d+/', $ca, $caNums);
                    foreach ($caNums[0] ?? [] as $n) {
                        if (mb_strpos($content, $n) !== false) $score += 10;
                    }

                    // reason 的数字在 content 中出现
                    preg_match_all('/\d+/', $reasonText, $rNums);
                    $common = array_intersect($rNums[0] ?? [], $caNums[0] ?? []);
                    $score += count($common) * 5;

                    // student_answer 的数字在 content 中出现
                    preg_match_all('/\d+/', $sa, $saNums);
                    foreach ($saNums[0] ?? [] as $n) {
                        if (mb_strpos($content, $n) !== false) $score += 5;
                    }

                    // 算式匹配（短题干如 "85×7"）
                    if (preg_match('/[\d×÷+\-=]/', $content) && preg_match('/[\d×÷+\-=]/', $reasonText)) {
                        $score += 3;
                    }

                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestMatch = $content;
                    }
                }

                if ($bestScore > 0) {
                    $stem = $bestMatch;
                    $matchedSource = 'paper_cut_num_match';
                    Yii::warning("[STRATEGY_9] slot#{$slotIndex} matched stem: " . mb_substr($stem, 0, 40), 'tutor');
                }
            }

            // ============================================================
            // 提取学生答案
            // ============================================================
            $studentAnswer = $q['student_answer'] ?? '';
            $studentAnswerSource = '';

            // 策略1: 从批改结果直接获取
            if (!empty($studentAnswer)) {
                $studentAnswerSource = self::SOURCE_CORRECT_REASON;
            }

            // 策略2: 从reason中提取
            if (empty($studentAnswer)) {
                $studentAnswer = $this->extractStudentAnswerFromReason($reason);
                if (!empty($studentAnswer)) {
                    $studentAnswerSource = self::SOURCE_CORRECT_REASON;
                }
            }

            // 策略3: 从文档解析括号内容获取
            if (empty($studentAnswer)) {
                $bracketContent = $this->findBracketContentNearSlot($slotX, $slotY, $docLines);
                if (!empty($bracketContent)) {
                    $studentAnswer = $bracketContent;
                    $studentAnswerSource = self::SOURCE_DOC_BRACKET;
                }
            }

            // 策略4: 从切题handwriting区域获取
            if (empty($studentAnswer)) {
                $studentAnswer = $this->findHandwritingNearSlot($slotX, $slotY, $cutElements);
                if (!empty($studentAnswer)) {
                    $studentAnswerSource = self::SOURCE_CUT_HANDWRITING;
                }
            }

            // ============================================================
            // 提取正确答案
            // ============================================================
            $correctAnswer = $q['correct_answer'] ?? '';

            // 策略1: 从reason中推理
            if (empty($correctAnswer)) {
                $correctAnswer = $this->extractCorrectAnswerFromReason($reason);
            }

            // 策略2: 从文档解析括号内容获取
            if (empty($correctAnswer)) {
                $correctAnswer = $this->findCorrectAnswerFromDoc($reason, $docLines);
            }

            // ============================================================
            // 确定题目类型
            // ============================================================
            $type = $this->determineQuestionType($stem, $options, $elements, $matchedSource);

            // ============================================================
            // 生成批改标记
            // ============================================================
            $correctionMark = '';
            if ($correctResultCode === self::CORRECT_RIGHT) {
                $correctionMark = '√';
            } elseif ($correctResultCode === self::CORRECT_WRONG) {
                $correctionMark = '×';
            } elseif ($correctResultCode === self::CORRECT_UNANSWERED) {
                $correctionMark = '○';
            }

            // ============================================================
            // 构建slot记录
            // ============================================================
            $slot = [
                'num' => $slotIndex,
                'type' => $type,
                'type_code' => $this->getTypeCode($type),
                'probability' => $q['probability'] ?? 0,
                'question_id' => $q['question_id'] ?? '',  // 百度correct API的题目ID，用于竖式slot配对

                // 题目内容（Markdown格式）
                'stem' => $this->formatStemAsMarkdown($stem),
                'content' => $stem,
                'plain_stem' => $stem,

                // 选项
                'options' => $options,
                'options_array' => $options,

                // 元素详情
                'elements' => $elements,
                'num_elements' => count($elements),
                'type_elements' => $this->categorizeElements($elements),

                // 批改结果
                'correct_result' => $correctResultCode,
                'is_correct' => $correctResultCode === self::CORRECT_RIGHT ? true
                    : ($correctResultCode === self::CORRECT_WRONG ? false : null),
                'reason' => $reason,
                'correction_mark' => $correctionMark,

                // 答案
                'student_answer' => $studentAnswer,
                'student_answer_source' => $studentAnswerSource,
                'correct_answer' => $correctAnswer,
                'correct_answer_source' => empty($correctAnswer) ? '' : 'reason',

                // AI分析（后续由千帆补充）
                'analysis' => '',

                // 位置信息
                'location' => [
                    'x' => $slotX,
                    'y' => $slotY,
                    'left' => $q['location']['left'] ?? $slotX,
                    'top' => $q['location']['top'] ?? $slotY,
                    'width' => $q['location']['width'] ?? 80,
                    'height' => $q['location']['height'] ?? 60,
                ],

                // 题目区域4个角点坐标（用于前端高亮框选）
                'location_points' => [
                    ['x' => $q['location']['left'] ?? $slotX, 'y' => $q['location']['top'] ?? $slotY],
                    ['x' => ($q['location']['left'] ?? $slotX) + ($q['location']['width'] ?? 80), 'y' => $q['location']['top'] ?? $slotY],
                    ['x' => ($q['location']['left'] ?? $slotX) + ($q['location']['width'] ?? 80), 'y' => ($q['location']['top'] ?? $slotY) + ($q['location']['height'] ?? 60)],
                    ['x' => $q['location']['left'] ?? $slotX, 'y' => ($q['location']['top'] ?? $slotY) + ($q['location']['height'] ?? 60)],
                ],

                // 来源标记
                'stem_source' => $matchedSource,
                'matched' => !empty($stem),
                'match_score' => 0,
            ];

            $slots[] = $slot;
        }

        // 排序：按Y坐标从上到下，X坐标从左到右
        $slots = $this->sortSlotsByPosition($slots);

        // 重新编号
        foreach ($slots as $i => &$slot) {
            $slot['num'] = $i + 1;
        }

        return $slots;
    }

    /**
     * 合并竖式计算的双slot
     *
     * 竖式计算中，correct API 将每道题的"过程"和"结果"拆成两个独立slot。
     * 本方法按规则将它们合并回一道题：
     *   a. 两个slot的reason描述同一道算式（等号前数字一致）
     *   b. 两个slot属于同一个 question_id
     *   c. 脱式计算和应用题的slot不合并
     *
     * 合并规则（参考 试卷结构分析修正.md）：
     *   - 批改结果：取 correctResult 最差的（任一错则整题错）
     *   - 学生答案：取结果slot（第二个）的答案
     *   - 正确答案：取结果slot的正确答案
     *   - 位置：两个slot区域的最小外接矩形
     *   - reason：拼接两个slot的reason
     *
     * @param array $slots fuseBySlots() 生成的slot数组
     * @return array 合并后的slot数组
     */
    protected function mergeVerticalSlots()
    {
        $slots = $this->slots;

        // slots不足2个，跳过合并
        if (count($slots) < 2) {
            return $slots;
        }

        // 标记哪些slot已被合并（避免重复合并）
        $merged = array_fill(0, count($slots), false);
        $result = [];
        $mergedPairs = 0;

        for ($i = 0; $i < count($slots); $i++) {
            if ($merged[$i]) {
                continue;
            }

            $slotA = $slots[$i];
            $reasonA = $slotA['reason'] ?? '';
            $formulaA = $this->extractFormulaFromReason($reasonA);
            $numsA = $this->extractNumbersFromFormula($formulaA);
            $qIdA = $slotA['question_id'] ?? '';

            $mergeTarget = null;
            $mergeTargetIdx = -1;

            // 只向后查找一个配对slot
            for ($j = $i + 1; $j < count($slots); $j++) {
                if ($merged[$j]) {
                    continue;
                }

                $slotB = $slots[$j];
                $reasonB = $slotB['reason'] ?? '';
                $formulaB = $this->extractFormulaFromReason($reasonB);
                $numsB = $this->extractNumbersFromFormula($formulaB);
                $qIdB = $slotB['question_id'] ?? '';

                // 判断配对条件：同一道算式（等号前数字一致）或 同一个 question_id
                $isSameFormula = false;
                if (!empty($numsA) && !empty($numsB) && $numsA === $numsB) {
                    $isSameFormula = true;
                }

                $sameQuestionId = false;
                if (!empty($qIdA) && !empty($qIdB) && $qIdA === $qIdB) {
                    $sameQuestionId = true;
                }

                if ($isSameFormula || $sameQuestionId) {
                    $mergeTarget = $slotB;
                    $mergeTargetIdx = $j;
                    break; // 只配对第一个匹配的
                }
            }

            if ($mergeTarget !== null) {
                // 合并两个slot
                $merged[$mergeTargetIdx] = true;
                $mergedSlot = $this->doMergeSlots($slotA, $mergeTarget);
                $result[] = $mergedSlot;
                $mergedPairs++;

                Yii::info("合并竖式计算slot: " .
                    "slot[{$i}] + slot[{$mergeTargetIdx}] → " .
                    "formula={$formulaA}, " .
                    "correct_result={$mergedSlot['correct_result']}, " .
                    "student_answer={$mergedSlot['student_answer']}", 'tutor');
            } else {
                // 没找到可合并的slot，直接保留
                $result[] = $slotA;
            }
        }

        // 重新编号
        foreach ($result as $idx => &$slot) {
            $slot['num'] = $idx + 1;
        }

        $originalCount = count($slots);
        $mergedCount = count($result);
        if ($mergedPairs > 0) {
            Yii::info("竖式计算slot合并完成: {$originalCount} → {$mergedCount} (合并了{$mergedPairs}对)", 'tutor');
        }

        return $result;
    }

    /**
     * 从reason中提取算式
     *
     * @param string $reason
     * @return string 算式（如 "85×7=595"），提取失败返回空字符串
     */
    protected function extractFormulaFromReason($reason)
    {
        if (empty($reason)) {
            return '';
        }

        // 预处理：将中文运算符替换为标准符号
        $normalized = str_replace(['乘', '除', '加', '减'], ['×', '÷', '+', '-'], $reason);

        $patterns = [
            // 完整数学算式（带等号）
            '/(\d+\s*[×xX*÷\-\+]\s*\d+(?:\s*[×xX*÷\-\+]\s*\d+)*\s*[=＝]\s*\d+)/u',
            // "题目为XX" 格式（百度correct API常见格式）
            '/题目为(\d+\s*[×xX*÷\-\+]\s*\d+(?:\s*[×xX*÷\-\+]\s*\d+)*)/u',
            // "该题为XX的计算题" 格式
            '/该题为(\d+\s*[×xX*÷\-\+]\s*[\d()（）]+\s*(?:[×xX*÷\-\+]\s*[\d()（）]+)*)/u',
            // "识别到作答为XX的竖式计算过程" 格式
            '/作答为(\d+\s*[×xX*÷\-\+]\s*\d+(?:\s*[×xX*÷\-\+]\s*\d+)*)/u',
            // "第一步XX计算" 格式
            '/第一步([\d()（）]+\s*[×xX*÷\-\+]\s*[\d()（）]+(?:\s*[×xX*÷\-\+]\s*[\d()（）]+)*)/u',
            // "计算XX" 格式（如 "计算22×6×4"）
            '/计算(\d+\s*[×xX*÷\-\+]\s*[\d()（）]+\s*(?:[×xX*÷\-\+]\s*[\d()（）]+)*)/u',
            // "经计算原式XX" 格式
            '/经计算原式(\d+\s*[×xX*÷\-\+]\s*[\d()（）]+\s*(?:[×xX*÷\-\+]\s*[\d()（）]+)*)/u',
            // 简单算式（无等号）
            '/(\d+\s*[×xX*÷\-\+]\s*\d+(?:\s*[×xX*÷\-\+]\s*\d+)*)/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized, $matches)) {
                $formula = preg_replace('/\s+/', '', $matches[1]);
                if (!empty($formula) && preg_match('/\d/', $formula)) {
                    return $formula;
                }
            }
        }

        return '';
    }

    /**
     * 从算式中提取数字部分（用于比较两个算式是否描述同一道题）
     *
     * @param string $formula 如 "85×7=595"
     * @return string 如 "857"（去掉运算符和等号后的数字）
     */
    protected function extractNumbersFromFormula($formula)
    {
        if (empty($formula)) {
            return '';
        }

        // 提取所有数字
        preg_match_all('/\d+/', $formula, $matches);
        if (empty($matches[0])) {
            return '';
        }

        // 只取等号前的数字（即算式的操作数）
        $eqPos = mb_strpos($formula, '=');
        if ($eqPos !== false) {
            $beforeEq = mb_substr($formula, 0, $eqPos);
            preg_match_all('/\d+/', $beforeEq, $matchesBefore);
            return implode('', $matchesBefore[0]);
        }

        return implode('', $matches[0]);
    }

    /**
     * 合并两个竖式计算slot
     *
     * @param array $slotA 过程slot
     * @param array $slotB 结果slot
     * @return array 合并后的slot
     */
    protected function doMergeSlots($slotA, $slotB)
    {
        // 合并规则：
        // 1. 批改结果：取最差的（2=错误 > 0=未知 > 1=正确）
        $resultA = $slotA['correct_result'] ?? 0;
        $resultB = $slotB['correct_result'] ?? 0;
        $worstResult = $this->getWorstCorrectResult($resultA, $resultB);

        $isCorrect = $worstResult === self::CORRECT_RIGHT ? true
            : ($worstResult === self::CORRECT_WRONG ? false : null);

        $correctionMark = '';
        if ($worstResult === self::CORRECT_RIGHT) {
            $correctionMark = '√';
        } elseif ($worstResult === self::CORRECT_WRONG) {
            $correctionMark = '×';
        } elseif ($worstResult === self::CORRECT_UNANSWERED) {
            $correctionMark = '○';
        }

        // 2. 学生答案：取结果slot（slotB）的答案
        $studentAnswer = !empty($slotB['student_answer']) ? $slotB['student_answer'] : $slotA['student_answer'];
        $studentAnswerSource = !empty($slotB['student_answer']) ? ($slotB['student_answer_source'] ?? 'correct_reason') : ($slotA['student_answer_source'] ?? '');

        // 3. 正确答案：取结果slot的答案
        $correctAnswer = !empty($slotB['correct_answer']) ? $slotB['correct_answer'] : $slotA['correct_answer'];

        // 4. 位置：最小外接矩形
        $locA = $slotA['location'] ?? [];
        $locB = $slotB['location'] ?? [];
        $mergedLocation = $this->mergeLocations($locA, $locB);

        // 5. reason：拼接（过程reason + 结果reason）
        $reasonA = $slotA['reason'] ?? '';
        $reasonB = $slotB['reason'] ?? '';
        $mergedReason = $reasonA . "\n" . $reasonB;

        // 6. 题干：优先从 reason 中提取算式（竖式计算最可靠来源）
        $stem = '';

        // 策略1: 从 reason 中提取算式作为题干（如 "85×7"）
        $formulaA = $this->extractFormulaFromReason($reasonA);
        Yii::info("[MERGE_DEBUG] merging slots, formulaA='{$formulaA}', reasonA=" . mb_substr($reasonA, 0, 50) . ", reasonB=" . mb_substr($reasonB, 0, 50), 'tutor');
        if (!empty($formulaA)) {
            // 取等号前的部分作为题干（如 "85×7="）
            $eqPos = mb_strpos($formulaA, '=');
            $stem = $eqPos !== false ? mb_substr($formulaA, 0, $eqPos + 1) : $formulaA;
        }

        // 策略2: 如果 reason 提取失败，回退到原始 slot 的题干
        if (empty($stem)) {
            $stem = !empty($slotA['plain_stem']) ? $slotA['plain_stem']
                : (!empty($slotA['content']) ? $slotA['content']
                : (!empty($slotB['plain_stem']) ? $slotB['plain_stem']
                : ($slotB['content'] ?? '')));
        }

        // 策略3: 从 Paper Cut 大题结构中拆分子题匹配（竖式计算专用）
        if (empty($stem)) {
            $stem = $this->findStemFromPaperCutSubQuestions($mergedLocation, $slotA['reason'] ?? '');
        }

        return [
            'num' => 0, // 后续统一编号
            'type' => '竖式计算',
            'type_code' => 9,
            'probability' => max($slotA['probability'] ?? 0, $slotB['probability'] ?? 0),

            // 题目内容
            'stem' => $this->formatStemAsMarkdown($stem),
            'content' => $stem,
            'plain_stem' => $stem,

            // 选项
            'options' => $slotA['options'] ?? [],
            'options_array' => $slotA['options_array'] ?? [],

            // 元素详情
            'elements' => $slotA['elements'] ?? [],
            'num_elements' => ($slotA['num_elements'] ?? 0) + ($slotB['num_elements'] ?? 0),
            'type_elements' => $slotA['type_elements'] ?? [],

            // 批改结果（取最差的）
            'correct_result' => $worstResult,
            'is_correct' => $isCorrect,
            'reason' => $mergedReason,
            'correction_mark' => $correctionMark,

            // 答案
            'student_answer' => $studentAnswer,
            'student_answer_source' => $studentAnswerSource,
            'correct_answer' => $correctAnswer,
            'correct_answer_source' => !empty($correctAnswer) ? 'reason' : '',

            // AI分析（后续由千帆补充）
            'analysis' => '',

            // 位置信息（合并后的外接矩形）
            'location' => $mergedLocation,

            // 来源标记
            'stem_source' => $slotA['stem_source'] ?? ($slotB['stem_source'] ?? ''),
            'matched' => !empty($stem),
            'match_score' => 0,
            'question_id' => $slotA['question_id'] ?? $slotB['question_id'] ?? '',

            // 标记此题是合并后的结果
            'merged_from' => [
                'slot_a' => $slotA['num'] ?? 0,
                'slot_b' => $slotB['num'] ?? 0,
            ],
        ];
    }

    /**
     * 获取两个批改结果中更差的那个
     * 2(错误) > 0(未知) > 1(正确)
     *
     * @param int $a
     * @param int $b
     * @return int
     */
    protected function getWorstCorrectResult($a, $b)
    {
        // 正确定义：数值越大越差
        $weight = [
            self::CORRECT_RIGHT => 0,     // 1 → 0 (最好)
            self::CORRECT_UNKNOWN => 1,    // 0 → 1
            self::CORRECT_UNANSWERED => 2, // 3 → 2
            self::CORRECT_WRONG => 3,      // 2 → 3 (最差)
        ];

        $wa = $weight[$a] ?? 1;
        $wb = $weight[$b] ?? 1;

        return $wa >= $wb ? $a : $b;
    }

    /**
     * 合并两个位置区域为最小外接矩形
     *
     * @param array $locA
     * @param array $locB
     * @return array
     */
    protected function mergeLocations($locA, $locB)
    {
        $leftA = $locA['left'] ?? ($locA['x'] ?? 0);
        $topA = $locA['top'] ?? ($locA['y'] ?? 0);
        $rightA = $leftA + ($locA['width'] ?? 80);
        $bottomA = $topA + ($locA['height'] ?? 60);

        $leftB = $locB['left'] ?? ($locB['x'] ?? 0);
        $topB = $locB['top'] ?? ($locB['y'] ?? 0);
        $rightB = $leftB + ($locB['width'] ?? 80);
        $bottomB = $topB + ($locB['height'] ?? 60);

        return [
            'left' => min($leftA, $leftB),
            'top' => min($topA, $topB),
            'width' => max($rightA, $rightB) - min($leftA, $leftB),
            'height' => max($bottomA, $bottomB) - min($topA, $topB),
            'x' => min($leftA, $leftB),
            'y' => min($topA, $topB),
        ];
    }

    /**
     * 获取合并后的文档解析行
     *
     * @return array
     */
    protected function getMergedDocLines()
    {
        $lines = $this->docAnalysisResult['all_lines'] ?? [];

        // 按Y坐标分组，合并同一行的碎片
        $grouped = [];
        foreach ($lines as $line) {
            $top = intval($line['top'] ?? 0);
            $key = intval($top / 10) * 10; // 按10像素分组
            if (!isset($grouped[$key])) {
                $grouped[$key] = [];
            }
            $grouped[$key][] = $line;
        }

        // 合并每组
        $merged = [];
        ksort($grouped);
        foreach ($grouped as $topKey => $group) {
            $texts = [];
            $firstLine = $group[0];
            foreach ($group as $line) {
                $texts[] = $line['text'] ?? '';
            }
            $mergedText = implode('', $texts);
            $merged[] = [
                'text' => $mergedText,
                'top' => $firstLine['top'] ?? $topKey,
                'left' => $firstLine['left'] ?? 0,
                'width' => $firstLine['width'] ?? 0,
                'height' => $firstLine['height'] ?? 0,
                'is_print' => $firstLine['is_print'] ?? false,
                'is_handwriting' => $firstLine['is_handwriting'] ?? false,
            ];
        }

        return $merged;
    }

    /**
     * 从文档解析行匹配题干
     *
     * @param float $slotX
     * @param float $slotY
     * @param array $docLines
     * @return array
     */
    protected function findStemFromDocLines($slotX, $slotY, $docLines)
    {
        $candidates = [];

        foreach ($docLines as $line) {
            if (!($line['is_print'] ?? false)) {
                continue;
            }

            $lineTop = $line['top'] ?? 0;
            $lineLeft = $line['left'] ?? 0;
            $lineBottom = $lineTop + ($line['height'] ?? 30);
            $lineRight = $lineLeft + ($line['width'] ?? 100);

            // 题目应该在答案上方
            if ($lineBottom > $slotY + 50) {
                continue;
            }

            // Y方向距离 - 增加到800像素以支持应用题
            $yDist = $slotY - $lineBottom;
            if ($yDist < 0 || $yDist > 800) {
                continue;
            }

            $text = $line['text'] ?? '';
            $textLen = mb_strlen($text);

            // 过滤条件
            if ($textLen < 5) {
                continue;
            }
            if (preg_match('/^[一二三四五六七八九十]+[、\.]/', $text)) {
                continue; // 章节标题
            }
            if (preg_match('/([是为][\s]*[（(]|[（(][\s\S]*[）)]|读作[（(])/u', $text)) {
                continue; // 填空题占位符
            }

            // 计算匹配得分
            $score = 0;
            if (preg_match('/[\d×x÷\-\+\*\(\)=]/u', $text)) $score += 100; // 包含算式
            if (preg_match('/\d/', $text) && $textLen >= 10) $score += 50; // 有数字且长度足够
            if (!$textLen < 10) $score += 20;
            $score -= $yDist; // Y距离越大分数越低

            // 应用题加分：包含"每"或"场"或"箱"等应用题特征词
            if (preg_match('/[每场箱千克元人件次]/u', $text)) {
                $score += 80; // 应用题特征加分
            }

            // 包含"解决问题"或数字序号的加分
            if (preg_match('/^\d+[\.、]/u', $text) && $textLen > 15) {
                $score += 60; // 应用题小问加分
            }

            if ($score > 0) {
                $candidates[] = [
                    'text' => $text,
                    'score' => $score,
                    'yDist' => $yDist,
                    'line' => $line,
                ];
            }
        }

        if (empty($candidates)) {
            return [];
        }

        // 选择得分最高的
        usort($candidates, function($a, $b) {
            return $b['score'] - $a['score'];
        });

        return $candidates[0];
    }

    /**
     * 从切题元素匹配题干
     *
     * @param float $slotX
     * @param float $slotY
     * @param array $cutElements
     * @return array
     */
    protected function findStemFromCutElements($slotX, $slotY, $cutElements)
    {
        $bestMatch = null;
        $bestDist = PHP_INT_MAX;

        foreach ($cutElements as $elem) {
            if (($elem['type_code'] ?? 0) !== self::TYPE_ANSWER) {
                continue;
            }

            $location = $elem['location'] ?? [];
            $points = $location['points'] ?? [];
            if (empty($points)) {
                continue;
            }

            $elemX = $points[0]['x'] ?? 0;
            $elemY = $points[0]['y'] ?? 0;

            if (empty($elemX) || empty($elemY)) {
                continue;
            }

            // 计算曼哈顿距离
            $dist = abs($slotX - $elemX) + abs($slotY - $elemY);

            if ($dist < $bestDist && $dist < 150) {
                $bestDist = $dist;

                // 获取该答案区域所属题目的完整题干
                $stemParts = [];
                foreach ($elem['elements'] ?? [] as $e2) {
                    if (in_array($e2['type_code'] ?? 0, [self::TYPE_STEM, self::TYPE_OPTION])) {
                        $stemParts[] = $e2['combined_text'] ?? $e2['text'] ?? '';
                    }
                }

                $stem = implode(' ', array_filter($stemParts));
                if (empty($stem)) {
                    $stem = $elem['text'] ?? '';
                }

                $bestMatch = [
                    'text' => $stem,
                    'elements' => $elem['elements'] ?? [],
                    'distance' => $dist,
                ];
            }
        }

        return $bestMatch ?? [];
    }

    /**
     * 从 Paper Cut 大题文本中按位置匹配子算式
     *
     * 将大题文本（如 "260 ×3= 395 ×2= 85 ×7="）拆分为独立子算式，
     * 然后按 slot 的 X 坐标匹配对应的子算式
     *
     * @param int $slotX slot 的 X 坐标（left）
     * @param int $slotY slot 的 Y 坐标（top）
     * @return string 匹配到的子算式
     */
    protected function findStemFromPaperCutSubFormulas($slotX, $slotY)
    {
        $paperCutQuestions = $this->paperCutResult['questions'] ?? [];
        if (empty($paperCutQuestions)) {
            return '';
        }

        // 找到 slot Y 坐标所属的大题（使用 points 精确计算区域）
        $matchedSection = null;
        $matchedSectionY = 0;
        $bestOverlap = 0;

        foreach ($paperCutQuestions as $pq) {
            $location = $pq['location'] ?? [];
            $pqY = 0;
            $pqBottom = 0;

            // 优先使用 points 计算精确的 Y 范围
            $points = $location['points'] ?? [];
            if (!empty($points) && is_array($points) && count($points) >= 2) {
                $yValues = [];
                foreach ($points as $pt) {
                    if (isset($pt['y'])) {
                        $yValues[] = (int)$pt['y'];
                    }
                }
                if (!empty($yValues)) {
                    $pqY = min($yValues);
                    $pqBottom = max($yValues);
                }
            }
            if ($pqY === 0 && $pqBottom === 0) {
                $pqY = $location['y'] ?? ($location['top'] ?? 0);
                $pqBottom = $pqY + ($location['height'] ?? 100);
            }

            // slot Y 在大题范围内或紧邻下方（200px以内）
            if ($slotY >= $pqY - 50 && $slotY <= $pqBottom + 200) {
                // 计算重叠度，优先匹配最佳
                $overlap = ($slotY >= $pqY && $slotY <= $pqBottom) ? 1000 : max(0, 500 - min(abs($slotY - $pqY), abs($slotY - $pqBottom)));
                if ($overlap > $bestOverlap) {
                    $matchedSection = $pq;
                    $matchedSectionY = $pqY;
                    $bestOverlap = $overlap;
                }
            }
        }

        if ($matchedSection === null) {
            return '';
        }

        $sectionStem = $matchedSection['stem'] ?? ($matchedSection['content'] ?? '');
        if (empty($sectionStem)) {
            return '';
        }

        // 从大题文本中提取所有子算式
        $subFormulas = [];
        $pattern = '/([\d()（）]+\s*[×xX*÷\-\+]\s*[\d()（）]+(?:\s*[×xX*÷\-\+]\s*[\d()（）]+)*(?:\s*[=＝]\s*[\d()（）]+)?)/u';
        
        if (preg_match_all($pattern, $sectionStem, $matches)) {
            foreach ($matches[1] as $formula) {
                $formula = trim($formula);
                if (!empty($formula) && preg_match('/\d/', $formula)) {
                    $subFormulas[] = $formula;
                }
            }
        }

        if (empty($subFormulas)) {
            return '';
        }

        // 按 X 坐标匹配：找到 slot X 最接近的子算式
        // 需要找到每个子算式在大题文本中的 X 位置
        $formulaPositions = [];
        $offset = 0;
        foreach ($subFormulas as $formula) {
            $pos = mb_strpos($sectionStem, $formula, $offset);
            if ($pos !== false) {
                // 粗略估算 X 位置（基于字符偏移比例）
                $ratio = $pos / max(mb_strlen($sectionStem), 1);
                // 大题的 X 范围大约是 100-1600
                $estimatedX = 100 + $ratio * 1500;
                $formulaPositions[] = [
                    'formula' => $formula,
                    'x' => $estimatedX,
                    'offset' => $pos,
                ];
                $offset = $pos + mb_strlen($formula);
            }
        }

        // 如果能估算出 X 位置，按 X 坐标匹配
        if (!empty($formulaPositions)) {
            $bestFormula = '';
            $bestDist = PHP_INT_MAX;
            foreach ($formulaPositions as $fp) {
                $dist = abs($slotX - $fp['x']);
                if ($dist < $bestDist) {
                    $bestDist = $dist;
                    $bestFormula = $fp['formula'];
                }
            }
            if (!empty($bestFormula) && $bestDist < 500) {
                return preg_replace('/\s+/', '', $bestFormula);
            }
        }

        // 回退：只有一个子算式时直接返回
        if (count($subFormulas) === 1) {
            return preg_replace('/\s+/', '', $subFormulas[0]);
        }

        return '';
    }

    /**
     * 从 Paper Cut 大题结构中查找与 slot 匹配的子题（竖式计算专用）
     *
     * @param array $location slot的坐标位置 ['x' => left, 'y' => top]
     * @param string $reason slot的reason文本（可选）
     * @return string 匹配的子题干
     */
    protected function findStemFromPaperCutSubQuestions($location, $reason = '')
    {
        $paperCutQuestions = $this->paperCutResult['questions'] ?? [];
        if (empty($paperCutQuestions)) {
            return '';
        }

        $slotX = is_array($location) ? ($location['x'] ?? $location['left'] ?? 0) : 0;
        $slotY = is_array($location) ? ($location['y'] ?? $location['top'] ?? 0) : 0;

        // 找到 slot Y 坐标所属的大题（使用 points 精确计算区域）
        $matchedSection = null;
        $bestOverlap = 0;
        foreach ($paperCutQuestions as $pq) {
            $location = $pq['location'] ?? [];
            $pqY = 0;
            $pqBottom = 0;

            $points = $location['points'] ?? [];
            if (!empty($points) && is_array($points) && count($points) >= 2) {
                $yValues = [];
                foreach ($points as $pt) {
                    if (isset($pt['y'])) {
                        $yValues[] = (int)$pt['y'];
                    }
                }
                if (!empty($yValues)) {
                    $pqY = min($yValues);
                    $pqBottom = max($yValues);
                }
            }
            if ($pqY === 0 && $pqBottom === 0) {
                $pqY = $location['y'] ?? ($location['top'] ?? 0);
                $pqBottom = $pqY + ($location['height'] ?? 100);
            }

            if ($slotY >= $pqY - 50 && $slotY <= $pqBottom + 200) {
                $overlap = ($slotY >= $pqY && $slotY <= $pqBottom) ? 1000 : max(0, 500 - min(abs($slotY - $pqY), abs($slotY - $pqBottom)));
                if ($overlap > $bestOverlap) {
                    $matchedSection = $pq;
                    $bestOverlap = $overlap;
                }
            }
        }

        if ($matchedSection === null) {
            return '';
        }

        // 从大题 elements 中查找子题
        $elements = $matchedSection['elements'] ?? $matchedSection['qus_element'] ?? [];
        if (empty($elements)) {
            return '';
        }

        // 遍历 elements 找到最接近的子题
        $bestElement = null;
        $bestDist = PHP_INT_MAX;

        foreach ($elements as $elem) {
            $elemType = $elem['elem_type'] ?? 0;
            // 只查找子题类型（type=1）
            if ($elemType !== 1) {
                continue;
            }

            $elemLoc = $elem['elem_location'] ?? [];
            $elemPoints = $elemLoc['points'] ?? [];
            $elemX = $elemPoints[0]['x'] ?? ($elemLoc['left'] ?? 0);
            $elemY = $elemPoints[0]['y'] ?? ($elemLoc['top'] ?? 0);

            // 计算距离
            $dist = sqrt(pow($slotX - $elemX, 2) + pow($slotY - $elemY, 2));

            if ($dist < $bestDist) {
                $bestDist = $dist;
                $bestElement = $elem;
            }
        }

        if ($bestElement === null || $bestDist > 300) {
            return '';
        }

        // 提取子题文本
        $words = $bestElement['elem_word'] ?? [];
        $stem = '';
        foreach ($words as $w) {
            $stem .= $w['word'] ?? '';
        }

        return $stem ?: '';
    }

    /**
     * 用已提取的部分算式反向匹配 Paper Cut 中的更完整版本
     *
     * 例如：stem="66×3"，Paper Cut 中有 "200-66×3"，则返回 "200-66×3"
     *
     * @param string $partialStem 已提取的部分算式
     * @param int $slotY slot 的 Y 坐标
     * @return string 更完整的算式，无匹配则返回空
     */
    protected function enhanceStemFromPaperCut($partialStem, $slotY)
    {
        $paperCutQuestions = $this->paperCutResult['questions'] ?? [];
        if (empty($paperCutQuestions) || empty($partialStem)) {
            return '';
        }

        // 找到 slot Y 坐标所属的大题（使用 points 精确计算区域）
        foreach ($paperCutQuestions as $pq) {
            $location = $pq['location'] ?? [];
            $pqY = 0;
            $pqBottom = 0;

            $points = $location['points'] ?? [];
            if (!empty($points) && is_array($points) && count($points) >= 2) {
                $yValues = [];
                foreach ($points as $pt) {
                    if (isset($pt['y'])) {
                        $yValues[] = (int)$pt['y'];
                    }
                }
                if (!empty($yValues)) {
                    $pqY = min($yValues);
                    $pqBottom = max($yValues);
                }
            }
            if ($pqY === 0 && $pqBottom === 0) {
                $pqY = $location['y'] ?? ($location['top'] ?? 0);
                $pqBottom = $pqY + ($location['height'] ?? 200);
            }

            if ($slotY < $pqY - 50 || $slotY > $pqBottom + 200) {
                continue;
            }

            $sectionStem = $pq['stem'] ?? ($pq['content'] ?? '');
            if (empty($sectionStem)) {
                continue;
            }

            // 从大题文本中提取所有子算式
            $pattern = '/([\d()（）]+\s*[×xX*÷\-\+]\s*[\d()（）]+(?:\s*[×xX*÷\-\+]\s*[\d()（）]+)*(?:\s*[=＝]\s*[\d()（）]+)?)/u';
            if (!preg_match_all($pattern, $sectionStem, $matches)) {
                continue;
            }

            foreach ($matches[1] as $formula) {
                $formula = preg_replace('/\s+/', '', $formula);
                // 检查这个子算式是否包含 partialStem 且更长
                if (mb_strlen($formula) > mb_strlen($partialStem) && mb_strpos($formula, $partialStem) !== false) {
                    return $formula;
                }
            }
        }

        return '';
    }

    /**
     * 根据 slot Y 坐标找到所属 Paper Cut 大题的完整题干
     *
     * @param int $slotY slot 的 Y 坐标
     * @return string 完整大题文本
     */
    protected function findFullSectionStem($slotY)
    {
        $paperCutQuestions = $this->paperCutResult['questions'] ?? [];
        if (empty($paperCutQuestions)) {
            return '';
        }

        $bestStem = '';
        $bestOverlap = 0;

        foreach ($paperCutQuestions as $pq) {
            // 从 location 中提取 Y 坐标范围
            $pqY = 0;
            $pqBottom = 0;
            $location = $pq['location'] ?? [];

            // 优先使用 points 计算精确的 Y 范围
            $points = $location['points'] ?? [];
            if (!empty($points) && is_array($points) && count($points) >= 2) {
                $yValues = [];
                foreach ($points as $pt) {
                    if (isset($pt['y'])) {
                        $yValues[] = (int)$pt['y'];
                    }
                }
                if (!empty($yValues)) {
                    $pqY = min($yValues);
                    $pqBottom = max($yValues);
                }
            }

            // 回退到简单的 x/y 格式
            if ($pqY === 0 && $pqBottom === 0) {
                $pqY = $location['y'] ?? ($location['top'] ?? 0);
                $pqBottom = $pqY + ($location['height'] ?? 300);
            }

            // 计算重叠区域大小（slotY 作为单点在 [pqY, pqBottom] 范围内）
            $overlap = 0;
            if ($slotY >= $pqY - 50 && $slotY <= $pqBottom + 300) {
                // Y 距离越近，重叠分越高
                if ($slotY >= $pqY && $slotY <= $pqBottom) {
                    $overlap = 1000; // 完全在区域内，最高优先级
                } else {
                    $distance = min(abs($slotY - $pqY), abs($slotY - $pqBottom));
                    $overlap = max(0, 500 - $distance);
                }
            }

            if ($overlap > $bestOverlap) {
                // 优先使用 content（包含子题），回退到 stem
                $stem = $pq['content'] ?? ($pq['stem'] ?? '');
                if (!empty($stem) && mb_strlen($stem) > 20) {
                    $bestStem = $stem;
                    $bestOverlap = $overlap;
                }
            }
        }

        return $bestStem;
    }

    /**
     * 验证 fullSectionStem 与 reason 的语义一致性
     * 当 reason 被识别为应用题时，检查 reason 中的关键数字和关键词是否出现在 fullSectionStem 中
     * 如果不匹配，说明 Y 坐标匹配到了错误的区域
     *
     * @param string $fullSectionStem Paper Cut Y坐标匹配到的完整题干
     * @param string $reason 批改API返回的批改原因
     * @return bool true=语义一致，false=不一致（应跳过此匹配）
     */
    protected function isStemSemanticallyConsistent($fullSectionStem, $reason)
    {
        if (empty($fullSectionStem) || empty($reason)) {
            return true; // 信息不足时不拦截
        }

        // 从 reason 中提取2-4位数字（排除分数标记如 (2分)）
        $reasonNumbers = [];
        if (preg_match_all('/(?<!\()\b(\d{2,4})\b(?!分\))/u', $reason, $numMatches)) {
            $reasonNumbers = array_unique($numMatches[1]);
        }

        // 从 reason 中提取应用题相关关键词
        $appKeywords = ['千克', '元', '米', '省钱', '更便宜', '卖出', '买了', '共卖', '每天',
                        '每种', '付费', '团购', '直播', '自助餐', '相差', '还剩', '一共'];
        $reasonKeywords = [];
        foreach ($appKeywords as $kw) {
            if (mb_strpos($reason, $kw) !== false) {
                $reasonKeywords[] = $kw;
            }
        }

        // 至少需要有一些线索来做验证
        if (empty($reasonNumbers) && empty($reasonKeywords)) {
            return true;
        }

        $matchScore = 0;
        $totalChecks = 0;

        // 检查数字匹配
        foreach ($reasonNumbers as $num) {
            $totalChecks++;
            if (mb_strpos($fullSectionStem, $num) !== false) {
                $matchScore++;
            }
        }

        // 检查关键词匹配
        foreach ($reasonKeywords as $kw) {
            $totalChecks++;
            if (mb_strpos($fullSectionStem, $kw) !== false) {
                $matchScore++;
            }
        }

        // 如果有超过一半的线索匹配，认为一致
        // 如果一个都不匹配，认为不一致
        if ($totalChecks > 0 && $matchScore === 0) {
            return false;
        }

        return true;
    }

    /**
     * 通过语义匹配从 Paper Cut 大题中找到应用题题干
     *
     * 当 Y 坐标匹配失败时（批改API和切题API的Y坐标尺度不同），
     * 通过分析 reason 中的关键数字/关键词，与 paper cut 大题的 content 进行交叉验证。
     *
     * @param string $reason 批改理由（含生活场景关键词，已确认是应用题）
     * @return string 匹配到的完整应用题题干，空字符串表示未找到
     */
    protected function findApplicationStemBySemantics($reason)
    {
        $paperCutQuestions = $this->paperCutResult['questions'] ?? [];
        if (empty($paperCutQuestions)) {
            return '';
        }

        // 从 reason 中提取关键数字（2-4位数字，用于匹配）
        $reasonNumbers = [];
        if (preg_match_all('/(\d{2,4})/u', $reason, $numMatches)) {
            $reasonNumbers = array_unique($numMatches[1]);
        }

        // 应用题候选：content 中包含标点符号≥3且长度>40字的大题
        $candidates = [];
        foreach ($paperCutQuestions as $pq) {
            $content = $pq['content'] ?? ($pq['stem'] ?? '');
            if (empty($content)) {
                continue;
            }

            $punctCount = preg_match_all('/[，。、！？；：,]/u', $content);
            $hasAppKeyword = preg_match('/共卖出|共买了?|更省钱|哪种|还剩|相差|一共|每[天个只箱千克元]|多少[钱千克米元个]|付费|直播|团购|自助餐|卖出/u', $content);

            if ((mb_strlen($content) > 40 && $punctCount >= 3) || ($hasAppKeyword && mb_strlen($content) > 30)) {
                $candidates[] = [
                    'content' => $content,
                    'pq' => $pq,
                ];
            }
        }

        if (empty($candidates)) {
            return '';
        }

        // 如果只有一个候选，直接返回
        if (count($candidates) === 1) {
            return $candidates[0]['content'];
        }

        // 多个候选时，通过 reason 中的数字与 content 的交叉匹配来选择最佳
        $bestContent = '';
        $bestScore = 0;

        foreach ($candidates as $candidate) {
            $content = $candidate['content'];
            $score = 0;

            // 计算数字重叠度：reason中的数字有多少出现在content中
            foreach ($reasonNumbers as $num) {
                // 避免匹配到分数(如(8分)、(10分)、(5分))
                if (preg_match('/\(\d+\s*分\)/u', $num)) {
                    continue;
                }
                if (mb_strpos($content, $num) !== false) {
                    $score += 2; // 每个匹配的数字+2分
                }
            }

            // 额外关键词匹配加分
            $keywordMatches = 0;
            $appKeywords = ['千克', '元', '米', '省钱', '更便宜', '卖出', '买了', '共卖', '每天', '每种', '付费'];
            foreach ($appKeywords as $kw) {
                if (mb_strpos($reason, $kw) !== false && mb_strpos($content, $kw) !== false) {
                    $keywordMatches++;
                    $score += 3;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestContent = $content;
            }
        }

        // 至少有1个数字匹配才算有效
        if ($bestScore >= 2) {
            return $bestContent;
        }

        // 回退：返回最后一个候选（通常是最后的大题=应用题区域）
        return $candidates[count($candidates) - 1]['content'];
    }

    /**
     * 判断reason是否描述的是应用题（而非纯计算题）
     *
     * 应用题的reason通常包含"更省钱"、"前台付款"、"网络团购"、
     * "直播"、"卖出"、"买了"等生活场景关键词，
     * 而非单纯的"经计算85×7=595"等计算描述。
     *
     * @param string $reason 批改理由
     * @return bool
     */
    protected function isApplicationQuestionFromReason($reason)
    {
        if (empty($reason)) {
            return false;
        }

        // 应用题特征关键词（生活场景词汇，不会出现在纯计算题的reason中）
        $appKeywords = [
            '更省钱', '更便宜', '更贵', '更划算',
            '前台付款', '网络团购', '团购',
            '直播', '直播间', '卖出', '共卖出',
            '买了', '共买了', '共买',
            '超市', '商店', '商店',
            '多少元', '多少钱', '多少千克', '多少米',
            '平均每', '每天', '每小时', '每分钟',
            '还剩', '剩下', '相差',
            '比.*多', '比.*少',
            '哪种.*更', '选择.*更',
            '付费方式', '付费',
            '总价', '单价',
            '千克', '元', '米', '千米',
        ];

        foreach ($appKeywords as $keyword) {
            if (mb_strpos($reason, $keyword) !== false) {
                return true;
            }
        }

        // 正则匹配更多应用题模式
        $appPatterns = [
            '/两种.+?方式/u',           // "两种付费方式"
            '/更.+?(?:省钱|便宜|划算)/u', // "更省钱"
            '/一共.+?\d+/u',            // "一共XXX"
            '/需要.+?\d+/u',            // "需要XXX"
        ];

        foreach ($appPatterns as $pattern) {
            if (preg_match($pattern, $reason)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 从reason中提取题目（算式）
     *
     * @param string $reason
     * @return string
     */
    protected function extractStemFromReason($reason)
    {
        if (empty($reason)) {
            return '';
        }

        // 预处理：将中文运算符替换为标准符号
        $normalized = str_replace(['乘', '除', '加', '减'], ['×', '÷', '+', '-'], $reason);

        $patterns = [
            // "题目为XX" 格式 → 提取算式部分
            '/题目为(\d+\s*[×xX*÷\-\+]\s*[\d()（）]+\s*(?:[×xX*÷\-\+]\s*[\d()（）]+)*)/u',
            // "该题为XX的计算题" 格式
            '/该题为(\d+\s*[×xX*÷\-\+]\s*[\d()（）]+\s*(?:[×xX*÷\-\+]\s*[\d()（）]+)*)/u',
            // "识别到作答为XX的竖式计算过程" 格式
            '/作答为(\d+\s*[×xX*÷\-\+]\s*[\d()（）]+\s*(?:[×xX*÷\-\+]\s*[\d()（）]+)*)/u',
            // "计算XX" 格式（如 "计算22×6×4，先算..."）
            '/计算(\d+\s*[×xX*÷\-\+]\s*[\d()（）]+\s*(?:[×xX*÷\-\+]\s*[\d()（）]+)*)/u',
            // "经计算原式XX" 格式
            '/经计算原式(\d+\s*[×xX*÷\-\+]\s*[\d()（）]+\s*(?:[×xX*÷\-\+]\s*[\d()（）]+)*)/u',
            // "第一步XX计算" 格式（如 "识别作答第一步336+120计算错误"）
            '/第一步([\d()（）]+\s*[×xX*÷\-\+]\s*[\d()（）]+(?:\s*[×xX*÷\-\+]\s*[\d()（）]+)*)/u',
            // "列出算式XX" 格式
            '/列出算式([^，。]+)/u',
            // 完整数学算式（带等号和结果）
            '/(\d+\s*[×xX*÷\-\+]\s*[\d()（）]+\s*(?:[×xX*÷\-\+]\s*[\d()（）]+)*\s*[=＝]\s*[\d()（）]+)/u',
            // 简单除法算式
            '/除法算式(\d+[÷×x\*]\d+(?:[=\-]\d+)?)中/u',
            '/(\d+[÷×x\*]\d+(?:[=\-]\d+)?)中/u',
            '/算式(\d+[÷×x\*]\d+(?:[=\-]\d+)?)/u',
            '/(\d+\s*[÷×]\s*\d+\s*[=\-]\s*\d+)/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized, $matches)) {
                $stem = preg_replace('/\s+/', '', $matches[1]);
                if (!empty($stem) && preg_match('/\d/', $stem)) {
                    return $stem;
                }
            }
        }

        return '';
    }

    /**
     * 从reason中提取学生答案
     *
     * @param string $reason
     * @return string
     */
    protected function extractStudentAnswerFromReason($reason)
    {
        if (empty($reason)) {
            return '';
        }

        $patterns = [
            // === 新增：Python 算法高优先级模式 ===
            '/用户将[^\s，。]*写为\s*([^\s，。]+)/u',               // "用户将减号写为加号"
            '/用户结果[为:：]\s*([^\s，。]+)/u',                    // "用户结果为2"
            // === 原有模式 ===
            '/用户填写的结果?\s*[:：为是]?\s*([^\s，。,.；;！!？?\n]{1,50})/u',
            '/用户作答为([^，。；，。是\d]+)/u',
            '/作答为([^，。；，。是\d]+)/u',
            '/用户填写([^，。；，。是\d]+)/u',
            '/用户选([A-Za-z\d])/u',
            '/商为(\d+)/u',
            '/被除数为(\d+)/u',
            '/除数为(\d+)/u',
            '/结果为(\d+)/u',
            // "作答结果正确/错误" → 需从等号后提取最终结果（脱式计算场景）
            '/[=＝]\s*(\d+)\s*[,，]\s*作答结果/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $reason, $matches)) {
                // 如果是双捕获组（最后一个等号模式），返回等号后的值
                if (count($matches) >= 3) {
                    return trim($matches[2]);
                }
                return trim($matches[1]);
            }
        }

        // 回退策略：从reason中找最后一个 "数=数" 的等号后值（脱式计算的最终结果）
        // 如 "66×3=198，200-198=2" → 提取2
        if (preg_match_all('/(\d+)\s*[=＝]\s*(\d+)/u', $reason, $allMatches)) {
            $lastEq = count($allMatches[1]) - 1;
            if ($lastEq >= 0) {
                return trim($allMatches[2][$lastEq]);
            }
        }

        return '';
    }

    /**
     * 从reason中提取正确答案
     *
     * @param string $reason
     * @return string
     */
    protected function extractCorrectAnswerFromReason($reason)
    {
        if (empty($reason)) {
            return '';
        }

        $patterns = [
            // === 新增：Python 算法高优先级模式 ===
            '/经计算[^\s=]*[=＝]\s*(\d+)/u',                     // "经计算85×7=595"
            '/计算结果[为:：]\s*(\d+)/u',                         // "计算结果为790"
            '/答案为\s*([^\s，。]+)/u',                           // "答案为384千克"
            '/共卖出\s*(\d+)\s*千克/u',                           // "共卖出384千克"
            '/共买了?\s*(\d+)\s*千克/u',                          // "共买/共买了384千克"
            // === 原有模式 ===
            '/正确(?:答案|结果)(?:为|:|：|\s*)([^\s，。；，。]+?)(?:，|。|$)/u',
            '/正确结果为(\d+)/u',
            '/正确(?:和|结果)应为(\d+)/u',
            '/商应为(\d+)/u',
            '/结果应为(\d+)/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $reason, $matches)) {
                $answer = trim($matches[1]);
                if (!in_array($answer, ['一致', '不符', '错误', '正确', '判定'])) {
                    // 检查reason中是否有更靠后的"结果XXX正确"（脱式计算最终结果）
                    if (preg_match_all('/结果\s*(\d+)\s*正确/u', $reason, $resultMatches)) {
                        foreach ($resultMatches[1] as $finalResult) {
                            $finalResult = trim($finalResult);
                            if (is_numeric($finalResult) && is_numeric($answer)) {
                                $posFinal = mb_strpos($reason, '结果' . $finalResult . '正确');
                                $posCurrent = mb_strpos($reason, $answer);
                                if ($posFinal !== false && $posCurrent !== false && $posFinal > $posCurrent) {
                                    $answer = $finalResult;
                                }
                            }
                        }
                    }
                    return $answer;
                }
            }
        }

        // 回退策略：与 extractStudentAnswerFromReason 相同，取最后一个等号后的值
        // 因为对于"作答结果正确"的场景，正确答案 = 最终计算结果
        if (preg_match('/作答结果正确/u', $reason)) {
            if (preg_match_all('/(\d+)\s*[=＝]\s*(\d+)/u', $reason, $allMatches)) {
                $lastEq = count($allMatches[1]) - 1;
                if ($lastEq >= 0) {
                    return trim($allMatches[2][$lastEq]);
                }
            }
        }

        return '';
    }

    /**
     * 查找slot附近的括号内容（作为学生答案）
     *
     * @param float $slotX
     * @param float $slotY
     * @param array $docLines
     * @return string
     */
    protected function findBracketContentNearSlot($slotX, $slotY, $docLines)
    {
        foreach ($docLines as $line) {
            $lineTop = $line['top'] ?? 0;
            $lineLeft = $line['left'] ?? 0;

            // 在slot附近
            $yDist = abs($slotY - $lineTop);
            $xDist = abs($slotX - $lineLeft);

            if ($yDist > 100 || $xDist > 200) {
                continue;
            }

            $text = $line['text'] ?? '';

            // 匹配括号内容
            if (preg_match('/[（(]([^）)]+)[）)]/u', $text, $matches)) {
                $content = trim($matches[1]);
                if (!empty($content) && mb_strlen($content) <= 20) {
                    return $content;
                }
            }
        }

        return '';
    }

    /**
     * 查找slot附近的handwriting区域内容
     *
     * @param float $slotX
     * @param float $slotY
     * @param array $cutElements
     * @return string
     */
    protected function findHandwritingNearSlot($slotX, $slotY, $cutElements)
    {
        foreach ($cutElements as $elem) {
            $location = $elem['location'] ?? [];
            $points = $location['points'] ?? [];
            if (empty($points)) {
                continue;
            }

            $elemX = $points[0]['x'] ?? 0;
            $elemY = $points[0]['y'] ?? 0;

            $dist = abs($slotX - $elemX) + abs($slotY - $elemY);

            if ($dist < 100 && ($elem['is_handwriting'] ?? false)) {
                return $elem['text'] ?? '';
            }
        }

        return '';
    }

    /**
     * 从文档解析获取正确答案
     *
     * @param string $reason
     * @param array $docLines
     * @return string
     */
    protected function findCorrectAnswerFromDoc($reason, $docLines)
    {
        // 查找与reason中关键词相关的行
        // 例如：如果reason提到"商为3"，找包含"商为3"或"=3"的行

        if (preg_match('/商为(\d+)/', $reason, $matches)) {
            $targetNum = $matches[1];
            foreach ($docLines as $line) {
                $text = $line['text'] ?? '';
                if (strpos($text, '=' . $targetNum) !== false
                    || strpos($text, '= ' . $targetNum) !== false) {
                    // 提取等号右边的部分
                    if (preg_match('/[=＝]\s*(\d+)/', $text, $m)) {
                        return $m[1];
                    }
                }
            }
        }

        return '';
    }

    /**
     * 确定题目类型
     *
     * @param string $stem
     * @param array $options
     * @param array $elements
     * @return string
     */
    protected function determineQuestionType($stem, $options, $elements, $matchedSource = '')
    {
        // 有选项 -> 选择题
        if (!empty($options)) {
            return '选择题';
        }

        // 应用题特征：题干长文本（>40字）且来自 Paper Cut 大题完整段落
        // 应用题文本通常包含多个句子和标点，如"小明去超市买了3箱苹果..."
        if (!empty($matchedSource) && ($matchedSource === 'paper_cut_full_section' || $matchedSource === 'paper_cut_enhanced')) {
            if (mb_strlen($stem) > 40) {
                return '应用题';
            }
            // 即使长度不够，但包含典型应用题关键词且来自Paper Cut大题，也判定为应用题
            $appKeywordsWide = '/共卖出|共买了?|更省钱|哪种|还剩|相差|一共|每[天个只箱千克元]|多少[钱千克米元个]/u';
            if (preg_match($appKeywordsWide, $stem) && mb_strlen($stem) > 20) {
                return '应用题';
            }
        }
        // 额外判断：题干包含典型应用题关键词且长度足够
        if (mb_strlen($stem) > 40) {
            $appKeywords = '/共有|一共|剩下|多少|比.*多|比.*少|每.*有|平均|花了|单价|总价|距离|速度|时间|面积|周长/u';
            if (preg_match($appKeywords, $stem)) {
                return '应用题';
            }
        }

        // 计算题特征：题干以算式为主（纯算式或"计算XX"格式）
        // 判断方法：去除空格后，数字+运算符+等号+括号 占比超过60%
        if (!empty($stem)) {
            $cleanStem = preg_replace('/\s+/', '', $stem);
            $totalLen = mb_strlen($cleanStem);
            if ($totalLen > 0 && $totalLen <= 80) {
                // 统计算式字符数量（数字、运算符、等号、括号、小数点）
                $calcChars = preg_replace('/[^\d+\-×xX*÷=＝()（）.．]/u', '', $cleanStem);
                $calcRatio = mb_strlen($calcChars) / $totalLen;
                if ($calcRatio >= 0.6) {
                    return '计算题';
                }
            }
        }

        // 有关键词 -> 相应题型
        if (preg_match('/计算|求|运算/u', $stem)) {
            return '计算题';
        }
        if (preg_match('/证明|求证/u', $stem)) {
            return '证明题';
        }
        if (preg_match('/解答|作答/u', $stem)) {
            return '解答题';
        }

        // 有子题元素 -> 综合题
        $hasSubQuestion = false;
        foreach ($elements as $elem) {
            if (($elem['type_code'] ?? 0) === self::TYPE_SUB_QUESTION) {
                $hasSubQuestion = true;
                break;
            }
        }
        if ($hasSubQuestion) {
            return '综合题';
        }

        // 默认 -> 填空题
        return '填空题';
    }

    /**
     * 获取类型代码
     *
     * @param string $type
     * @return int
     */
    protected function getTypeCode($type)
    {
        $map = [
            '填空题' => 2,
            '选择题' => 3,
            '计算题' => 4,
            '解答题' => 5,
            '证明题' => 6,
            '综合题' => 7,
            '应用题' => 8,
            '竖式计算' => 9,
        ];

        return $map[$type] ?? 0;
    }

    /**
     * 将题干格式化为Markdown
     *
     * @param string $stem
     * @return string
     */
    protected function formatStemAsMarkdown($stem)
    {
        if (empty($stem)) {
            return '';
        }

        // 基础清理
        $markdown = trim($stem);

        // 清理题号前缀（如 "1."、"2."、"一、"、"二．" 等）
        $markdown = preg_replace('/^[一二三四五六七八九十]+[、、．.．]\s*/u', '', $markdown);
        $markdown = preg_replace('/^\d+[、、．.．]\s*/u', '', $markdown);

        // 清理分值标记（如 "(5分)"、"（10分）"、"5分"）
        // 右括号可选，以处理 API 返回不完整的情况
        $markdown = preg_replace('/[（(]\s*\d+\s*分\s*[）)]?/u', '', $markdown);
        $markdown = preg_replace('/^\d+\s*分\s*/u', '', $markdown);

        // 保留算式的原始格式
        // 将 × 替换为 \times（如果需要LaTeX格式）
        // 这里保持原样，因为显示时可能需要原文

        return trim($markdown);
    }

    /**
     * 分类元素
     *
     * @param array $elements
     * @return array
     */
    protected function categorizeElements($elements)
    {
        $categorized = [
            'stem' => 0,
            'option' => 0,
            'answer' => 0,
            'sub_question' => 0,
        ];

        foreach ($elements as $elem) {
            $typeCode = $elem['type_code'] ?? 0;
            switch ($typeCode) {
                case self::TYPE_STEM:
                    $categorized['stem']++;
                    break;
                case self::TYPE_OPTION:
                    $categorized['option']++;
                    break;
                case self::TYPE_ANSWER:
                    $categorized['answer']++;
                    break;
                case self::TYPE_SUB_QUESTION:
                    $categorized['sub_question']++;
                    break;
            }
        }

        return $categorized;
    }

    /**
     * 按位置排序slots
     *
     * @param array $slots
     * @return array
     */
    protected function sortSlotsByPosition($slots)
    {
        usort($slots, function($a, $b) {
            $yDiff = abs(($a['location']['y'] ?? 0) - ($b['location']['y'] ?? 0));
            if ($yDiff > 50) {
                return ($a['location']['y'] ?? 0) - ($b['location']['y'] ?? 0);
            }
            return ($a['location']['x'] ?? 0) - ($b['location']['x'] ?? 0);
        });

        return $slots;
    }

    /**
     * 生成千帆大模型分析
     *
     * @param string $subject
     * @param int $gradeLevel
     * @return array
     */
    protected function generateQianfanAnalysis($subject, $gradeLevel)
    {
        if (empty($this->slots)) {
            return ['success' => false, 'analysis' => []];
        }

        // 构造提示词
        $questionsText = [];
        foreach ($this->slots as $slot) {
            $questionsText[] = sprintf(
                "第%d题(%s): %s\n学生答案: %s\n正确答案: %s\n批改: %s",
                $slot['num'],
                $slot['type'],
                $slot['stem'] ?: $slot['content'],
                $slot['student_answer'] ?: '无',
                $slot['correct_answer'] ?: '无',
                $slot['is_correct'] === true ? '正确' : ($slot['is_correct'] === false ? '错误' : '未知')
            );
        }

        $prompt = sprintf(
            "你是数学教师，正在分析学生作业。\n\n科目: %s 年级: %d\n\n学生答题情况:\n%s\n\n请为每道错题生成简要的解题分析（50字以内），格式:\n[分析X]: 你的解题思路...",
            $subject,
            $gradeLevel,
            implode("\n\n", $questionsText)
        );

        try {
            $qianfanService = new QianfanService();
            $response = $qianfanService->chat($prompt);

            // 解析响应
            $analysis = [];
            if (preg_match_all('/\[分析(\d+)\]:\s*(.+?)(?=\n|$)/u', $response, $matches)) {
                foreach ($matches[1] as $idx => $num) {
                    $analysis[intval($num)] = trim($matches[2][$idx]);
                }
            }

            return [
                'success' => true,
                'analysis' => $analysis,
                'raw_response' => $response,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'analysis' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * 注入千帆分析结果到slots
     */
    protected function injectQianfanAnalysis()
    {
        $analysis = $this->qianfanResult['analysis'] ?? [];

        foreach ($this->slots as &$slot) {
            $num = $slot['num'];
            if (isset($analysis[$num])) {
                $slot['analysis'] = $analysis[$num];
            }
        }
    }

    /**
     * 计算统计信息
     */
    protected function calculateSummary()
    {
        $total = count($this->slots);
        $correct = 0;
        $wrong = 0;
        $unanswered = 0;

        foreach ($this->slots as $slot) {
            $result = $slot['correct_result'] ?? 0;
            if ($result === self::CORRECT_RIGHT) {
                $correct++;
            } elseif ($result === self::CORRECT_WRONG) {
                $wrong++;
            } elseif ($result === self::CORRECT_UNANSWERED) {
                $unanswered++;
            }
        }

        $this->summary = [
            'total' => $total,
            'correct' => $correct,
            'wrong' => $wrong,
            'unanswered' => $unanswered,
            'accuracy' => $total > 0 ? round($correct / $total * 100, 1) : 0,
        ];

        $this->slotCount = $total;
    }

    /**
     * 构建标准输出
     *
     * @return array
     */
    protected function buildStandardResult()
    {
        // 在每个 slot 中确保包含 solution_approach 字段
        $enrichedSlots = [];
        foreach ($this->slots as $slot) {
            $slot['solution_approach'] = $slot['solution_approach'] ?? $slot['reason'] ?? '';
            $enrichedSlots[] = $slot;
        }

        return [
            'version' => '1.0',
            'generated_at' => date('Y-m-d H:i:s'),
            'slot_count' => $this->slotCount,
            'slots' => $enrichedSlots,
            'summary' => $this->summary,
            'api_success_flags' => $this->apiSuccessFlags,
        ];
    }

    /**
     * 保存到数据库
     *
     * @param string $taskId
     * @param array $standardResult
     */
    public function saveToDatabase($taskId, $standardResult)
    {
        $tableName = Task::getTableName();

        $apiFlags = $this->apiSuccessFlags;
        $flagsString = implode(',', array_map(function($k, $v) {
            return $k . ':' . ($v ? 1 : 0);
        }, array_keys($apiFlags), array_values($apiFlags)));

        $updateData = [
            'standard_result' => json_encode($standardResult, JSON_UNESCAPED_UNICODE),
            'slot_count' => $this->slotCount,
            'fusion_status' => $this->fusionStatus,
            'fusion_error' => $this->fusionError,
            'api_success_flags' => $flagsString,
            'updated_at' => time(),
        ];

        // 保存原始API数据
        // 1. PaddleVL 文档解析原始数据 (raw_paddle_vl)
        if (isset($this->paddleVLResult['raw_result']) && is_array($this->paddleVLResult['raw_result'])) {
            $updateData['raw_paddle_vl'] = json_encode($this->paddleVLResult['raw_result'], JSON_UNESCAPED_UNICODE);
        }
        // 2. 批改原始数据 (raw_correct)
        if (isset($this->correctResult['raw_result']) && is_array($this->correctResult['raw_result'])) {
            $updateData['raw_correct'] = json_encode($this->correctResult['raw_result'], JSON_UNESCAPED_UNICODE);
        }
        // 3. 试卷切题原始数据 (raw_paper_cut)
        if (isset($this->paperCutResult['raw_result']) && is_array($this->paperCutResult['raw_result'])) {
            $updateData['raw_paper_cut'] = json_encode($this->paperCutResult['raw_result'], JSON_UNESCAPED_UNICODE);
        }
        // 4. 文档分析原始数据 (raw_doc_analysis)
        if (isset($this->docAnalysisResult['raw_result']) && is_array($this->docAnalysisResult['raw_result'])) {
            $updateData['raw_doc_analysis'] = json_encode($this->docAnalysisResult['raw_result'], JSON_UNESCAPED_UNICODE);
        }

        if ($this->fusionStatus === self::FUSION_COMPLETED) {
            $updateData['status'] = Task::STATUS_COMPLETED;
            $updateData['completed_at'] = time();
        } elseif ($this->fusionStatus === self::FUSION_FAILED) {
            $updateData['status'] = Task::STATUS_FAILED;
        }

        try {
            Yii::$app->db->createCommand()
                ->update($tableName, $updateData, ['task_id' => $taskId])
                ->execute();

            Yii::info("数据融合结果已保存到数据库: {$taskId}，raw_correct长度: " . strlen($updateData['raw_correct'] ?? ''), 'tutor');
        } catch (\Exception $e) {
            Yii::error("保存融合结果失败: " . $e->getMessage(), 'tutor');
        }
    }

    /**
     * 图片转Base64
     *
     * @param string $imagePath
     * @return string
     */
    protected function imageToBase64($imagePath)
    {
        if (preg_match('/^https?:\/\//i', $imagePath)) {
            // HTTP URL
            $ch = curl_init($imagePath);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            $data = curl_exec($ch);
            curl_close($ch);
        } else {
            // 本地文件
            $data = file_get_contents($imagePath);
        }

        return base64_encode($data);
    }

    /**
     * 简化融合：只使用批改API结果
     *
     * 用于批改API成功但其他API失败的情况
     *
     * @param string $taskId
     * @param array $correctResult
     * @return array
     */
    public function fuseFromCorrectOnly($taskId, $correctResult)
    {
        $this->correctResult = $correctResult;
        $this->apiSuccessFlags = [
            'paddle_vl' => false,
            'paper_cut' => false,
            'correct' => $correctResult['success'] ?? false,
            'doc_analysis' => false,
            'qianfan' => false,
        ];

        // 只按批改slot生成slots
        $this->slots = $this->fuseBySlots();
        $this->calculateSummary();

        $standardResult = $this->buildStandardResult();
        $this->fusionStatus = self::FUSION_COMPLETED;

        if (!empty($taskId)) {
            $this->saveToDatabase($taskId, $standardResult);
        }

        return [
            'success' => $correctResult['success'] ?? false,
            'slots' => $this->slots,
            'summary' => $this->summary,
            'standard_result' => $standardResult,
            'api_success_flags' => $this->apiSuccessFlags,
            'fusion_status' => $this->fusionStatus,
            'errors' => [],
        ];
    }
    
    /**
     * 安全解码 raw_result，防止双重 JSON 编码
     * 
     * 当 raw_result 字段被 json_encode 了两次时，第一次 json_decode 后
     * raw_result 还是字符串而非数组，需要再解码一次。
     *
     * @param array|null &$data 引用传入的数据
     * @param string $field 要检查的字段名
     */
    protected function safeDecodeRawResult(&$data, $field = 'raw_result')
    {
        if ($data === null || !is_array($data)) {
            return;
        }
        if (isset($data[$field]) && is_string($data[$field])) {
            $decoded = json_decode($data[$field], true);
            if (is_array($decoded)) {
                Yii::info("{$field} 是双重JSON编码的字符串，已自动解码", 'tutor');
                $data[$field] = $decoded;
            }
        }
    }

    /**
     * 使用已获取的API结果进行融合（不重新调用API）
     * 
     * 这是简化后的融合方法，每个API成功后独立保存数据，
     * 最后调用此方法进行统一融合。
     *
     * @param string $taskId 任务ID
     * @param array|null $paddleResult PaddleVL文档解析结果
     * @param array|null $paperCutResult 试卷切题结果
     * @param array|null $correctResult 智能批改结果
     * @param array|null $docAnalysisResult 文档分析结果
     * @param array $options 配置选项
     * @return array
     */
    public function fuseWithResults($taskId, $paddleResult, $paperCutResult, $correctResult, $docAnalysisResult, $options = [])
    {
        $this->fusionStatus = self::FUSION_PROCESSING;
        $this->slots = [];
        $this->apiSuccessFlags = [];
        $errors = [];
        
        Yii::info("开始融合已保存的API结果，任务ID: {$taskId}", 'tutor');
        
        // 安全解码：防止 raw_result 是双重 JSON 编码的字符串
        $this->safeDecodeRawResult($correctResult, 'raw_result');
        $this->safeDecodeRawResult($paperCutResult, 'raw_result');
        $this->safeDecodeRawResult($docAnalysisResult, 'raw_result');
        $this->safeDecodeRawResult($paddleResult, 'raw_result');
        
        // 设置API结果
        // processSync 传入的是完整数据（包含 questions/all_lines 和 raw_result）
        // 需要提取 raw_result 供 saveToDatabase 使用
        if ($paddleResult !== null) {
            // 数据格式可能有三种:
            // 1. PaddleVLService::analyze() 的输出: {parsed, raw_result, success, pages, ...} — 直接使用
            // 2. 包装后的原始数据: {success: true, raw_result: {pages: [...]}} — 需要解析
            // 3. 百度 API 原始返回: {result: {pages: [...]}} — 需要解析
            
            if (isset($paddleResult['pages']) || (isset($paddleResult['raw_result']) && isset($paddleResult['success']))) {
                // 格式1: 已经是解析后的格式
                $this->paddleVLResult = $paddleResult;
            } elseif (isset($paddleResult['raw_result'])) {
                // 格式2: 包装格式，直接使用（PaddleVL 数据在 fuseBySlots 中通过 getMergedDocLines 间接使用，此处暂不深入解析）
                $this->paddleVLResult = $paddleResult;
            } else {
                // 格式3 或其他: 包装为标准格式
                $this->paddleVLResult = is_array($paddleResult) ? ['raw_result' => $paddleResult] : [];
            }
            $this->apiSuccessFlags['paddle_vl'] = $this->paddleVLResult['success'] ?? true;
        } else {
            $this->paddleVLResult = [];
            $this->apiSuccessFlags['paddle_vl'] = false;
        }
        
        if ($paperCutResult !== null) {
            // 数据格式可能有三种:
            // 1. parsePaperCutForAnalyze() 的输出: {success, questions, all_elements, raw_result, ...} — 直接使用
            // 2. 包装后的原始数据: {success: true, raw_result: {qus_result: [...]}} — 需要解析
            // 3. 百度 API 原始返回: {log_id, qus_result: [...]} — 需要解析
            
            if (isset($paperCutResult['questions']) && !empty($paperCutResult['questions'])) {
                // 格式1: 已经包含 questions，直接使用
                $this->paperCutResult = $paperCutResult;
            } elseif (isset($paperCutResult['raw_result']['qus_result'])) {
                // 格式2: raw_result 中有 qus_result，需要解析
                Yii::info("paperCutResult 为包装格式，需调用 parsePaperCutForAnalyze 解析", 'tutor');
                $this->paperCutResult = EduTutorService::parsePaperCutForAnalyze($paperCutResult['raw_result']);
            } elseif (isset($paperCutResult['qus_result'])) {
                // 格式3: 直接是百度 API 原始返回
                Yii::info("paperCutResult 为百度 API 原始格式，需调用 parsePaperCutForAnalyze", 'tutor');
                $this->paperCutResult = EduTutorService::parsePaperCutForAnalyze($paperCutResult);
            } else {
                // 其他格式，尝试作为包装格式处理
                $this->paperCutResult = isset($paperCutResult['raw_result']) 
                    ? $paperCutResult
                    : (is_array($paperCutResult) ? ['raw_result' => $paperCutResult] : []);
            }
            $this->apiSuccessFlags['paper_cut'] = $this->paperCutResult['success'] ?? true;
        } else {
            $this->paperCutResult = [];
            $this->apiSuccessFlags['paper_cut'] = false;
        }
        
        if ($correctResult !== null) {
            // 数据格式可能有三种:
            // 1. parseResult() 的输出: {success, questions, summary, raw_result, ...} — 直接使用
            // 2. 包装后的原始数据: {success: true, raw_result: {imageResults: [...]}} — 需要解析
            // 3. 百度 API 原始返回: {task_id, imageResults: [...]} — 需要解析
            
            if (isset($correctResult['questions']) && !empty($correctResult['questions'])) {
                // 格式1: 已经包含 questions，直接使用
                $this->correctResult = $correctResult;
            } elseif (isset($correctResult['raw_result']['imageResults'])) {
                // 格式2: raw_result 中有 imageResults，需要 parseResult
                Yii::info("correctResult 为包装格式，需调用 parseResult 解析 raw_result", 'tutor');
                $this->correctResult = BaiduCorrectionService::parseResult($correctResult['raw_result']);
            } elseif (isset($correctResult['imageResults'])) {
                // 格式3: 直接是百度 API 原始返回
                Yii::info("correctResult 为百度 API 原始格式，需调用 parseResult", 'tutor');
                $this->correctResult = BaiduCorrectionService::parseResult($correctResult);
            } else {
                // 其他格式，尝试作为包装格式处理
                $this->correctResult = isset($correctResult['raw_result']) 
                    ? $correctResult
                    : (is_array($correctResult) ? ['raw_result' => $correctResult] : []);
            }
            $this->apiSuccessFlags['correct'] = $this->correctResult['success'] ?? true;
        } else {
            $this->correctResult = [];
            $this->apiSuccessFlags['correct'] = false;
        }
        
        if ($docAnalysisResult !== null) {
            // 数据格式可能有三种:
            // 1. parseDocAnalysisText() 的输出: {success, all_lines, print_lines, handwriting_lines, raw_result, ...} — 直接使用
            // 2. 包装后的原始数据: {success: true, raw_result: {results: [...]}} — 需要解析
            // 3. 百度 API 原始返回: {log_id, results: [...]} — 需要解析
            
            if (isset($docAnalysisResult['all_lines']) && !empty($docAnalysisResult['all_lines'])) {
                // 格式1: 已经包含 all_lines，直接使用
                $this->docAnalysisResult = $docAnalysisResult;
            } elseif (isset($docAnalysisResult['raw_result']['results'])) {
                // 格式2: raw_result 中有 results，需要解析
                Yii::info("docAnalysisResult 为包装格式，需调用 parseDocAnalysisText 解析", 'tutor');
                $this->docAnalysisResult = EduTutorService::parseDocAnalysisText($docAnalysisResult['raw_result']);
            } elseif (isset($docAnalysisResult['results'])) {
                // 格式3: 直接是百度 API 原始返回
                Yii::info("docAnalysisResult 为百度 API 原始格式，需调用 parseDocAnalysisText", 'tutor');
                $this->docAnalysisResult = EduTutorService::parseDocAnalysisText($docAnalysisResult);
            } else {
                // 其他格式，尝试作为包装格式处理
                $this->docAnalysisResult = isset($docAnalysisResult['raw_result']) 
                    ? $docAnalysisResult
                    : (is_array($docAnalysisResult) ? ['raw_result' => $docAnalysisResult] : []);
            }
            $this->apiSuccessFlags['doc_analysis'] = $this->docAnalysisResult['success'] ?? true;
        } else {
            $this->docAnalysisResult = [];
            $this->apiSuccessFlags['doc_analysis'] = false;
        }
        
        // 调试日志
        Yii::info("API数据格式: correctResult有questions=" . isset($this->correctResult['questions']) . ", correctResult有raw=" . isset($this->correctResult['raw_result']), 'tutor');
        
        // ============================================================
        // 检查是否有批改结果
        // ============================================================
        $correctQuestions = $this->correctResult['questions'] ?? [];
        
        if (empty($correctQuestions)) {
            $this->fusionStatus = self::FUSION_FAILED;
            $this->fusionError = '批改结果为空';
            Yii::warning("融合失败: 批改结果为空", 'tutor');
            return [
                'success' => false,
                'slots' => [],
                'summary' => $this->summary,
                'api_success_flags' => $this->apiSuccessFlags,
                'fusion_status' => $this->fusionStatus,
                'errors' => [$this->fusionError],
            ];
        }
        
        // ============================================================
        // 按slot进行数据融合
        // ============================================================
        $this->slots = $this->fuseBySlots();
        
        // ============================================================
        // 合并竖式计算的双slot
        // 竖式计算中，correct API将每道题的过程和结果拆成两个独立slot
        // ============================================================
        $this->slots = $this->mergeVerticalSlots();
        
        // ============================================================
        // 调用千帆大模型生成解题分析（如果有错题）
        // ============================================================
        $wrongCount = $this->summary['wrong'] ?? 0;
        if (!empty($this->slots) && $wrongCount > 0) {
            try {
                $subject = $options['subject'] ?? 'math';
                $gradeLevel = $options['grade_level'] ?? 7;
                $this->qianfanResult = $this->generateQianfanAnalysis($subject, $gradeLevel);
                $this->apiSuccessFlags['qianfan'] = $this->qianfanResult['success'] ?? false;
                $this->injectQianfanAnalysis();
            } catch (\Exception $e) {
                $this->apiSuccessFlags['qianfan'] = false;
                $errors[] = 'Qianfan: ' . $e->getMessage();
            }
        }
        
        // ============================================================
        // 计算统计信息
        // ============================================================
        $this->calculateSummary();
        
        // ============================================================
        // 构建标准输出
        // ============================================================
        $standardResult = $this->buildStandardResult();
        
        // 判断是否全部失败
        $allFailed = empty($this->slots);
        
        if ($allFailed) {
            $this->fusionStatus = self::FUSION_FAILED;
            $this->fusionError = '融合未生成有效结果';
        } else {
            $this->fusionStatus = self::FUSION_COMPLETED;
        }
        
        // 保存到数据库
        if (!empty($taskId)) {
            $this->saveToDatabase($taskId, $standardResult);
        }
        
        return [
            'success' => !$allFailed,
            'slots' => $this->slots,
            'summary' => $this->summary,
            'standard_result' => $standardResult,
            'api_success_flags' => $this->apiSuccessFlags,
            'fusion_status' => $this->fusionStatus,
            'errors' => $errors,
        ];
    }
}
