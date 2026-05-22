<?php

namespace addons\TutorPro\common\services;

use Yii;
use yii\base\Component;
use addons\TutorPro\common\models\Task;

/**
 * 数据融合服务 V2 - 标准化融合方案
 *
 * 核心策略：
 * 1. 以 paper_cut 大题为骨架（4个大题区域）
 * 2. correct slot 按 Y 坐标匹配到大题
 * 3. 竖式计算题：2个slot（过程+结果）合并为1道题
 * 4. 脱式计算/应用题：1个slot = 1道题
 *
 * @author TutorPro
 */
class DataFusionServiceV2 extends Component
{
    /**
     * 融合状态常量
     */
    const FUSION_PENDING = 'pending';
    const FUSION_PROCESSING = 'processing';
    const FUSION_COMPLETED = 'completed';
    const FUSION_FAILED = 'failed';

    /**
     * 批改结果常量
     */
    const CORRECT_RIGHT = 1;       // 正确
    const CORRECT_WRONG = 2;      // 错误
    const CORRECT_UNANSWERED = 3; // 未答
    const CORRECT_UNKNOWN = 0;     // 未知

    /**
     * 题型类型码映射
     */
    const TYPE_UNKNOWN = 0;
    const TYPE_CALC = '3';         // 计算题（竖式计算、脱式计算）
    const TYPE_APP = '5';          // 应用题
    const TYPE_FILL = '2';         // 填空题
    const TYPE_CHOICE = '1';       // 选择题

    /**
     * 题型名称映射
     */
    const TYPE_NAME_MAP = [
        '0' => '未知',
        '1' => '选择题',
        '2' => '填空题',
        '3' => '计算题',
        '4' => '解答题',
        '5' => '应用题',
    ];

    /**
     * 标准化融合结果字段
     */
    public $standardResult = '';
    public $questionCount = 0;
    public $slotCount = 0;
    public $fusionStatus = self::FUSION_PENDING;
    public $fusionError = '';
    public $apiSuccessFlags = [];

    /**
     * 融合后的题目数组
     * @var array
     */
    protected $questions = [];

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
     * 原始API数据
     */
    protected $paddleVLResult = null;
    protected $paperCutResult = null;
    protected $correctResult = null;
    protected $docAnalysisResult = null;
    
    /**
     * 原始 paper_cut qus_result 数组（用于 stem 映射）
     */
    protected $rawPaperCutQuestions = [];

    /**
     * 原始 paper_cut 顶层 questions 数组（包含 elements，用于子题题干X坐标匹配）
     */
    protected $rawPaperCutElements = [];

    /**
     * 题型名称映射表
     */
    protected $typeNameMap = [
        '0' => '未知',
        '1' => '选择题',
        '2' => '填空题',
        '3' => '计算题',
        '4' => '解答题',
        '5' => '应用题',
    ];

    /**
     * 执行标准化融合
     *
     * @param string $taskId 任务ID
     * @param array|null $paddleResult PaddleVL文档解析结果
     * @param array|null $paperCutResult 试卷切题结果
     * @param array|null $correctResult 智能批改结果
     * @param array|null $docAnalysisResult 文档分析结果
     * @param array $options 配置选项
     * @return array
     */
    public function fuse($taskId, $paddleResult, $paperCutResult, $correctResult, $docAnalysisResult, $options = [])
    {
        try {
        $this->fusionStatus = self::FUSION_PROCESSING;
        $this->questions = [];
        $this->apiSuccessFlags = [];
        $errors = [];

        Yii::info("开始V2数据融合，任务ID: {$taskId}", 'tutor');

        // ============================================================
        // 步骤1: 设置API数据
        // ============================================================
        $this->setApiResults($paddleResult, $paperCutResult, $correctResult, $docAnalysisResult);

        // ============================================================
        // 步骤2: 从 paper_cut 构建题目骨架
        // ============================================================
        $this->questions = $this->buildSkeletonFromPaperCut();

        if (empty($this->questions)) {
            $this->fusionStatus = self::FUSION_FAILED;
            $this->fusionError = '试卷切题结果为空，无法构建题目骨架';
            Yii::warning("融合失败: " . $this->fusionError, 'tutor');
            return $this->buildReturn(false, [], $errors);
        }

        // ============================================================
        // 步骤3: 从 correct 匹配批改结果
        // ============================================================
        $this->matchCorrectSlots();

        // ============================================================
        // 步骤4: 从 doc_analysis 补充OCR
        // ============================================================
        $this->enrichWithDocAnalysis();

        // ============================================================
        // 步骤5: 合并竖式计算的slot（核心逻辑）
        // ============================================================
        $this->mergeVerticalCalcSlots();

        // ============================================================
        // 步骤5.5: 为缺失stem的slot填充题干
        // ============================================================
        $this->fillMissingStems();

        // ============================================================
        // 步骤5.6: 通过X坐标匹配补充竖式计算子题题干（从 elements words[0].text）
        // ============================================================
        $this->matchSubStemsByXCoord();

        // ============================================================
        // 步骤5.7: 用 correct API type 修正题型判断
        // ============================================================
        $this->fixQuestionTypes();

        // ============================================================
        // 步骤5.7.5: 根据数学表达式重新排序 slot（解决 correct API 返回顺序与试卷顺序不一致的问题）
        // ============================================================
        $this->reorderSlotsByMathExpression();

        // ============================================================
        // 步骤5.8: 从 paper_cut 的 answer_elements 补充 student_answer
        // ============================================================
        $this->fillAnswersFromPaperCut();

        // ============================================================
        // 步骤5.9: 从 stem 计算 correct_answer（当 reason 中无答案时）
        // ============================================================
        $this->fillCorrectAnswersFromStem();

        // ============================================================
        // 步骤6: 计算汇总信息
        // ============================================================
        $this->calculateSummary();

        // ============================================================
        // 步骤7: 构建标准化输出
        // ============================================================
        $standardResult = $this->buildStandardResult();

        $this->fusionStatus = self::FUSION_COMPLETED;
        $this->questionCount = count($this->questions);

        // 保存到数据库
        if (!empty($taskId)) {
            $this->saveToDatabase($taskId, $standardResult);
        }

        return $this->buildReturn(true, $standardResult, $errors);
        
        } catch (\Exception $e) {
            $this->fusionStatus = self::FUSION_FAILED;
            $this->fusionError = '融合过程异常: ' . $e->getMessage();
            Yii::error("V2数据融合异常: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine(), 'tutor');
            Yii::error("堆栈跟踪: " . $e->getTraceAsString(), 'tutor');
            return $this->buildReturn(false, [], [$this->fusionError]);
        }
    }

    /**
     * 设置API结果数据
     */
    protected function setApiResults($paddleResult, $paperCutResult, $correctResult, $docAnalysisResult)
    {
        // PaddleVL
        if ($paddleResult !== null) {
            $this->paddleVLResult = isset($paddleResult['raw_result'])
                ? $paddleResult['raw_result']
                : (is_array($paddleResult) ? $paddleResult : []);
            $this->apiSuccessFlags['paddle_vl'] = true;
        } else {
            $this->paddleVLResult = [];
            $this->apiSuccessFlags['paddle_vl'] = false;
        }

        // PaperCut - raw_paper_cut 格式
        if ($paperCutResult !== null) {
            $rawData = $paperCutResult;
            if (isset($paperCutResult['raw_result'])) {
                $rawData = $paperCutResult['raw_result'];
            }
            // 保存顶层 questions（包含 elements 数据，用于子题题干X坐标匹配）
            if (isset($rawData['questions']) && is_array($rawData['questions'])) {
                $this->rawPaperCutElements = $rawData['questions'];
            }
            // 如果有 raw_response（百度API原始返回），优先使用
            if (isset($rawData['raw_response'])) {
                $this->paperCutResult = $rawData['raw_response'];
            } else {
                $this->paperCutResult = $rawData;
            }
            // 保存原始 qus_result 用于后续 stem 映射
            if (isset($this->paperCutResult['qus_result'])) {
                $this->rawPaperCutQuestions = $this->paperCutResult['qus_result'];
            }
            $this->apiSuccessFlags['paper_cut'] = true;
        } else {
            $this->paperCutResult = [];
            $this->apiSuccessFlags['paper_cut'] = false;
        }

        // Correct - raw_correct 格式
        if ($correctResult !== null) {
            $rawData = $correctResult;
            if (isset($correctResult['raw_result'])) {
                $rawData = $correctResult['raw_result'];
            }
            $this->correctResult = $rawData;
            $this->apiSuccessFlags['correct'] = true;
        } else {
            $this->correctResult = [];
            $this->apiSuccessFlags['correct'] = false;
        }

        // DocAnalysis
        if ($docAnalysisResult !== null) {
            $rawData = $docAnalysisResult;
            if (isset($docAnalysisResult['raw_result'])) {
                $rawData = $docAnalysisResult['raw_result'];
            }
            if (isset($rawData['raw_response'])) {
                $this->docAnalysisResult = $rawData['raw_response'];
            } else {
                $this->docAnalysisResult = $rawData;
            }
            $this->apiSuccessFlags['doc_analysis'] = true;
        } else {
            $this->docAnalysisResult = [];
            $this->apiSuccessFlags['doc_analysis'] = false;
        }

        Yii::info("V2 API数据设置完成: paper_cut=" . ($this->apiSuccessFlags['paper_cut'] ? 'Y' : 'N')
            . ", correct=" . ($this->apiSuccessFlags['correct'] ? 'Y' : 'N')
            . ", doc_analysis=" . ($this->apiSuccessFlags['doc_analysis'] ? 'Y' : 'N'), 'tutor');
    }

    /**
     * 步骤1: 从paper_cut构建题目骨架
     *
     * @return array
     */
    protected function buildSkeletonFromPaperCut()
    {
        $questions = [];
        $paperCut = $this->paperCutResult;

        if (empty($paperCut) || !isset($paperCut['qus_result'])) {
            Yii::warning("paper_cut数据格式异常，qus_result为空", 'tutor');
            return [];
        }

        // 试卷切割未完成，不构建骨架
        if (isset($paperCut['is_all_finished']) && $paperCut['is_all_finished'] === false) {
            Yii::warning("paper_cut API 批改未完成，跳过题目骨架构建", 'tutor');
            return [];
        }

        $qusResults = $paperCut['qus_result'];
        Yii::info("paper_cut 识别到 " . count($qusResults) . " 个题目区域", 'tutor');

        foreach ($qusResults as $index => $q) {
            $stemText = $q['elem_text']['stem_text'] ?? '';

            // 提取题号
            $questionNum = $this->extractQuestionNum($stemText);

            // 清理题干（去除题号和分值）
            $cleanStem = $this->cleanStem($stemText);

            // 提取分值
            $score = $this->extractScore($stemText);

            // 提取题型
            $typeCode = $q['qus_type'] ?? '0';
            $typeName = $this->typeNameMap[$typeCode] ?? '未知';

            // 关键词检测：如果题干包含应用题关键词，且当前题型是计算题，则强制修正为应用题
            $hasApplicationKeyword = false;
            
            // 1) 固定标题关键词（如"应用题一""解决问题二"等）
            $titleKeywords = [
                '应用题', '解决问题', '列式计算', '实际应用', '生活实际',
                '应用题一', '应用题二', '解决问题一', '解决问题二',
            ];
            foreach ($titleKeywords as $kw) {
                if (strpos($stemText, $kw) !== false) {
                    $hasApplicationKeyword = true;
                    break;
                }
            }
            
            // 2) 题干内容关键词（正则匹配，覆盖常见应用题特征词）
            if (!$hasApplicationKeyword && mb_strlen($stemText) > 10) {
                $contentPattern = '/共有|一共|剩下|多少|比.*多|比.*少|每.*有|平均|花了|单价|总价|距离|速度|时间|面积|周长|千克|克|米|厘米|元|角|分|卖出|买入|还剩|一共.*个|总共|合计|倍|单价|数量|金额/u';
                if (preg_match($contentPattern, $stemText)) {
                    $hasApplicationKeyword = true;
                }
            }

            if ($hasApplicationKeyword && $typeCode === '3') {
                Yii::info("检测到应用题关键词，将计算题(type_code=3)修正为应用题: {$stemText}", 'tutor');
                $typeCode = '4';
                $typeName = '应用题';
            }

            // 题目区域坐标
            $locData = $q['qus_location'] ?? [];
            $locPoints = $locData['points'] ?? [];
            $area = $this->pointsToRect($locPoints);

            // 提取题目组成元素
            $stemElements = [];
            $answerElements = [];
            foreach ($q['qus_element'] ?? [] as $elem) {
                $elemType = $elem['elem_type'] ?? '0';
                $words = [];
                foreach ($elem['elem_word'] ?? [] as $word) {
                    $words[] = [
                        'text' => $word['word'] ?? '',
                        'type' => $word['word_type'] ?? 'print',
                        'location' => $word['word_location'] ?? [],
                    ];
                }
                if ($elemType === '0') {
                    // 印刷体（题干）
                    $stemElements = array_merge($stemElements, $words);
                } elseif ($elemType === '2') {
                    // 手写体（学生答案）
                    $answerElements = array_merge($answerElements, $words);
                }
            }

            $questions[] = [
                'index' => $index,
                'question_num' => $questionNum,
                'display_num' => $this->formatDisplayNum($questionNum, $stemText),
                'type' => $typeCode,
                'type_name' => $typeName,
                'stem' => $cleanStem,
                'full_stem' => $stemText,
                'score' => $score,
                'probability' => $q['qus_probability'] ?? 0,

                // 位置信息
                'area' => $area,

                // 组成元素
                'stem_elements' => $stemElements,
                'answer_elements' => $answerElements,

                // 批改结果（待填充）
                'is_correct' => null,
                'correction_mark' => '',
                'score_got' => null,

                // 答案
                'student_answer' => $q['elem_text']['answer_text'] ?? '',
                'student_answer_source' => !empty($q['elem_text']['answer_text'] ?? '') ? 'paper_cut' : '',
                'correct_answer' => '',

                // 分析
                'reason' => '',
                'analysis' => '',

                // 批改Slot详情
                'correct_slots' => [],
                'handwriting_areas' => [],

                // OCR补充
                'doc_formulas' => [],
                'doc_student_words' => [],
            ];
        }

        return $questions;
    }

    /**
     * 步骤2: 将correct slots匹配到paper_cut题目
     *
     * 匹配策略：Y坐标范围重叠度 > 0.3
     */
    protected function matchCorrectSlots()
    {
        $correctSlots = $this->extractCorrectSlots();

        if (empty($correctSlots)) {
            Yii::warning("correct数据为空，无法匹配批改结果", 'tutor');
            return;
        }

        Yii::info("correct 识别到 " . count($correctSlots) . " 个批改question", 'tutor');

        // 检查是否所有 slots 的 questionArea 都为空
        $allEmptyArea = true;
        foreach ($correctSlots as $slot) {
            if (!empty($slot['questionArea'])) {
                $allEmptyArea = false;
                break;
            }
        }

        if ($allEmptyArea) {
            // 当所有 questionArea 都为空时，使用 order-based 映射
            $this->matchSlotsByOrder($correctSlots);
        } else {
            // 正常 Y 坐标匹配（question 级别）
            // 注意：不使用 foreach (&$q) 引用，改用索引直接访问避免 PHP 引用陷阱
            foreach ($correctSlots as $slot) {
                $slotArea = $this->questionAreaToRect($slot['questionArea'] ?? []);

                // 找到匹配的大题（使用索引，不使用引用）
                $bestMatchIdx = -1;
                $bestOverlap = 0;

                foreach ($this->questions as $qi => $q) {
                    $qArea = $q['area'] ?? ['x_min'=>0,'x_max'=>0,'y_min'=>0,'y_max'=>0];
                    $overlap = $this->yOverlapRatio($slotArea, $qArea);
                    if ($overlap > $bestOverlap) {
                        $bestOverlap = $overlap;
                        $bestMatchIdx = $qi;
                    }
                }

                if ($bestMatchIdx >= 0 && $bestOverlap > 0.3) {
                    // 记录原始题目索引，用于后续stem映射
                    $slot['raw_question_index'] = $this->questions[$bestMatchIdx]['index'] ?? null;
                    // 添加到匹配的大题（通过索引直接修改）
                    $this->questions[$bestMatchIdx]['correct_slots'][] = $slot;
                    // 保存 question 级别的元数据
                    $this->questions[$bestMatchIdx]['correct_question_type'] = $slot['type'];
                    $this->questions[$bestMatchIdx]['correct_question_id'] = $slot['questionId'];

                    // 从reason提取答案
                    $this->extractAnswersFromSlot($slot, $this->questions[$bestMatchIdx]);
                }
            }
        }

        // 计算每个大题的最终批改结果
        foreach ($this->questions as &$q) {
            $this->calculateQuestionResult($q);
        }
    }

    /**
     * 当 questionArea 为空时，使用 order-based 映射
     * 将 correct API 的 slots 按顺序分配到 paper_cut 的 areas
     */
    protected function matchSlotsByOrder($correctSlots)
    {
        if (empty($this->rawPaperCutQuestions)) {
            Yii::warning("questionArea为空且无rawPaperCutQuestions，无法映射", 'tutor');
            return;
        }

        // 计算每个 paper_cut area 应分配的 question 数量
        $paperCutAreas = count($this->rawPaperCutQuestions);
        $totalQuestions = count($correctSlots);
        
        // 估算每个 area 应分配的 question 数量
        $questionsPerArea = [];
        $remaining = $totalQuestions;
        
        for ($i = 0; $i < $paperCutAreas; $i++) {
            if ($i === $paperCutAreas - 1) {
                $questionsPerArea[$i] = $remaining;
            } else {
                $avg = floor($remaining / ($paperCutAreas - $i));
                $questionsPerArea[$i] = max(1, $avg);
                $remaining -= $questionsPerArea[$i];
            }
        }
        
        // 按顺序分配 question（每个 question 包含 slot[]）
        $slotIdx = 0;
        foreach ($this->questions as $areaIdx => &$question) {
            $count = $questionsPerArea[$areaIdx] ?? 0;
            
            for ($j = 0; $j < $count && $slotIdx < $totalQuestions; $j++) {
                $questionSlot = $correctSlots[$slotIdx];
                // 记录原始题目索引（areaIdx）
                $questionSlot['raw_question_index'] = $areaIdx;
                // 保存 question 级别的元数据
                $question['correct_question_type'] = $questionSlot['type'] ?? '0';
                $question['correct_question_id'] = $questionSlot['questionId'] ?? null;
                // 将 question-level slot 整体添加到批改结果
                $question['correct_slots'][] = $questionSlot;
                
                // 从 slot 提取答案
                $this->extractAnswersFromSlot($questionSlot, $question);
                $slotIdx++;
            }
        }
    }

    /**
     * 从correct slot提取答案信息
     */
    protected function extractAnswersFromSlot($slot, &$question)
    {
        $innerSlots = $slot['slot'] ?? [];

        foreach ($innerSlots as $innerSlot) {
            $reason = $innerSlot['reason'] ?? '';
            if (empty($reason)) continue;

            // 提取正确答案
            $correctAnswer = $this->extractCorrectAnswerFromReason($reason);
            if (!empty($correctAnswer) && empty($question['correct_answer'])) {
                $question['correct_answer'] = $correctAnswer;
            }

            // 提取学生答案
            $studentAnswer = $this->extractStudentAnswerFromReason($reason);
            if (!empty($studentAnswer)) {
                $question['student_answer'] = $studentAnswer;
                $question['student_answer_source'] = 'correct_reason';
            }

            // 记录reason
            if (empty($question['reason'])) {
                $question['reason'] = $reason;
            }
            
            // 记录analysis（用于前端显示解题思路）
            if (empty($question['analysis'])) {
                $question['analysis'] = $reason;
            }

            // 记录handwriting area
            if (isset($innerSlot['handwritingArea']) && !empty($innerSlot['handwritingArea'])) {
                $question['handwriting_areas'][] = $this->hwAreaToRect($innerSlot['handwritingArea']);
            }
        }
    }

    /**
     * 计算单个题目的最终批改结果
     */
    protected function calculateQuestionResult(&$question)
    {
        $slots = $question['correct_slots'] ?? [];

        if (empty($slots)) {
            return;
        }

        // 检查是否所有slot都正确
        $allCorrect = true;
        $hasResult = false;

        foreach ($slots as $slot) {
            $result = $slot['correctResult'] ?? self::CORRECT_UNKNOWN;
            if ($result === self::CORRECT_RIGHT) {
                $hasResult = true;
            }
            if ($result === self::CORRECT_WRONG) {
                $allCorrect = false;
                $hasResult = true;
            }
        }

        if ($hasResult) {
            $question['is_correct'] = $allCorrect;
            $question['correction_mark'] = $allCorrect ? '√' : '×';
        }
    }

    /**
     * 步骤3: 从doc_analysis补充OCR信息
     */
    protected function enrichWithDocAnalysis()
    {
        $docAnalysis = $this->docAnalysisResult;
        if (empty($docAnalysis)) {
            return;
        }

        // 获取words和formulas
        $words = $docAnalysis['words_result'] ?? [];
        $formulas = $docAnalysis['formula_result'] ?? [];

        foreach ($this->questions as &$q) {
            $area = $q['area'] ?? ['x_min'=>0,'x_max'=>0,'y_min'=>0,'y_max'=>0];

            // 筛选手写文字（在题目区域内）
            $handwritingWords = [];
            foreach ($words as $w) {
                if ($w['type'] !== 'handwriting') continue;

                $location = $w['location'] ?? [];
                $top = $location['top'] ?? 0;
                $left = $location['left'] ?? 0;

                // 检查是否在题目区域内
                if ($this->isPointInRect($top, $left, $area)) {
                    $handwritingWords[] = $w['words'] ?? '';
                }
            }
            $q['doc_student_words'] = $handwritingWords;

            // 筛选公式
            $areaFormulas = [];
            foreach ($formulas as $f) {
                $location = $f['form_location'] ?? [];
                $top = $location['top'] ?? 0;
                $left = $location['left'] ?? 0;

                if ($this->isPointInRect($top, $left, $area)) {
                    $areaFormulas[] = [
                        'latex' => $f['form_words'] ?? '',
                        'location' => $location,
                    ];
                }
            }
            $q['doc_formulas'] = $areaFormulas;

            // 如果学生答案为空，从OCR尝试提取
            if (empty($q['student_answer']) && !empty($handwritingWords)) {
                $q['student_answer'] = $handwritingWords[0];
                $q['student_answer_source'] = 'doc_analysis_ocr';
            }
        }
    }

    /**
     * 步骤4: 合并竖式计算的slot（核心算法）
     *
     * 竖式计算题的特点：
     * - 同一道题对应2个slot（过程+结果）
     * - Y坐标相邻
     * - 需要合并为1道题
     */
    protected function mergeVerticalCalcSlots()
    {
        foreach ($this->questions as &$q) {
            $slots = $q['correct_slots'] ?? [];

            if (count($slots) < 2) {
                // 不足2个slot，无需合并
                continue;
            }

            // 检查是否需要合并（竖式计算类型）
            $isVerticalCalc = $this->isVerticalCalculation($q);

            if ($isVerticalCalc) {
                // 合并相邻的slot为子题
                $this->mergeAdjacentSlots($q);
            }
        }
    }

    /**
     * 判断是否为竖式计算题
     */
    protected function isVerticalCalculation($question)
    {
        // 通过题干关键词判断
        $stem = $question['stem'] . $question['full_stem'];

        if (preg_match('/竖式/u', $stem)) {
            return true;
        }

        // 通过题型判断
        if ($question['type'] === self::TYPE_CALC) {
            // 计算题需要进一步检查
            // 竖式计算的slot通常有2个（过程+结果）
            $slotCount = count($question['correct_slots'] ?? []);
            if ($slotCount >= 4) {
                // 多个slot，可能是竖式计算组
                return true;
            }
        }

        return false;
    }

    /**
     * 合并相邻的slot为子题
     *
     * 竖式计算：2个相邻slot（过程+结果）= 1道子题
     */
    protected function mergeAdjacentSlots(&$question)
    {
        $slots = $question['correct_slots'] ?? [];
        if (count($slots) < 2) {
            return;
        }

        // 获取父问题的stem（从paper_cut提取的原始题干）
        $parentStem = $question['stem'] ?? '';
        $parentFullStem = $question['full_stem'] ?? '';

        // 按Y坐标排序，如果Y坐标接近（<50像素），则按X坐标排序
        usort($slots, function($a, $b) {
            $areaA = $a['questionArea'] ?? [];
            $areaB = $b['questionArea'] ?? [];
            $topA = $areaA['left_y'] ?? 0;
            $topB = $areaB['left_y'] ?? 0;
            $leftA = $areaA['left_x'] ?? 0;
            $leftB = $areaB['left_x'] ?? 0;
            
            $yDiff = abs($topA - $topB);
            if ($yDiff < 50) {
                // Y坐标接近，按X坐标排序（从左到右）
                return $leftA - $leftB;
            }
            return $topA - $topB;
        });

        // 合并相邻的slot
        $mergedSlots = [];
        $i = 0;
        while ($i < count($slots)) {
            $slot = $slots[$i];
            $innerSlots = $slot['slot'] ?? [];

            // 检查是否有2个inner slot（过程+结果）
            if (count($innerSlots) >= 2) {
                // 已经是完整slot，直接使用
                $mergedSlots[] = $this->buildMergedSlot($slot, $innerSlots, $parentStem, $parentFullStem, '');
                $i++;
            } elseif ($i + 1 < count($slots)) {
                // 合并当前slot和下一个slot
                $nextSlot = $slots[$i + 1];
                $mergedInner = array_merge($innerSlots, $nextSlot['slot'] ?? []);
                $mergedSlots[] = $this->buildMergedSlot($slot, $mergedInner, $parentStem, $parentFullStem, '');
                $i += 2;
            } else {
                // 最后一个单独处理
                $mergedSlots[] = $this->buildMergedSlot($slot, $innerSlots, $parentStem, $parentFullStem, '');
                $i++;
            }
        }

        $question['correct_slots'] = $mergedSlots;
    }

    /**
     * 为缺失stem的slot填充题干（从raw数据或reason提取）
     */
    protected function fillMissingStems()
    {
        // 构建 raw stem 映射表
        // key: areaIdx_subIdx, value: sub-question stem
        $rawStemMap = [];
        
        if (!empty($this->rawPaperCutQuestions)) {
            foreach ($this->rawPaperCutQuestions as $areaIdx => $rawQ) {
                $fullStem = $rawQ['stem'] ?? '';
                if (empty($fullStem)) {
                    continue;
                }
                
                // 提取 sub-question stems
                $subStems = $this->extractSubQuestionStems($fullStem);
                
                if (!empty($subStems)) {
                    foreach ($subStems as $subIdx => $subStem) {
                        $rawStemMap[$areaIdx . '_' . $subIdx] = $subStem;
                    }
                } else {
                    $rawStemMap[$areaIdx . '_0'] = $fullStem;
                }
            }
        }
        
        // 按 area 跟踪 slot 计数
        $areaSlotCount = [];
        
        foreach ($this->questions as $qPos => &$question) {
            if (!isset($areaSlotCount[$qPos])) {
                $areaSlotCount[$qPos] = 0;
            }
            
            // 为每个correct_slot填充stem
            foreach ($question['correct_slots'] ?? [] as &$slot) {
                // 已合并的slot已有非空stem，跳过
                if (!empty($slot['stem'])) {
                    continue;
                }

                // 使用 area 内 slot 索引 + raw_question_index 来匹配 sub-question
                $areaSlotIdx = $areaSlotCount[$qPos]++;
                $rawQIndex = $slot['raw_question_index'] ?? $qPos;
                
                // 优先尝试 sub-question 精确匹配
                $subKey = $rawQIndex . '_' . $areaSlotIdx;
                if (isset($rawStemMap[$subKey])) {
                    $slot['stem'] = $this->cleanStem($rawStemMap[$subKey]);
                    $slot['stem_source'] = 'paper_cut_sub';
                    continue;
                }
                
                // 尝试精确匹配（raw_question_index 直接对应 sub-question）
                $exactKey = $rawQIndex . '_0';
                if (isset($rawStemMap[$exactKey])) {
                    $slot['stem'] = $this->cleanStem($rawStemMap[$exactKey]);
                    $slot['stem_source'] = 'paper_cut';
                    continue;
                }
                
                // 从 reason 中提取（排除应用题场景）
                $reason = $slot['merged_reason'] ?? '';
                $isAppQuestionFromReason = false;
                if (!empty($reason)) {
                    // 检查是否是应用题——应用题不应从reason提取算式作为stem
                    $isAppQuestionFromReason = $this->isApplicationQuestionFromReason($reason);
                    if (!$isAppQuestionFromReason) {
                        $extracted = $this->extractStemFromReason($reason);
                        if (!empty($extracted)) {
                            $slot['stem'] = $this->cleanStem($extracted);
                            $slot['stem_source'] = 'reason_calc';
                            continue;
                        }
                    }
                }

                // 应用题语义匹配回退：当Y坐标匹配失败导致父问题stem不是应用题时，
                // 通过 reason 中的数字/关键词与 paper cut content 交叉验证找到正确的应用题题干
                if ($isAppQuestionFromReason) {
                    $semanticStem = $this->findApplicationStemBySemantics($reason);
                    if (!empty($semanticStem)) {
                        $slot['stem'] = $this->cleanStem($semanticStem);
                        $slot['stem_source'] = 'paper_cut_semantic';
                        continue;
                    }
                }

                // 使用父问题的stem
                if (!empty($question['stem'])) {
                    $slot['stem'] = $question['stem'];
                    $slot['stem_source'] = 'paper_cut';
                } else {
                    $slot['stem_source'] = '';
                }
            }
        }
    }

    /**
     * 步骤5.6: 通过X坐标重叠度匹配子题题干
     *
     * 从 rawPaperCutElements 的 elements[].words[0].text 中提取子题题干，
     * 通过 questionArea 的 X 坐标范围与 element.rect 的 X 坐标进行重叠度匹配。
     *
     * 适用于竖式计算和计算题场景，一个大题下有多道子题的情况。
     */
    protected function matchSubStemsByXCoord()
    {
        if (empty($this->rawPaperCutElements)) {
            Yii::info("rawPaperCutElements 为空，跳过X坐标子题题干匹配", 'tutor');
            return;
        }

        foreach ($this->questions as $qIdx => &$question) {
            $slots = $question['correct_slots'] ?? [];
            if (count($slots) <= 1) {
                continue; // 单 slot 不需要子题匹配
            }

            // 获取对应的 paper_cut elements
            if (!isset($this->rawPaperCutElements[$qIdx])) {
                continue;
            }
            $elements = $this->rawPaperCutElements[$qIdx]['elements'] ?? [];

            // 过滤出题干类型的 elements，排除大题标题
            $stemElements = [];
            foreach ($elements as $el) {
                if (($el['type'] ?? '') !== '题干') {
                    continue;
                }
                $text = '';
                if (isset($el['words'][0]['text'])) {
                    $text = $el['words'][0]['text'];
                }
                // 排除大题标题（含题号+分值，且高度较小）
                $pts = $el['location']['points'] ?? [];
                $ys = array_column($pts, 'y');
                $height = !empty($ys) ? max($ys) - min($ys) : 0;
                if (preg_match('/^\d+\./u', $text) && mb_strpos($text, '分') !== false && $height < 70) {
                    continue;
                }
                // 排除子问题标题如 "(1)若星星是儿童..."
                if (preg_match('/^\(\d+\)/u', $text) && mb_strpos($text, '分') !== false && $height < 70) {
                    continue;
                }

                $elRect = $this->pointsToRect($pts);
                $stemElements[] = [
                    'text' => $text,
                    'rect' => $elRect,
                ];
            }

            if (empty($stemElements)) {
                continue;
            }

            // 对每个 slot，通过 X 坐标重叠度匹配题干
            foreach ($slots as &$slot) {
                // 已有题干的跳过
                if (!empty($slot['stem'])) {
                    continue;
                }

                $qa = $slot['questionArea'] ?? [];
                $bestEl = null;
                $bestOverlap = 0;

                foreach ($stemElements as $el) {
                    $overlap = $this->xOverlapRatio($qa, $el['rect']);
                    if ($overlap > $bestOverlap) {
                        $bestOverlap = $overlap;
                        $bestEl = $el;
                    }
                }

                if ($bestEl && $bestOverlap > 0.1) {
                    $text = $bestEl['text'];
                    // 去掉尾部等号和空格
                    $text = rtrim($text, '=＝ ');
                    $slot['stem'] = $text;
                    $slot['stem_source'] = 'x_coord_match';
                    Yii::info("X坐标匹配子题题干: overlap={$bestOverlap}, stem=\"{$text}\"", 'tutor');
                }
            }
        }
    }

    /**
     * 步骤5.7: 用 correct API type 修正题型判断
     *
     * correct API 返回的 type 字段比 paper_cut 的关键词更可靠：
     * - type=17 -> 竖式计算
     * - type=5 + 长题干+情境关键词 -> 应用题
     * - type=5 + 其他 -> 计算题
     */
    protected function fixQuestionTypes()
    {
        foreach ($this->questions as &$question) {
            $slots = $question['correct_slots'] ?? [];
            if (empty($slots)) {
                continue;
            }

            // 取第一个 slot 的 correct type
            $correctType = $slots[0]['type'] ?? '';

            if ($correctType === '17') {
                $question['type'] = '3';
                $question['type_name'] = '竖式计算';
            } elseif ($correctType === '5') {
                // type=5: 区分应用题和计算题
                $stem = $question['stem'] ?? '';
                $fullStem = $question['full_stem'] ?? '';
                $combinedStem = $stem . ' ' . $fullStem;

                // 应用题特征检测
                $appPatterns = [
                    '每天|每场|每周|每月|每小时',
                    '共有|一共|剩下|还剩',
                    '哪种.*更|更省钱|更便宜',
                    '千克|克|米|厘米|元|角|分',
                    '卖出|买入|花了|花费',
                    '爸爸|妈妈|老师|同学|小朋友',
                ];
                $appScore = 0;
                foreach ($appPatterns as $p) {
                    if (preg_match('/' . $p . '/u', $combinedStem)) {
                        $appScore++;
                    }
                }

                if (mb_strlen($combinedStem) > 20 && $appScore >= 2) {
                    $question['type'] = '5';
                    $question['type_name'] = '应用题';
                } else {
                    $question['type'] = '3';
                    $question['type_name'] = '计算题';
                }
            }
        }
    }

    /**
     * 步骤5.7.5: 根据数学表达式重新排序 slot
     *
     * 解决 correct API 返回的 slot 顺序与试卷上题目顺序不一致的问题。
     * 通过比较 slot reason 中的数字与 paper_cut 提取的子题 stem 中的数字，
     * 找到最佳匹配并重新排序。
     */
    protected function reorderSlotsByMathExpression()
    {
        foreach ($this->questions as &$question) {
            $slots = $question['correct_slots'] ?? [];
            if (count($slots) <= 1) {
                continue; // 只有一个slot，无需排序
            }

            // 获取子题 stems
            $fullStem = $question['full_stem'] ?? '';
            $subStems = $this->extractSubQuestionStems($fullStem);
            if (count($subStems) !== count($slots)) {
                continue; // 数量不匹配，跳过
            }

            // 🔴【V1.0算法】使用算式匹配重新排序 slot
            // 策略：从 reason 中提取数学算式，直接匹配到对应的 subStem
            $reorderedSlots = [];
            $usedSlotIndices = [];
            
            foreach ($slots as $slotIdx => $slot) {
                $reason = $slot['merged_reason'] ?? $slot['reason'] ?? '';
                $matchedIndex = $this->matchSlotToSubStemByExpr($reason, $subStems);
                
                if ($matchedIndex !== null && !isset($reorderedSlots[$matchedIndex])) {
                    $reorderedSlots[$matchedIndex] = $slot;
                    $usedSlotIndices[$slotIdx] = true;
                }
            }
            
            // 检查是否所有 slot 都成功匹配
            if (count($reorderedSlots) === count($slots)) {
                ksort($reorderedSlots);
                $question['correct_slots'] = array_values($reorderedSlots);
                Yii::info("✅ V1.0算式匹配成功: 所有 " . count($slots) . " 个slot已重新排序", 'tutor');
            } else {
                // 部分匹配失败，回退到原来的数字匹配逻辑
                Yii::warning("⚠️ V1.0算式匹配部分失败 (匹配 " . count($reorderedSlots) . "/" . count($slots) . ")，回退到数字匹配", 'tutor');
                
                $matches = [];
                foreach ($slots as $slotIdx => $slot) {
                    $reason = $slot['merged_reason'] ?? $slot['reason'] ?? '';
                    $reasonNumbers = $this->extractNumbersFromText($reason);
                    
                    foreach ($subStems as $stemIdx => $subStem) {
                        $stemNumbers = $this->extractNumbersFromText($subStem);
                        $score = $this->calculateNumberMatchScore($reasonNumbers, $stemNumbers);
                        $matches[] = [
                            'slot_idx' => $slotIdx,
                            'stem_idx' => $stemIdx,
                            'score' => $score,
                        ];
                    }
                }
                
                usort($matches, function($a, $b) {
                    return $b['score'] <=> $a['score'];
                });
                
                $assignedSlots = [];
                $assignedStems = [];
                $newOrder = [];
                
                foreach ($matches as $match) {
                    $slotIdx = $match['slot_idx'];
                    $stemIdx = $match['stem_idx'];
                    $score = $match['score'];
                    
                    if ($score <= 0) continue;
                    if (isset($assignedSlots[$slotIdx])) continue;
                    if (isset($assignedStems[$stemIdx])) continue;
                    
                    $assignedSlots[$slotIdx] = true;
                    $assignedStems[$stemIdx] = true;
                    $newOrder[$stemIdx] = $slots[$slotIdx];
                }
                
                if (count($newOrder) < count($slots)) {
                    for ($i = 0; $i < count($slots); $i++) {
                        if (!isset($newOrder[$i])) {
                            for ($j = 0; $j < count($slots); $j++) {
                                if (!isset($assignedSlots[$j])) {
                                    $newOrder[$i] = $slots[$j];
                                    $assignedSlots[$j] = true;
                                    break;
                                }
                            }
                        }
                    }
                }
                
                ksort($newOrder);
                $question['correct_slots'] = array_values($newOrder);
            }

            // 重新分配 stem：按照新的顺序，为每个 slot 分配对应的 sub-stem
            foreach ($question['correct_slots'] as $idx => &$slot) {
                if (isset($subStems[$idx])) {
                    $slot['stem'] = $this->cleanStem($subStems[$idx]);
                    $slot['stem_source'] = 'reorder_match';
                }
            }
            unset($slot);
            
            // 从 reason 文本中提取数学表达式作为 stem（如果还没有 stem）
            foreach ($question['correct_slots'] as &$slot) {
                if (empty($slot['stem'])) {
                    $reason = $slot['merged_reason'] ?? $slot['reason'] ?? '';
                    $expr = $this->extractMathExpression($reason);
                    if (!empty($expr)) {
                        $slot['stem'] = $expr;
                        $slot['stem_source'] = 'reason_extract';
                        Yii::info("从 reason 提取 stem: {$expr}", 'tutor');
                    }
                }
            }
            unset($slot);
            
            // 重新提取 student_answer 和 correct_answer（基于重新排序后的 slot）
            foreach ($question['correct_slots'] as &$slot) {
                $reason = $slot['merged_reason'] ?? $slot['reason'] ?? '';
                if (!empty($reason)) {
                    // 重新提取 student_answer
                    $studentAnswer = $this->extractStudentAnswerFromReason($reason);
                    if (!empty($studentAnswer)) {
                        $slot['student_answer'] = $studentAnswer;
                        Yii::info("重新提取 student_answer: {$studentAnswer}", 'tutor');
                    }
                    
                    // 重新提取 correct_answer
                    $correctAnswer = $this->extractCorrectAnswerFromReason($reason);
                    if (!empty($correctAnswer)) {
                        $slot['correct_answer'] = $correctAnswer;
                        Yii::info("重新提取 correct_answer: {$correctAnswer}", 'tutor');
                    }
                    
                    // 🔴 关键修复: 如果 student_answer 仍为空，但 reason 说"正确"，则从 correct_answer 回填
                    // 适用于 reason 为 "200减198的结果计算正确" 这种没有明确答案文本的情况
                    if (empty($slot['student_answer']) && !empty($slot['correct_answer'])) {
                        if (strpos($reason, '正确') !== false || strpos($reason, '无误') !== false) {
                            $slot['student_answer'] = $slot['correct_answer'];
                            Yii::info("🔴 从 correct_answer 回填 student_answer (reason含'正确'): {$slot['correct_answer']}", 'tutor');
                        }
                    }
                }
            }
            unset($slot);
        }
    }
    
    /**
     * 从文本中提取所有数字
     */
    protected function extractNumbersFromText($text)
    {
        if (empty($text)) {
            return [];
        }
        preg_match_all('#\d+#', $text, $matches);
        return $matches[0] ?? [];
    }
    
    /**
     * 计算两组数字的匹配分数
     * 分数 = reason数字在stem中匹配的数量 / reason数字总数
     */
    protected function calculateNumberMatchScore($reasonNumbers, $stemNumbers)
    {
        if (empty($reasonNumbers) || empty($stemNumbers)) {
            return 0;
        }
        
        $stemNumSet = array_flip($stemNumbers);
        $matchCount = 0;
        foreach ($reasonNumbers as $num) {
            if (isset($stemNumSet[$num])) {
                $matchCount++;
            }
        }
        
        return $matchCount / count($reasonNumbers);
    }

    /**
     * 【从V1.0 Task.php复制】从 reason 中提取算式，再匹配到对应的子题索引
     * 
     * 策略：从 reason 中提取数学算式（如 "85×7"），
     * 然后在 subStems 中找到包含该算式的子题，返回其索引。
     * 
     * 这比 calculateNumberMatchScore() 更可靠，因为它直接匹配算式结构。
     *
     * @param string $slotReason slot 的 reason 文本
     * @param array $subStems 提取的子题题干列表
     * @return int|null 匹配到的 subStem 索引，未匹配则返回 null
     */
    protected function matchSlotToSubStemByExpr($slotReason, $subStems)
    {
        if (empty($slotReason) || empty($subStems)) {
            return null;
        }

        // 步骤1：从 reason 中提取所有数学算式
        $exprPatterns = [
            '/(\d+\s*[\×\*×xX]\s*\d+)/u',          // 乘法：260×3
            '/(\d+\s*[\＋+]\s*\d+)/u',          // 加法
            '/(\d+\s*[－－]\s*\d+)/u',          // 减法
            '/(\d+\s*[÷\/?\/]\s*\d+)/u',         // 除法
            '/([\(\d][\d\s\+\-\×\*\(\)]+\d)/u', // 带括号： (336+120)×2
        ];

        $reasonExprs = [];
        foreach ($exprPatterns as $p) {
            if (preg_match_all($p, $slotReason, $m)) {
                foreach ($m[1] as $expr) {
                    $reasonExprs[] = preg_replace('/\s+/', '', $expr);  // 去空格便于比较
                }
            }
        }

        if (empty($reasonExprs)) {
            return null;
        }

        // 步骤2：将 subStems 也标准化（去空格）
        $normalizedSubStems = [];
        foreach ($subStems as $i => $stem) {
            $normalizedSubStems[$i] = preg_replace('/\s+/', '', $stem);
        }

        // 步骤3：逐个 reason 算式与 subStems 匹配
        foreach ($reasonExprs as $rExpr) {
            foreach ($normalizedSubStems as $i => $nStem) {
                // 检查标准化后的 subStem 是否包含 reason 中的算式
                if (strpos($nStem, $rExpr) !== false) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * 步骤5.8: 从 paper_cut 的 answer_elements 补充 student_answer
     *
     * 当 correct API 的 reason 中没有包含学生答案时（如"运算步骤正确，但结果有涂改"），
     * 使用 paper_cut 识别的手写答案作为补充。
     */
    protected function fillAnswersFromPaperCut()
    {
        foreach ($this->questions as &$q) {
            $answerElements = $q['answer_elements'] ?? [];
            if (empty($answerElements)) continue;

            // 提取手写答案文本
            $handwritingTexts = [];
            foreach ($answerElements as $elem) {
                if (($elem['type'] ?? '') === 'handwriting') {
                    $handwritingTexts[] = $elem['text'];
                }
            }

            if (empty($handwritingTexts)) continue;

            // 如果问题级别的学生答案为空，使用所有手写文本
            if (empty($q['student_answer'])) {
                $q['student_answer'] = implode(' ', $handwritingTexts);
                $q['student_answer_source'] = 'paper_cut_answer_elements';
                Yii::info("从 paper_cut answer_elements 补充 student_answer: " . $q['student_answer'], 'tutor');
            }

            // 对于每个 slot，如果 student_answer 为空，尝试分配
            // 策略：如果 slot 数量 = handwriting 数量，一对一分配；否则全部拼接
            $slotCount = count($q['correct_slots'] ?? []);
            $textCount = count($handwritingTexts);

            if ($slotCount > 0 && $textCount > 0) {
                if ($slotCount === $textCount) {
                    // 一对一分配
                    foreach ($q['correct_slots'] as $idx => &$slot) {
                        if (empty($slot['student_answer'])) {
                            $slot['student_answer'] = $handwritingTexts[$idx];
                        }
                    }
                } elseif ($textCount > $slotCount) {
                    // 手写文本多于slot：按Y坐标最接近原则分配
                    $this->assignByYPosition($q['correct_slots'], $handwritingTexts, $answerElements);
                } else {
                    // 手写文本少于slot：按顺序分配，多余slot留空
                    foreach ($q['correct_slots'] as $idx => &$slot) {
                        if (empty($slot['student_answer']) && isset($handwritingTexts[$idx])) {
                            $slot['student_answer'] = $handwritingTexts[$idx];
                        }
                    }
                }
            }
        }
    }

    /**
     * 按Y坐标位置将手写文本分配给slot（手写文本数量 > slot数量时使用）
     *
     * @param array &$slots slot数组
     * @param array $handwritingTexts 手写文本数组
     * @param array $answerElements 原始answer_elements（包含位置信息）
     */
    protected function assignByYPosition(&$slots, $handwritingTexts, $answerElements)
    {
        // 提取每个handwriting元素的Y坐标
        $hwItems = [];
        $hwIdx = 0;
        foreach ($answerElements as $elem) {
            if (($elem['type'] ?? '') === 'handwriting' && isset($handwritingTexts[$hwIdx])) {
                // 尝试获取Y坐标（支持多种字段名）
                $y = $elem['y'] ?? $elem['top'] ?? $elem['left_y'] ?? 0;
                $hwItems[] = [
                    'text' => $handwritingTexts[$hwIdx],
                    'y' => (float)$y,
                ];
                $hwIdx++;
            }
        }

        // 提取每个slot的Y坐标
        $slotItems = [];
        foreach ($slots as $idx => $slot) {
            $area = $slot['questionArea'] ?? [];
            $y = $area['left_y'] ?? $area['y_min'] ?? $area['top'] ?? 0;
            $slotItems[] = [
                'idx' => $idx,
                'y' => (float)$y,
            ];
        }

        // 如果无法获取Y坐标，回退到按顺序分配
        if (empty($hwItems) || empty($slotItems)) {
            foreach ($slots as $idx => &$slot) {
                if (empty($slot['student_answer']) && isset($handwritingTexts[$idx])) {
                    $slot['student_answer'] = $handwritingTexts[$idx];
                }
            }
            return;
        }

        // 按Y坐标排序
        usort($hwItems, function($a, $b) {
            return $a['y'] <=> $b['y'];
        });
        usort($slotItems, function($a, $b) {
            return $a['y'] <=> $b['y'];
        });

        // 按顺序分配：Y坐标最接近的slot和handwriting配对
        foreach ($slotItems as $i => $slotItem) {
            if (isset($hwItems[$i])) {
                $slotIdx = $slotItem['idx'];
                if (empty($slots[$slotIdx]['student_answer'])) {
                    $slots[$slotIdx]['student_answer'] = $hwItems[$i]['text'];
                }
            }
        }
    }

    /**
     * 步骤5.9: 从 stem 计算 correct_answer（当 reason 中无答案时）
     *
     * 当 correct API 的 reason 中没有包含正确答案时，
     * 尝试从题干中提取数学表达式并计算。
     */
    protected function fillCorrectAnswersFromStem()
    {
        foreach ($this->questions as &$q) {
            foreach ($q['correct_slots'] as &$slot) {
                // 始终尝试从 stem 计算 correct_answer
                // 如果计算成功，将覆盖 Correct API 可能返回的错误答案
                $stem = $slot['stem'] ?? $q['stem'] ?? '';
                if (empty($stem)) {
                    continue;
                }

                // 提取数学表达式
                $expr = $this->extractMathExpression($stem);
                if (!empty($expr)) {
                    $result = $this->safeEval($expr);
                    if ($result !== null) {
                        $oldValue = $slot['correct_answer'] ?? '空';
                        $slot['correct_answer'] = (string)$result;
                        Yii::info("从 stem 计算 correct_answer: {$stem} = {$result} (覆盖旧值: {$oldValue})", 'tutor');
                    }
                }
            }
        }
    }

    /**
     * 从文本中提取数学表达式
     * 例如: "200-66×3" → "200-66*3"
     * 例如: "(336+120)×2" → "(336+120)*2"
     * 例如: "260 ×3=" → "260*3"
     */
    protected function extractMathExpression($text)
    {
        if (empty($text)) {
            return '';
        }
        
        // 移除 "=" 及其后面的内容（如 "260×3=" → "260×3"）
        $text = preg_replace('#=\s*\d*$#u', '', $text);
        
        // 模式1: 匹配 "(数字运算符数字)运算符数字" 格式（如 "(336+120)×2"）
        if (preg_match('#\(\d+\s*[-+]\s*\d+\)\s*[×xX*÷/]\s*\d+#u', $text, $matches)) {
            $expr = str_replace([' ', '　'], '', $matches[0]);
            $expr = str_replace(['×', 'x', 'X'], '*', $expr);
            $expr = str_replace('÷', '/', $expr);
            return $expr;
        }
        
        // 模式2: 匹配 "数字运算符数字运算符数字" 格式（如 "200-66×3" 或 "22×6×4"）
        if (preg_match('#\d+\s*[-+]\s*\d+\s*[×xX*÷/]\s*\d+#u', $text, $matches) ||
            preg_match('#\d+\s*[×xX*÷/]\s*\d+\s*[×xX*÷/]\s*\d+#u', $text, $matches)) {
            $expr = str_replace([' ', '　'], '', $matches[0]);
            $expr = str_replace(['×', 'x', 'X'], '*', $expr);
            $expr = str_replace('÷', '/', $expr);
            return $expr;
        }
        
        // 模式3: 简单表达式 "数字运算符数字"（如 "260×3"）
        if (preg_match('#\d+\s*[×xX*÷/]\s*\d+#u', $text, $matches)) {
            $expr = str_replace([' ', '　'], '', $matches[0]);
            $expr = str_replace(['×', 'x', 'X'], '*', $expr);
            $expr = str_replace('÷', '/', $expr);
            return $expr;
        }
        
        return '';
    }

    /**
     * 安全计算数学表达式
     * 仅允许数字、运算符、括号
     */
    protected function safeEval($expression)
    {
        // 严格验证：只允许 数字、+ - * / ( ) . 和空格
        if (!preg_match('#^[\d+\-*/().\s]+$#', $expression)) {
            return null;
        }

        // 防止危险函数
        if (preg_match('/(eval|exec|system|passthru|popen|proc_open|assert|preg_replace|create_function)/i', $expression)) {
            return null;
        }

        try {
            // 使用 eval 计算（已验证安全）
            $result = eval('return ' . $expression . ';');
            return $result;
        } catch (\Exception $e) {
            Yii::warning("计算表达式失败: {$expression}, " . $e->getMessage(), 'tutor');
            return null;
        }
    }

    /**
     * 计算X轴重叠度
     */
    protected function xOverlapRatio($area1, $area2)
    {
        $x1Min = $area1['x_min'] ?? 0;
        $x1Max = $area1['x_max'] ?? 0;
        $x2Min = $area2['x_min'] ?? 0;
        $x2Max = $area2['x_max'] ?? 0;

        if ($x1Max <= $x2Min || $x2Max <= $x1Min) {
            return 0;
        }

        $overlap = min($x1Max, $x2Max) - max($x1Min, $x2Min);
        $minWidth = min($x1Max - $x1Min, $x2Max - $x2Min);

        if ($minWidth <= 0) {
            return 0;
        }

        return $overlap / $minWidth;
    }
    
    /**
     * 从 grouped stem 中提取 sub-question stems
     * 例如: "2.用竖式计算。 (8分) 260 ×3= 395 ×2= 105 ×6= 85"
     * 返回: ['260 ×3=', '395 ×2=', '105 ×6=', '85']
     */
    protected function extractSubQuestionStems($fullStem)
    {
        $subStems = [];
        $hasMathExpression = false;

        // 模式1: 提取数学表达式
        // 支持: "260×3=", "200-66×3", "22×6×4", "(336+120)×2"
        if (preg_match_all('#(\d+\s*[×xX*÷/]\s*\d+(\s*[×xX*÷/]\s*\d+)*(\s*[-+]\s*\d+)*|\(\d+\s*[-+]\s*\d+\)\s*[×xX*÷/]\s*\d+|\d+\s*[-+]\s*\d+\s*[×xX*÷/]\s*\d+)#u', $fullStem, $mathMatches)) {
            $hasMathExpression = true;
            foreach ($mathMatches[0] as $match) {
                $trimmed = trim($match);
                if (!empty($trimmed) && strlen($trimmed) > 2) {
                    $subStems[] = $trimmed;
                }
            }
        }

        // 模式2: 如果没有匹配到数学表达式，尝试按空格分割
        if (!$hasMathExpression) {
            // 移除题号前缀，如 "2.用竖式计算。 (8分) "
            $content = preg_replace('/^[\d一二三四五六七八九十]+[、．.．]?[^\d]*?[\d]+[（(]\d+[）)]\s*/u', '', $fullStem);
            // 按空格分割
            $parts = preg_split('/\s+/', $content);
            foreach ($parts as $part) {
                $trimmed = trim($part);
                if (!empty($trimmed) && strlen($trimmed) > 1) {
                    $subStems[] = $trimmed;
                }
            }
        }

        // 模式3: 如果没有提取到数学表达式且sub-stem太长（>80字符），
        // 说明是应用题场景描述，应使用完整文本作为唯一sub-stem
        if (!$hasMathExpression) {
            foreach ($subStems as $idx => $subStem) {
                if (mb_strlen($subStem, 'UTF-8') > 80) {
                    // 应用题场景：使用完整题干
                    $subStems = [$fullStem];
                    break;
                }
            }
        }

        // 模式4: 如果没有任何提取结果，使用完整stem作为回退
        if (empty($subStems)) {
            $subStems = [$fullStem];
        }

        return $subStems;
    }
    
    /**
     * 从应用题题干中提取实际的问题部分
     * 例如: "乡村电商直播间每天直播2场...该直播间一天共卖出多少千克农产品?"
     * 返回: "该直播间一天共卖出多少千克农产品?"
     */
    protected function extractQuestionPart($stem)
    {
        // 模式1: 提取最后一个问句（以？结尾）
        if (preg_match('/([^？?]+[？?])$/', $stem, $matches)) {
            $question = trim($matches[1]);
            if (mb_strlen($question, 'UTF-8') > 3 && mb_strlen($question, 'UTF-8') < 50) {
                return $question;
            }
        }
        
        // 模式2: 提取"共卖出/共有/还剩/是多少"等关键词后面的内容
        $questionPatterns = [
            '/(共卖出[^？?]+[？?])/u',
            '/(共有[^？?]+[？?])/u',
            '/(还剩[^？?]+[？?])/u',
            '/(是多少[^？?]+[？?])/u',
            '/(怎么算[^？?]+[？?])/u',
            '/(哪种[^？?]+[？?])/u',
            '/(哪种付费方式[^？?]+[？?])/u',
        ];
        
        foreach ($questionPatterns as $pattern) {
            if (preg_match($pattern, $stem, $matches)) {
                $question = trim($matches[1]);
                if (mb_strlen($question, 'UTF-8') > 3) {
                    return $question;
                }
            }
        }
        
        // 模式3: 提取"若XXX,XXX?"格式的问句
        if (preg_match('/(若[^，,]+,[^？?]+[？?])/u', $stem, $matches)) {
            $question = trim($matches[1]);
            if (mb_strlen($question, 'UTF-8') > 3) {
                return $question;
            }
        }
        
        // 模式4: 如果原始 stem 太短（被截断），返回原始 stem
        if (mb_strlen($stem, 'UTF-8') < 30) {
            return $stem;
        }
        
        // 模式5: 如果都不匹配，返回原始 stem（避免返回空）
        return $stem;
    }

    /**
     * 判断reason是否描述的是应用题（而非纯计算题）
     *
     * @param string $reason 批改理由
     * @return bool
     */
    protected function isApplicationQuestionFromReason($reason)
    {
        if (empty($reason)) {
            return false;
        }

        $appKeywords = [
            '更省钱', '更便宜', '更贵', '更划算',
            '前台付款', '网络团购', '团购',
            '直播', '直播间', '卖出', '共卖出',
            '买了', '共买了', '共买',
            '超市', '商店',
            '多少元', '多少钱', '多少千克', '多少米',
            '平均每', '每天', '每小时', '每分钟',
            '还剩', '剩下', '相差',
            '付费方式',
            '总价', '单价',
            '千克', '元/人',
            '解答题', '解决问题',
        ];

        foreach ($appKeywords as $keyword) {
            if (mb_strpos($reason, $keyword) !== false) {
                return true;
            }
        }

        $appPatterns = [
            '/两种.+?方式/u',
            '/更.+?(?:省钱|便宜|划算)/u',
            '/一共.+?\d+/u',
            '/需要.+?\d+/u',
        ];

        foreach ($appPatterns as $pattern) {
            if (preg_match($pattern, $reason)) {
                return true;
            }
        }

        return false;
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
            // 回退到 rawPaperCutQuestions
            $rawQuestions = $this->rawPaperCutQuestions ?? [];
            if (empty($rawQuestions)) {
                return '';
            }
            $paperCutQuestions = $rawQuestions;
        }

        // 从 reason 中提取关键数字（2-4位数字，用于匹配）
        $reasonNumbers = [];
        if (preg_match_all('/(\d{2,4})/u', $reason, $numMatches)) {
            $reasonNumbers = array_unique($numMatches[1]);
        }

        // 应用题候选：content/stem 中包含标点符号≥3且长度>40字的大题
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

            // 计算数字重叠度
            foreach ($reasonNumbers as $num) {
                if (mb_strpos($content, $num) !== false) {
                    $score += 2;
                }
            }

            // 额外关键词匹配加分
            $appKeywords = ['千克', '元', '米', '省钱', '更便宜', '卖出', '买了', '共卖', '每天', '每种', '付费'];
            foreach ($appKeywords as $kw) {
                if (mb_strpos($reason, $kw) !== false && mb_strpos($content, $kw) !== false) {
                    $score += 3;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestContent = $content;
            }
        }

        if ($bestScore >= 2) {
            return $bestContent;
        }

        // 回退：返回最后一个候选（通常是最后的大题=应用题区域）
        return $candidates[count($candidates) - 1]['content'];
    }

    /**
     * 从reason文本中提取stem（题干）
     */
    protected function extractStemFromReason($reason)
    {
        // 匹配"经计算XXX=XXX"格式
        if (preg_match('/经计算([^\x{4e00}-\x{9fa5}=\d×÷]+)=\d+[\x{4e00}-\x{9fa5}]/u', $reason, $matches)) {
            return trim($matches[1]);
        }

        // 匹配"用户填写XXX与标准答案XXX不一致"格式
        if (preg_match('/用户填写([^\x{4e00}-\x{9fa5}]+)与标准答案/u', $reason, $matches)) {
            return trim($matches[1]);
        }

        return '';
    }

    /**
     * 构建合并后的slot
     */
    protected function buildMergedSlot($slot, $innerSlots, $parentStem = '', $parentFullStem = '', $stemSource = '')
    {
        // 取所有reason
        $reasons = [];
        $allCorrect = true;
        $hasResult = false;

        foreach ($innerSlots as $inner) {
            if (!empty($inner['reason'])) {
                $reasons[] = $inner['reason'];
            }
            $result = $inner['correctResult'] ?? self::CORRECT_UNKNOWN;
            if ($result === self::CORRECT_RIGHT) {
                $hasResult = true;
            }
            if ($result === self::CORRECT_WRONG) {
                $allCorrect = false;
                $hasResult = true;
            }
        }

        // 合并reason
        $mainReason = implode('; ', $reasons);

        // 提取最终答案
        $studentAnswer = '';
        $correctAnswer = '';

        foreach ($reasons as $reason) {
            $sa = $this->extractStudentAnswerFromReason($reason);
            if (!empty($sa)) {
                $studentAnswer = $sa;
            }
            $ca = $this->extractCorrectAnswerFromReason($reason);
            if (!empty($ca)) {
                $correctAnswer = $ca;
            }
        }

        // 子题stem应由fillMissingStems或matchSubStemsByXCoord分配
        // 此处留空，以便后续步骤分配正确的子题stem
        $stem = '';
        $stemSource = '';
        
        // 如果后续步骤未能分配stem，再回退到父问题stem
        $fallbackStem = $parentStem;
        
        // 处理 questionArea 数组格式
        $qa = $slot['questionArea'] ?? [];
        if (is_array($qa) && isset($qa[0]) && is_array($qa[0])) {
            $qa = $qa[0];
        }

        return [
            'correctResult' => ($hasResult && $allCorrect) ? self::CORRECT_RIGHT :
                (!$hasResult ? self::CORRECT_UNKNOWN : self::CORRECT_WRONG),
            'questionId' => $slot['questionId'] ?? '',
            'type' => $slot['type'] ?? 17,
            'questionArea' => $qa,
            'cropUrl' => $slot['cropUrl'] ?? '',
            'inner_slots' => $innerSlots,
            'merged_reason' => $mainReason,
            'analysis' => $mainReason,
            'student_answer' => $studentAnswer,
            'correct_answer' => $correctAnswer,
            'slot_count' => count($innerSlots),
            'stem' => $stem,
            'stem_source' => $stemSource,
            'full_stem' => $parentFullStem,
        ];
    }

    /**
     * 从correct API提取所有slot
     */
    protected function extractCorrectSlots()
    {
        $correct = $this->correctResult;

        if (empty($correct) || !isset($correct['imageResults'])) {
            return [];
        }

        // 批改未完成，不提取slots（兼容 is_all_finished 和 isAllFinished 两种格式）
        $isFinished = $correct['is_all_finished'] ?? $correct['isAllFinished'] ?? true;
        if ($isFinished === false) {
            Yii::warning("correct API 批改未完成，跳过批改数据提取", 'tutor');
            return [];
        }

        $slots = [];
        foreach ($correct['imageResults'] as $imageResult) {
            // 提取 question 级别的对象（包含 questionArea、type、questionId）
            foreach ($imageResult['result'] ?? [] as $result) {
                $questionArea = $result['questionArea'] ?? null;
                // correct API 返回的 questionArea 是数组格式，需要取第一个元素
                if (is_array($questionArea) && !empty($questionArea)) {
                    $questionArea = $questionArea[0];
                }
                $typeCode = $result['type'] ?? '0';
                $questionId = $result['questionId'] ?? null;
                $subItems = $result['slot'] ?? [];
                
                // 如果没有子项，尝试从 answer 字段提取
                if (empty($subItems) && isset($result['answer']) && is_array($result['answer'])) {
                    foreach ($result['answer'] as $answerItem) {
                        if (is_array($answerItem) && !empty($answerItem['slot'])) {
                            $subItems = $answerItem['slot'];
                            break;
                        }
                    }
                }
                
                if (!empty($subItems)) {
                    // 从 inner slots 计算 question-level correctResult
                    $questionCorrectResult = self::CORRECT_UNKNOWN;
                    $hasResult = false;
                    $allCorrect = true;
                    $hasWrong = false;
                    foreach ($subItems as $inner) {
                        $innerResult = $inner['correctResult'] ?? self::CORRECT_UNKNOWN;
                        if ($innerResult !== self::CORRECT_UNKNOWN) {
                            $hasResult = true;
                            if ($innerResult === self::CORRECT_RIGHT) {
                                // 正确，不改变状态
                            } else {
                                $hasWrong = true;
                                $allCorrect = false;
                            }
                        }
                    }
                    if ($hasResult && $allCorrect) {
                        $questionCorrectResult = self::CORRECT_RIGHT;
                    } elseif ($hasResult && !$allCorrect) {
                        $questionCorrectResult = self::CORRECT_WRONG;
                    }

                    // 从第一个 inner slot 提取 reason
                    $questionReason = '';
                    if (!empty($subItems) && isset($subItems[0]['reason'])) {
                        $questionReason = $subItems[0]['reason'];
                    }

                    // 从 reason 提取学生答案和正确答案
                    $questionStudentAnswer = '';
                    $questionCorrectAnswer = '';
                    foreach ($subItems as $inner) {
                        $reason = $inner['reason'] ?? '';
                        if (!empty($reason)) {
                            $sa = $this->extractStudentAnswerFromReason($reason);
                            if (!empty($sa)) $questionStudentAnswer = $sa;
                            $ca = $this->extractCorrectAnswerFromReason($reason);
                            if (!empty($ca)) $questionCorrectAnswer = $ca;
                        }
                    }

                    $slots[] = [
                        'questionArea' => $questionArea,
                        'type' => $typeCode,
                        'questionId' => $questionId,
                        'slot' => $subItems,
                        'correctResult' => $questionCorrectResult,
                        'reason' => $questionReason,
                        'student_answer' => $questionStudentAnswer,
                        'correct_answer' => $questionCorrectAnswer,
                        '_raw' => $result,
                    ];
                }
            }
        }

        return $slots;
    }

    /**
     * 计算汇总信息
     */
    protected function calculateSummary()
    {
        $total = 0;
        $correct = 0;
        $wrong = 0;
        $unanswered = 0;

        foreach ($this->questions as $q) {
            foreach ($q['correct_slots'] ?? [] as $slot) {
                $total++;
                $result = $slot['correctResult'] ?? self::CORRECT_UNKNOWN;

                if ($result === self::CORRECT_RIGHT) {
                    $correct++;
                } elseif ($result === self::CORRECT_WRONG) {
                    $wrong++;
                } elseif ($result === self::CORRECT_UNANSWERED) {
                    $unanswered++;
                }
            }
        }

        $this->slotCount = $total;
        $this->summary = [
            'total' => $total,
            'correct' => $correct,
            'wrong' => $wrong,
            'unanswered' => $unanswered,
            'accuracy' => $total > 0 ? round($correct / $total * 100, 1) : 0,
        ];
    }

    /**
     * 构建标准化输出
     */
    protected function buildStandardResult()
    {
        // 在每个 question 的 correct_slots 中确保包含 solution_approach 字段
        $enrichedQuestions = [];
        foreach ($this->questions as $q) {
            if (isset($q['correct_slots'])) {
                foreach ($q['correct_slots'] as &$slot) {
                    $slot['solution_approach'] = $slot['solution_approach'] ?? $slot['merged_reason'] ?? $slot['reason'] ?? '';
                }
                unset($slot);
            }
            $enrichedQuestions[] = $q;
        }

        return [
            'meta' => [
                'source' => 'data_fusion_v2',
                'version' => '2.0',
                'generated_at' => date('Y-m-d H:i:s'),
            ],
            'api_summary' => [
                'paper_cut' => [
                    'status' => $this->apiSuccessFlags['paper_cut'] ? 'success' : 'failed',
                    'questions_detected' => count($this->paperCutResult['qus_result'] ?? []),
                ],
                'correct' => [
                    'status' => $this->apiSuccessFlags['correct'] ? 'success' : 'failed',
                    'slots_count' => $this->slotCount,
                    'is_all_finished' => $this->correctResult['isAllFinished'] ?? false,
                ],
                'doc_analysis' => [
                    'status' => $this->apiSuccessFlags['doc_analysis'] ? 'success' : 'failed',
                    'words_count' => count($this->docAnalysisResult['words_result'] ?? []),
                    'formulas_count' => count($this->docAnalysisResult['formula_result'] ?? []),
                ],
                'paddle_vl' => [
                    'status' => $this->apiSuccessFlags['paddle_vl'] ? 'success' : 'failed',
                ],
            ],
            'questions' => $enrichedQuestions,
            'summary' => $this->summary,
            'api_success_flags' => $this->apiSuccessFlags,
        ];
    }

    /**
     * 构建返回值
     */
    protected function buildReturn($success, $standardResult, $errors)
    {
        return [
            'success' => $success,
            'questions' => $this->questions,
            'summary' => $this->summary,
            'standard_result' => $standardResult,
            'api_success_flags' => $this->apiSuccessFlags,
            'fusion_status' => $this->fusionStatus,
            'fusion_error' => $this->fusionError,
            'errors' => $errors,
        ];
    }

    /**
     * 保存到数据库
     */
    public function saveToDatabase($taskId, $standardResult)
    {
        $tableName = Task::getTableName();

        $updateData = [
            'standard_result' => json_encode($standardResult, JSON_UNESCAPED_UNICODE),
            'slot_count' => $this->slotCount,
            'fusion_status' => $this->fusionStatus,
            'updated_at' => time(),
        ];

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

            Yii::info("V2融合结果已保存到数据库: {$taskId}，题目数: " . count($this->questions), 'tutor');
        } catch (\Exception $e) {
            Yii::error("保存V2融合结果失败: " . $e->getMessage(), 'tutor');
        }
    }

    // ============================================================
    // 辅助方法
    // ============================================================

    /**
     * 提取题号
     */
    protected function extractQuestionNum($stemText)
    {
        // 匹配 "二、" "2." 等格式
        if (preg_match('/^([一二三四五六七八九十]+)[、、．.．]/u', $stemText, $m)) {
            return $this->chineseToArabic($m[1]);
        }
        if (preg_match('/^(\d+)[、、．.．]/u', $stemText, $m)) {
            return intval($m[1]);
        }
        return 0;
    }

    /**
     * 清理题干（去除题号和分值）
     */
    protected function cleanStem($stemText)
    {
        // 去除题号（中文数字：一、二、三...）
        $text = preg_replace('/^[一二三四五六七八九十]+[、、．.．]\s*/u', '', $stemText);
        // 去除题号（阿拉伯数字：1.、2.、3. 等）
        $text = preg_replace('/^\d+[、、．.．]\s*/u', '', $text);
        // 去除题号（带括号的数字：(1)、(2) 等）
        $text = preg_replace('/^\(\d+\)\s*/u', '', $text);
        // 去除题号（带方括号的数字：[1]、[2] 等）
        $text = preg_replace('/^\[\d+\]\s*/u', '', $text);

        // 清理分值标记（如 "(5分)"、"（10分）"、"5分"）
        // 右括号可选，以处理 API 返回不完整的情况
        $text = preg_replace('/[（(]\s*\d+\s*分\s*[）)]?/u', '', $text);
        $text = preg_replace('/^\d+\s*分\s*/u', '', $text);

        return trim($text);
    }

    /**
     * 提取分值
     */
    protected function extractScore($stemText)
    {
        if (preg_match('/[（(](\d+)\s*分[）)]/u', $stemText, $m)) {
            return intval($m[1]);
        }
        return 0;
    }

    /**
     * 格式化展示题号
     */
    protected function formatDisplayNum($questionNum, $stemText)
    {
        if ($questionNum > 0) {
            return (string)$questionNum;
        }

        // 从题干中提取
        if (preg_match('/^([一二三四五六七八九十]+)[、、．.．]/u', $stemText, $m)) {
            return $m[1];
        }
        if (preg_match('/^(\d+)[、、．.．]/u', $stemText, $m)) {
            return $m[1];
        }

        return '?';
    }

    /**
     * 中文数字转阿拉伯数字
     */
    protected function chineseToArabic($chinese)
    {
        $map = [
            '一' => 1, '二' => 2, '三' => 3, '四' => 4, '五' => 5,
            '六' => 6, '七' => 7, '八' => 8, '九' => 9, '十' => 10,
        ];
        return $map[$chinese] ?? 0;
    }

    /**
     * 四角坐标转矩形
     */
    protected function pointsToRect($points)
    {
        if (empty($points)) {
            return ['x_min' => 0, 'x_max' => 0, 'y_min' => 0, 'y_max' => 0];
        }

        $xValues = array_column($points, 'x');
        $yValues = array_column($points, 'y');

        return [
            'x_min' => min($xValues),
            'x_max' => max($xValues),
            'y_min' => min($yValues),
            'y_max' => max($yValues),
        ];
    }

    /**
     * questionArea转矩形
     */
    protected function questionAreaToRect($questionArea)
    {
        if (empty($questionArea)) {
            return ['x_min' => 0, 'x_max' => 0, 'y_min' => 0, 'y_max' => 0];
        }

        return [
            'x_min' => $questionArea['left_x'] ?? 0,
            'x_max' => $questionArea['right_x'] ?? 0,
            'y_min' => $questionArea['left_y'] ?? 0,
            'y_max' => $questionArea['right_y'] ?? 0,
        ];
    }

    /**
     * handwritingArea转矩形
     */
    protected function hwAreaToRect($hwArea)
    {
        if (empty($hwArea)) {
            return ['x_min' => 0, 'x_max' => 0, 'y_min' => 0, 'y_max' => 0];
        }

        return [
            'x_min' => $hwArea['left_x'] ?? 0,
            'x_max' => $hwArea['right_x'] ?? 0,
            'y_min' => $hwArea['top'] ?? 0,
            'y_max' => $hwArea['bottom'] ?? 0,
        ];
    }

    /**
     * 计算Y轴重叠度
     */
    protected function yOverlapRatio($area1, $area2)
    {
        $y1Min = $area1['y_min'] ?? 0;
        $y1Max = $area1['y_max'] ?? 0;
        $y2Min = $area2['y_min'] ?? 0;
        $y2Max = $area2['y_max'] ?? 0;

        if ($y1Max <= $y2Min || $y2Max <= $y1Min) {
            return 0; // 无重叠
        }

        $overlap = min($y1Max, $y2Max) - max($y1Min, $y2Min);
        $minHeight = min($y1Max - $y1Min, $y2Max - $y2Min);

        if ($minHeight <= 0) {
            return 0;
        }

        return $overlap / $minHeight;
    }

    /**
     * 检查点是否在矩形内
     */
    protected function isPointInRect($y, $x, $rect)
    {
        return $x >= $rect['x_min'] && $x <= $rect['x_max']
            && $y >= $rect['y_min'] && $y <= $rect['y_max'];
    }

    /**
     * 从reason中提取学生答案
     */
    protected function extractStudentAnswerFromReason($reason)
    {
        if (empty($reason)) {
            return '';
        }

        $patterns = [
            // === 最高优先级：明确指示学生答案的模式 ===
            '/学生作答[为]?\\s*([^\\s，。；、]+)/u',           // "学生作答为2"
            '/学生答案[为]?\\s*([^\\s，。；、]+)/u',           // "学生答案为2"
            '/用户作答[的为]?\\s*([^，。；、]+?)(?:，|。|$)/u',
            '/识别作答[为]?\\s*([^，。；、]+?)(?:，|。|$)/u',
            '/作答[为]?\\s*([^，。；、]+?)(?:，|。|$)/u',
            // === 匹配 "200减198的结果为2" ===
            '/减\\s*\\d+\\s*的\\s*结果\\s*[为:：]?\\s*(\\d+)/u',
            // === 匹配 "计算结果为2" ===
            '/计算\\s*结果\\s*[为:：]?\\s*(\\d+)/u',
            // === 新增：匹配 "结果计算正确" 的情况 ===
            '/结果计算正确/u',
            // === 新增：Python 算法高优先级模式 ===
            '/用户将[^\\s，。]*写为\\s*([^\\s，。]+)/u',
            '/用户结果[为:：]\\s*([^\\s，。]+)/u',
            // === 严格匹配 "数字运算符数字=数字" 只取最后一个等号后的数字（最终答案）===
            // 先不在这里匹配，改为在回退逻辑中处理
            // === 原有模式 ===
            '/(?:最终)?结果[填写为]?\\s*(\\d+)/u',
            '/竖式结果[为]?\\s*(\\d+)/u',
            '/[=＝]\\s*(\\d+)\\s*(?:无误|正确)/u',
            '/答案[为是]?\\s*(\\d+)/u',
            '/(\\d+)\\s*(?:与|和)\\s*(?:正确|标准)/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $reason, $matches)) {
                $answer = trim($matches[1]);
                // 过滤非数值答案中的关键词
                if (in_array($answer, ['一致', '不符', '错误', '正确', '无', '未'])) {
                    continue;
                }
                // 只返回数值答案
                if (preg_match('/^\d+$/', $answer)) {
                    return $answer;
                }
            }
        }

        // === 回退逻辑：只提取字符串末尾的 "=数字"（避免匹配中间步骤）===
        if (preg_match('#[=＝]\s*(\d+)\s*$#u', $reason, $matches)) {
            return $matches[1];
        }

        return '';
    }

    /**
     * 从reason中提取正确答案
     */
    protected function extractCorrectAnswerFromReason($reason)
    {
        if (empty($reason)) {
            return '';
        }

        $patterns = [
            // === 新增：匹配 "数字运算符数字=数字" 格式（如 "456×2=912"）===
            '#\d+\s*[×xX*÷/+-]\s*\d+\s*=\s*(\d+)#u',      // "456×2=912" → 912
            // === 新增：匹配 "=数字" 在字符串末尾（如 "...=912"）===
            '#[=＝]\s*(\d+)\s*$#u',                   // "=912" at end → 912
            // === 新增：Python 算法高优先级模式 ===
            '/经计算[^\s=]*[=＝]\s*(\d+)/u',                     // "经计算85×7=595"
            '/计算结果[为:：]\s*(\d+)/u',                         // "计算结果为790"
            '/答案为\s*([^\s，。]+)/u',                           // "答案为384千克"
            '/共卖出\s*(\d+)\s*千克/u',                           // "共卖出384千克"
            '/共买了?\s*(\d+)\s*千克/u',                          // "共买/共买了384千克"
            '/计算过程[^，。]*[=＝]\s*(\d+)\s*无误/u',             // "计算过程...=384无误"
            // === 原有模式 ===
            // 模式1: "正确结果为XXX" 或 "正确答案为XXX"
            '/正确结果[为]?\s*(\d+)/u',
            '/正确答案[为]?\s*(\d+)/u',
            // 模式2: "应为XXX"
            '/(?:正确)?结果应为\s*(\d+)/u',
            // 模式3: "标准答案为XXX"
            '/标准答案[为]?\s*(\d+)/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $reason, $matches)) {
                $answer = trim($matches[1]);
                if (preg_match('/^\d+$/', $answer)) {
                    return $answer;
                }
            }
        }

        // === 回退逻辑：提取最后一个 "=数字"（通常是正确结果）===
        if (preg_match_all('#[=＝]\s*(\d+)#u', $reason, $allMatches)) {
            $lastMatch = end($allMatches[1]);
            if (preg_match('/\d+/', $lastMatch)) {
                return $lastMatch;
            }
        }

        return '';
    }
}
