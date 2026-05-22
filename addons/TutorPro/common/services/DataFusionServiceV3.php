<?php

namespace addons\TutorPro\common\services;

use Yii;
use yii\base\Component;
use addons\TutorPro\common\models\Task;

/**
 * 数据融合服务 V3 - 通用融合方案
 *
 * 核心策略：以 correct API 为主骨架，paper_cut 为补充数据源
 */
class DataFusionServiceV3 extends Component
{
    const FUSION_PENDING = 'pending';
    const FUSION_PROCESSING = 'processing';
    const FUSION_COMPLETED = 'completed';
    const FUSION_FAILED = 'failed';

    const CR = 1;  // 正确
    const CW = 2;  // 错误
    const CU = 3;  // 未答
    const CX = 0;  // 未知

    public $standardResult = '';
    public $questionCount = 0;
    public $slotCount = 0;
    public $fusionStatus = self::FUSION_PENDING;
    public $fusionError = '';
    public $apiSuccessFlags = [];

    protected $questions = [];
    protected $summary = [];

    protected $correctResult = null;
    protected $paperCutResult = null;
    protected $docAnalysisResult = null;
    protected $paddleVLResult = null;
    protected $rawPaperCutQuestions = [];

    // ========================================================================
    // 主入口
    // ========================================================================

    public function fuse($taskId, $paddleResult, $paperCutResult, $correctResult, $docAnalysisResult, $options = [])
    {
        try {
            $this->fusionStatus = self::FUSION_PROCESSING;
            $this->questions = [];
            $this->apiSuccessFlags = [];
            $this->summary = ['total'=>0,'correct'=>0,'wrong'=>0,'unanswered'=>0,'accuracy'=>0];

            Yii::info("[V3] 开始融合: {$taskId}", 'tutor');

            $this->setApiResults($paddleResult, $paperCutResult, $correctResult, $docAnalysisResult);

            // 步骤1: 从 correct API 构建题目列表
            $this->questions = $this->buildQuestionsFromCorrect();
            if (empty($this->questions)) {
                $this->fusionStatus = self::FUSION_FAILED;
                $this->fusionError = 'correct API 无有效数据';
                return $this->buildReturn(false, []);
            }

            // 步骤2: 从 paper_cut 补充 stem/score
            $this->enrichWithPaperCut();

            // 步骤3: 为竖式/填空等多题组提取子题 stem
            $this->extractSubStems();

            // 步骤4: 补充缺失的 stem（从 reason 提取）
            $this->fillMissingStems();

            // 步骤5: 补充缺失的 student_answer（从 handwriting 和 doc_analysis）
            $this->fillMissingAnswers();

            // 步骤6: 计算汇总
            $this->calculateSummary();

            // 步骤7: 构建输出
            $standardResult = $this->buildStandardResult();
            $this->fusionStatus = self::FUSION_COMPLETED;
            $this->questionCount = count($this->questions);

            if (!empty($taskId)) {
                $this->saveToDatabase($taskId, $standardResult);
            }

            return $this->buildReturn(true, $standardResult);

        } catch (\Exception $e) {
            $this->fusionStatus = self::FUSION_FAILED;
            $this->fusionError = 'V3异常: ' . $e->getMessage();
            Yii::error("[V3] " . $e->getMessage() . "\n" . $e->getTraceAsString(), 'tutor');
            return $this->buildReturn(false, []);
        }
    }

    // ========================================================================
    // API 数据设置
    // ========================================================================

    protected function setApiResults($paddleResult, $paperCutResult, $correctResult, $docAnalysisResult)
    {
        // Correct
        if ($correctResult !== null) {
            $this->correctResult = isset($correctResult['raw_result']) ? $correctResult['raw_result'] : $correctResult;
            $this->apiSuccessFlags['correct'] = true;
        } else {
            $this->correctResult = [];
            $this->apiSuccessFlags['correct'] = false;
        }

        // PaperCut
        if ($paperCutResult !== null) {
            $raw = isset($paperCutResult['raw_result']) ? $paperCutResult['raw_result'] : $paperCutResult;
            $this->paperCutResult = isset($raw['raw_response']) ? $raw['raw_response'] : $raw;
            if (isset($this->paperCutResult['qus_result'])) {
                $this->rawPaperCutQuestions = $this->paperCutResult['qus_result'];
            }
            $this->apiSuccessFlags['paper_cut'] = true;
        } else {
            $this->paperCutResult = [];
            $this->rawPaperCutQuestions = [];
            $this->apiSuccessFlags['paper_cut'] = false;
        }

        // DocAnalysis
        if ($docAnalysisResult !== null) {
            $raw = isset($docAnalysisResult['raw_result']) ? $docAnalysisResult['raw_result'] : $docAnalysisResult;
            $this->docAnalysisResult = isset($raw['raw_response']) ? $raw['raw_response'] : $raw;
            $this->apiSuccessFlags['doc_analysis'] = true;
        } else {
            $this->docAnalysisResult = [];
            $this->apiSuccessFlags['doc_analysis'] = false;
        }

        $this->paddleVLResult = $paddleResult ?? [];
        $this->apiSuccessFlags['paddle_vl'] = $paddleResult !== null;
    }

    // ========================================================================
    // 步骤1: 从 correct API 构建题目列表
    // ========================================================================

    protected function buildQuestionsFromCorrect()
    {
        $c = $this->correctResult;
        // correct API 可能嵌套在 result 键下：{ error_code, result: { imageResults: [...] } }
        if (isset($c['result']['imageResults']) && !isset($c['imageResults'])) {
            $c = $c['result'];
        }
        if (empty($c) || !isset($c['imageResults'][0]['result'])) return [];

        $finished = $c['is_all_finished'] ?? $c['isAllFinished'] ?? true;
        if ($finished === false) return [];

        $results = $c['imageResults'][0]['result'];
        $questions = [];
        $idx = 0;

        foreach ($results as $ri => $result) {
            $type = (string)($result['type'] ?? '0');
            $slots = $result['slot'] ?? [];
            $qa = $result['questionArea'] ?? null;
            $qid = $result['questionId'] ?? '';
            $cropUrl = $result['cropUrl'] ?? '';

            // questionArea 可能是嵌套数组
            if (is_array($qa) && !empty($qa) && isset($qa[0]['left_x'])) {
                $qa = $qa[0];
            }

            if (empty($slots)) continue;

            // 根据题型决定展开策略
            $expanded = $this->expandQuestionGroup($ri, $type, $slots, $qa, $qid, $cropUrl, $idx);
            foreach ($expanded as $q) {
                $questions[] = $q;
                $idx++;
            }
        }

        Yii::info("[V3] 构建 " . count($questions) . " 道题", 'tutor');
        return $questions;
    }

    protected function expandQuestionGroup($ri, $type, $slots, $qa, $qid, $cropUrl, &$idx)
    {
        if ($type === '17' || $type === '902') {
            return $this->expandVerticalCalc($ri, $type, $slots, $qa, $qid, $cropUrl, $idx);
        }
        // 其他类型：每个 slot = 1题
        $questions = [];
        foreach ($slots as $si => $slot) {
            $questions[] = $this->slotToQuestion($slot, $ri, $type, $idx + $si, $qid, $qa, $cropUrl);
        }
        return $questions;
    }

    /**
     * 竖式计算：合并 2 个 slot 为 1 题
     */
    protected function expandVerticalCalc($ri, $type, $slots, $qa, $qid, $cropUrl, &$idx)
    {
        $questions = [];

        if (count($slots) >= 2) {
            $reason = $this->mergeReasons($slots);
            $cr = $this->calcGroupResult($slots);
            $sa = $this->extractStudentAnswer($reason);
            $ca = $this->extractCorrectAnswer($reason);
            if (empty($sa) && !empty($ca) && $cr === self::CR) $sa = $ca;

            $questions[] = [
                'index' => $idx,
                'result_idx' => $ri,
                'correct_type' => $type,
                'type' => '3',
                'type_name' => '竖式计算',
                'stem' => '',
                'full_stem' => '',
                'score' => 0,
                'student_answer' => $sa,
                'correct_answer' => $ca,
                'student_answer_source' => !empty($sa) ? 'correct' : '',
                'correct_answer_source' => !empty($ca) ? 'correct' : '',
                'is_correct' => $cr === self::CR ? true : ($cr === self::CW ? false : null),
                'correction_mark' => $cr === self::CR ? '√' : ($cr === self::CW ? '×' : ''),
                'correctResult' => $cr,
                'reason' => $reason,
                'analysis' => $reason,
                'solution_approach' => $reason,
                'location' => $qa ?? [],
                'questionArea' => $qa ?? [],
                'cropUrl' => $cropUrl,
                'handwriting_areas' => $this->collectHW($slots),
                'correct_slots' => [[
                    'correctResult' => $cr,
                    'questionId' => $qid,
                    'type' => $type,
                    'questionArea' => $qa ?? [],
                    'inner_slots' => $slots,
                    'merged_reason' => $reason,
                    'stem' => '',
                    'stem_source' => '',
                    'student_answer' => $sa,
                    'correct_answer' => $ca,
                    'slot_count' => count($slots),
                    'solution_approach' => $reason,
                    'analysis' => $reason,
                    'full_stem' => '',
                ]],
                'question_id_v2' => $qid,
            ];
            // idx 只增1（合并为一道题）
        } else {
            foreach ($slots as $si => $slot) {
                $questions[] = $this->slotToQuestion($slot, $ri, $type, $idx + $si, $qid, $qa, $cropUrl);
            }
        }

        return $questions;
    }

    protected function slotToQuestion($slot, $ri, $correctType, $globalIdx, $qid, $qa, $cropUrl)
    {
        $reason = $slot['reason'] ?? '';
        $cr = $slot['correctResult'] ?? self::CX;
        $isCorrect = $cr === self::CR ? true : ($cr === self::CW ? false : null);

        $sa = $this->extractStudentAnswer($reason);
        $ca = $this->extractCorrectAnswer($reason);
        if (empty($sa) && !empty($ca) && $isCorrect === true) $sa = $ca;

        $typeCode = $this->resolveTypeCode($correctType);
        $typeName = $this->resolveTypeName($correctType, $reason);

        return [
            'index' => $globalIdx,
            'result_idx' => $ri,
            'correct_type' => (string)$correctType,
            'type' => $typeCode,
            'type_name' => $typeName,
            'stem' => '',
            'full_stem' => '',
            'score' => 0,
            'student_answer' => $sa,
            'correct_answer' => $ca,
            'student_answer_source' => !empty($sa) ? 'correct' : '',
            'correct_answer_source' => !empty($ca) ? 'correct' : '',
            'is_correct' => $isCorrect,
            'correction_mark' => $isCorrect === true ? '√' : ($isCorrect === false ? '×' : ''),
            'correctResult' => $cr,
            'reason' => $reason,
            'analysis' => $reason,
            'solution_approach' => $reason,
            'location' => $qa ?? [],
            'questionArea' => $qa ?? [],
            'cropUrl' => $cropUrl ?? '',
            'handwriting_areas' => isset($slot['handwritingArea']) ? [$this->hwToRect($slot['handwritingArea'])] : [],
            'correct_slots' => [[
                'correctResult' => $cr,
                'questionId' => $qid,
                'type' => $correctType,
                'questionArea' => $qa ?? [],
                'inner_slots' => [$slot],
                'merged_reason' => $reason,
                'stem' => '',
                'stem_source' => '',
                'student_answer' => $sa,
                'correct_answer' => $ca,
                'slot_count' => 1,
                'solution_approach' => $reason,
                'analysis' => $reason,
                'full_stem' => '',
            ]],
            'question_id_v2' => $qid,
        ];
    }

    // ========================================================================
    // 步骤2: 从 paper_cut 补充 stem 和 score
    // ========================================================================

    protected function enrichWithPaperCut()
    {
        if (empty($this->rawPaperCutQuestions)) return;

        // 构建 paper_cut 区域列表
        $pcAreas = [];
        foreach ($this->rawPaperCutQuestions as $i => $pc) {
            $pts = $pc['qus_location']['points'] ?? [];
            $stem = $pc['elem_text']['stem_text'] ?? '';
            $pcAreas[] = [
                'idx' => $i,
                'stem' => $stem,
                'clean_stem' => $this->cleanStem($stem),
                'score' => $this->extractScore($stem),
                'area' => $this->ptsToRect($pts),
            ];
        }

        $pcCount = count($pcAreas);
        $qCount = count($this->questions);
        if ($pcCount === 0 || $qCount === 0) return;

        // 按 result_idx 分组题目
        $byResult = [];
        foreach ($this->questions as $qi => $q) {
            $ri = $q['result_idx'] ?? 0;
            $byResult[$ri][] = $qi;
        }
        $resultKeys = array_keys($byResult);
        $resultCount = count($resultKeys);

        // 尝试 Y 坐标匹配
        $anyMatched = false;
        foreach ($this->questions as $qi => &$q) {
            $qa = $q['questionArea'] ?? [];
            $qArea = [
                'y_min' => $qa['left_y'] ?? 0,
                'y_max' => $qa['right_y'] ?? ($qa['left_y'] ?? 0),
            ];

            $bestIdx = -1;
            $bestOvlp = 0;
            foreach ($pcAreas as $pci => $pc) {
                $ovlp = $this->yOverlap($qArea, $pc['area']);
                if ($ovlp > $bestOvlp) { $bestOvlp = $ovlp; $bestIdx = $pci; }
            }

            if ($bestIdx >= 0 && $bestOvlp > 0.15) {
                $this->applyPcToQuestion($q, $pcAreas[$bestIdx]);
                $anyMatched = true;
            }
        }

        // 回退到顺序匹配
        if (!$anyMatched) {
            if ($resultCount === $pcCount) {
                // 一一对应
                foreach ($resultKeys as $pos => $ri) {
                    if (!isset($pcAreas[$pos])) continue;
                    foreach ($byResult[$ri] as $qi) {
                        $this->applyPcToQuestion($this->questions[$qi], $pcAreas[$pos]);
                    }
                }
            } else {
                // 按面积比例分配
                $this->enrichByDistribution($pcAreas, $byResult, $resultKeys);
            }
        }
    }

    protected function applyPcToQuestion(&$q, $pc)
    {
        if (empty($q['stem']) && !empty($pc['clean_stem'])) {
            $q['stem'] = $pc['clean_stem'];
            $q['full_stem'] = $pc['stem'];
            $q['stem_source'] = 'paper_cut';
            foreach ($q['correct_slots'] as &$cs) {
                if (empty($cs['stem'])) {
                    $cs['stem'] = $pc['clean_stem'];
                    $cs['stem_source'] = 'paper_cut';
                    $cs['full_stem'] = $pc['stem'];
                }
            }
        }
        if (($q['score'] ?? 0) == 0 && ($pc['score'] ?? 0) > 0) {
            $q['score'] = $pc['score'];
        }
    }

    protected function enrichByDistribution($pcAreas, $byResult, $resultKeys)
    {
        $pcCount = count($pcAreas);
        $rCount = count($resultKeys);
        $perPc = [];
        $rem = $rCount;
        for ($i = 0; $i < $pcCount; $i++) {
            $perPc[$i] = ($i === $pcCount - 1) ? $rem : max(1, (int)floor($rem / ($pcCount - $i)));
            $rem -= $perPc[$i];
        }

        $rPos = 0;
        foreach ($pcAreas as $pci => $pc) {
            for ($j = 0; $j < ($perPc[$pci] ?? 0) && $rPos < $rCount; $j++, $rPos++) {
                $ri = $resultKeys[$rPos];
                foreach ($byResult[$ri] as $qi) {
                    $this->applyPcToQuestion($this->questions[$qi], $pc);
                }
            }
        }
    }

    // ========================================================================
    // 步骤3: 为多题组提取子题 stem
    // ========================================================================

    protected function extractSubStems()
    {
        // 按 full_stem 分组，找到共享同一 paper_cut 区域的多个题目
        $groups = [];
        foreach ($this->questions as $qi => $q) {
            $fs = $q['full_stem'] ?? '';
            if (empty($fs)) continue;
            $key = md5($fs);
            $groups[$key][] = $qi;
        }

        foreach ($groups as $key => $indices) {
            if (count($indices) <= 1) continue;

            $fullStem = $this->questions[$indices[0]]['full_stem'] ?? '';
            $subStems = $this->extractMathExpressions($fullStem);

            if (count($subStems) === count($indices)) {
                $matched = $this->matchSlotsToSubStems($indices, $subStems);
                if ($matched) {
                    Yii::info("[V3] 子题stem匹配: " . count($subStems) . "个子题", 'tutor');
                }
            } elseif (count($subStems) > 0 && count($subStems) !== count($indices)) {
                // 数量不匹配时，尝试按顺序分配
                Yii::info("[V3] 子题数量不匹配: subStems=" . count($subStems) . " questions=" . count($indices), 'tutor');
            }
        }
    }

    /**
     * 从 fullStem 提取数学算式列表
     */
    protected function extractMathExpressions($text)
    {
        $exprs = [];
        // 匹配各种数学算式
        if (preg_match_all('#(\d+\s*[×xX*÷\/]\s*\d+(?:\s*[×xX*÷\/]\s*\d+)*(?:\s*[-+]\s*\d+)*|\(\d+\s*[-+]\s*\d+\)\s*[×xX*÷\/]\s*\d+)#u', $text, $m)) {
            foreach ($m[1] as $expr) {
                $expr = trim($expr);
                if (mb_strlen($expr) > 2) $exprs[] = $expr;
            }
        }
        return $exprs;
    }

    /**
     * 通过 reason 中的算式匹配 slot 到子题，并分配 stem
     */
    protected function matchSlotsToSubStems($indices, $subStems)
    {
        // 为每个 question 尝试匹配
        $matched = [];
        foreach ($indices as $qi) {
            $reason = $this->questions[$qi]['reason'] ?? '';
            $bestStemIdx = null;
            $bestScore = 0;

            foreach ($subStems as $si => $stem) {
                $score = $this->matchExprToReason($stem, $reason);
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestStemIdx = $si;
                }
            }

            if ($bestStemIdx !== null && $bestScore > 0 && !isset($matched[$bestStemIdx])) {
                $matched[$bestStemIdx] = $qi;
            }
        }

        // 应用匹配结果
        $allMatched = count($matched) === count($subStems);
        if ($allMatched) {
            foreach ($matched as $stemIdx => $qi) {
                $stem = $subStems[$stemIdx];
                $this->questions[$qi]['stem'] = $stem;
                $this->questions[$qi]['stem_source'] = 'sub_stem_match';
                foreach ($this->questions[$qi]['correct_slots'] as &$cs) {
                    $cs['stem'] = $stem;
                    $cs['stem_source'] = 'sub_stem_match';
                }
            }
        }

        return $allMatched;
    }

    /**
     * 计算 reason 与 stem 算式的匹配分数
     */
    protected function matchExprToReason($stemExpr, $reason)
    {
        // 标准化算式：去空格
        $normStem = preg_replace('/\s+/', '', $stemExpr);
        $normReason = preg_replace('/\s+/', '', $reason);

        // 直接包含
        if (strpos($normReason, $normStem) !== false) return 10;

        // 提取数字比较
        preg_match_all('#\d+#', $normStem, $stemNums);
        preg_match_all('#\d+#', $normReason, $reasonNums);
        $stemSet = array_flip($stemNums[0] ?? []);
        $match = 0;
        foreach ($reasonNums[0] ?? [] as $n) {
            if (isset($stemSet[$n])) $match++;
        }
        return count($stemNums[0] ?? []) > 0 ? $match / count($stemNums[0]) : 0;
    }

    // ========================================================================
    // 步骤4: 补充缺失 stem（从 reason 提取）
    // ========================================================================

    protected function fillMissingStems()
    {
        foreach ($this->questions as &$q) {
            if (!empty($q['stem'])) continue;
            $reason = $q['reason'] ?? '';
            if (empty($reason)) continue;

            $stem = $this->extractStemFromReason($reason);
            if (!empty($stem)) {
                $q['stem'] = $stem;
                $q['stem_source'] = 'reason';
                foreach ($q['correct_slots'] as &$cs) {
                    if (empty($cs['stem'])) { $cs['stem'] = $stem; $cs['stem_source'] = 'reason'; }
                }
            }
        }
    }

    // ========================================================================
    // 步骤5: 补充缺失的 student_answer
    // ========================================================================

    protected function fillMissingAnswers()
    {
        foreach ($this->questions as &$q) {
            // 如果学生答案为空但题目正确，用正确答案回填
            if (empty($q['student_answer']) && !empty($q['correct_answer'])) {
                if ($q['is_correct'] === true) {
                    $q['student_answer'] = $q['correct_answer'];
                    $q['student_answer_source'] = 'correct_fallback';
                }
            }

            // 处理 "与正确结果一致" 的情况
            if (empty($q['student_answer'])) {
                $reason = $q['reason'] ?? '';
                if (preg_match('/与正确(?:结果|答案)一致/u', $reason)) {
                    $ca = $q['correct_answer'] ?? '';
                    if (empty($ca)) {
                        $ca = $this->extractCorrectAnswer($reason);
                    }
                    if (!empty($ca)) {
                        $q['student_answer'] = $ca;
                        $q['student_answer_source'] = 'correct_match';
                    }
                }
            }

            // 从 stem 计算正确答案（仅当 correct_answer 为空时）
            if (empty($q['correct_answer']) && !empty($q['stem'])) {
                $expr = $this->extractMathExpr($q['stem']);
                if (!empty($expr)) {
                    $result = $this->safeEval($expr);
                    if ($result !== null) {
                        $q['correct_answer'] = (string)$result;
                        $q['correct_answer_source'] = 'calc';
                    }
                }
            }
        }
    }

    // ========================================================================
    // 智能答案提取（核心）
    // ========================================================================

    protected function extractStudentAnswer($reason)
    {
        if (empty($reason)) return '';

        // 选择题
        if (preg_match('/用户选(?:择)?(?:了)?\s*([A-D])/u', $reason, $m)) return $m[1];
        if (preg_match('/识别到用户(?:选|填)(?:写)?(?:了)?\s*([A-D])/u', $reason, $m)) return $m[1];

        // 比较符号
        if (preg_match('/用户填(?:写)?(?:了)?\s*([><=])/u', $reason, $m)) return $m[1];

        // "作答为780" - 紧跟数字
        if (preg_match('/(?:用户)?作答为\s*(\d+)/u', $reason, $m)) return $m[1];

        // "作答结果为595" / "作答结果595"
        if (preg_match('/作答结果(?:为|是)?\s*(\d+)/u', $reason, $m)) return $m[1];

        // "用户作答的计算结果630" / "用户作答630"
        if (preg_match('/用户作答(?:的)?(?:计算)?结果(?:为|是)?\s*(\d+)/u', $reason, $m)) return $m[1];

        // "用户填写780"
        if (preg_match('/用户填(?:写)?(?:了)?\s*(\d+)/u', $reason, $m)) return $m[1];

        // "用户作答XXX" - 文字答案（排除描述性前缀）
        if (preg_match('/(?:用户)?作答(?:为)?\s*([^，。；、]+?)(?:，|。|；|$)/u', $reason, $m)) {
            $ans = trim($m[1]);
            if (!preg_match('/^(结果|过程|内容|步骤|列式|计算|未|的|中|有|为|不)/u', $ans) && $this->isValidAnswer($ans)) {
                return $ans;
            }
        }

        // 算式=数字 格式（如 "260×3=780"）
        if (preg_match('#\d+\s*[×xX*÷\/+\-]\s*\d+\s*[=＝]\s*(\d+)#u', $reason, $m)) return $m[1];

        // 末尾 =数字
        if (preg_match('#[=＝]\s*(\d+)\s*$#u', $reason, $m)) return $m[1];

        // 带单位数字
        if (preg_match('/(\d+)\s*(千克|克|米|厘米|毫米|平方厘米|平方米|元|角|分|吨)/u', $reason, $m)) {
            return $m[1] . $m[2];
        }

        return '';
    }

    protected function extractCorrectAnswer($reason)
    {
        if (empty($reason)) return '';

        // 选择题
        if (preg_match('/正确选项(?:应为)?(?:是)?\s*([A-D])/u', $reason, $m)) return $m[1];
        if (preg_match('/对应选项\s*([A-D])/u', $reason, $m)) return $m[1];

        // 明确指示（优先于算式匹配）
        if (preg_match('/正确结果(?:应为)?(?:是)?[为]?\s*(\d+)/u', $reason, $m)) return $m[1];
        if (preg_match('/正确答案(?:应为)?(?:是)?[为]?\s*(\d+)/u', $reason, $m)) return $m[1];
        if (preg_match('/(?:正确)?结果应为\s*(\d+)/u', $reason, $m)) return $m[1];
        if (preg_match('/标准答案[为]?\s*(\d+)/u', $reason, $m)) return $m[1];

        // "答案为XXX"
        if (preg_match('/答案为\s*([^\s，。]+)/u', $reason, $m)) {
            if ($this->isValidAnswer($m[1])) return $m[1];
        }

        // "经计算...=数字"
        if (preg_match('#经计算[^=]*[=＝]\s*(\d+)#u', $reason, $m)) return $m[1];

        // 算式=数字（较低优先级，可能是中间步骤）
        if (preg_match('#\d+\s*[×xX*÷\/+\-]\s*\d+\s*[=＝]\s*(\d+)#u', $reason, $m)) return $m[1];

        // 末尾 =数字 回退
        if (preg_match_all('#[=＝]\s*(\d+)#u', $reason, $all)) {
            $last = end($all[1]);
            if (preg_match('/^\d+$/', $last)) return $last;
        }

        return '';
    }

    protected function extractStemFromReason($reason)
    {
        if (empty($reason)) return '';

        // 数学表达式
        if (preg_match('#(\d+\s*[×xX*÷\/]\s*\d+(?:\s*[×xX*÷\/]\s*\d+)*)#u', $reason, $m)) {
            return $m[1];
        }
        // "题目询问/要求XXX"
        if (preg_match('/题目(?:询问|要求|为)([^，。；]+?)(?:，|。|；|$)/u', $reason, $m)) {
            $s = trim($m[1]);
            if (mb_strlen($s) > 3 && mb_strlen($s) < 80) return $s;
        }
        return '';
    }

    // ========================================================================
    // 数学计算
    // ========================================================================

    protected function extractMathExpr($text)
    {
        $text = preg_replace('#=\s*\d*$#u', '', $text);
        // 带括号表达式
        if (preg_match('#\(\d+\s*[-+]\s*\d+\)\s*[×xX*÷\/]\s*\d+#u', $text, $m)) {
            return $this->normalizeExpr($m[0]);
        }
        // 多运算符
        if (preg_match('#\d+\s*[-+]\s*\d+\s*[×xX*÷\/]\s*\d+#u', $text, $m)) {
            return $this->normalizeExpr($m[0]);
        }
        if (preg_match('#\d+\s*[×xX*÷\/]\s*\d+\s*[×xX*÷\/]\s*\d+#u', $text, $m)) {
            return $this->normalizeExpr($m[0]);
        }
        // 简单表达式
        if (preg_match('#\d+\s*[×xX*÷\/]\s*\d+#u', $text, $m)) {
            return $this->normalizeExpr($m[0]);
        }
        return '';
    }

    protected function normalizeExpr($expr)
    {
        $expr = str_replace([' ', '　'], '', $expr);
        $expr = str_replace(['×', 'x', 'X'], '*', $expr);
        $expr = str_replace('÷', '/', $expr);
        return $expr;
    }

    protected function safeEval($expr)
    {
        if (!preg_match('#^[\d+\-*/().\s]+$#', $expr)) return null;
        try {
            return eval('return ' . $expr . ';');
        } catch (\Exception $e) {
            return null;
        }
    }

    // ========================================================================
    // 辅助方法
    // ========================================================================

    protected function resolveTypeName($correctType, $reason = '')
    {
        $ct = (string)$correctType;
        if ($ct === '2') {
            if (!empty($reason)) {
                if (preg_match('/选项|选[ABCDA]/u', $reason)) return '选择题';
                if (preg_match('/正确|错误|对|错/u', $reason)) return '判断题';
            }
            return '填空题';
        }
        $map = ['1'=>'速算','3'=>'脱式计算','4'=>'填空题','5'=>'应用题','17'=>'竖式计算','19'=>'综合题','902'=>'竖式计算'];
        return $map[$ct] ?? '未知';
    }

    protected function resolveTypeCode($correctType)
    {
        $map = ['1'=>'3','2'=>'2','3'=>'3','4'=>'2','5'=>'5','17'=>'3','19'=>'5','902'=>'3'];
        return $map[(string)$correctType] ?? '0';
    }

    protected function mergeReasons($slots)
    {
        $r = [];
        foreach ($slots as $s) { if (!empty($s['reason'])) $r[] = $s['reason']; }
        return implode('; ', $r);
    }

    protected function calcGroupResult($slots)
    {
        $allCorrect = true; $has = false;
        foreach ($slots as $s) {
            $cr = $s['correctResult'] ?? self::CX;
            if ($cr === self::CR) $has = true;
            if ($cr === self::CW) { $allCorrect = false; $has = true; }
        }
        if (!$has) return self::CX;
        return $allCorrect ? self::CR : self::CW;
    }

    protected function collectHW($slots)
    {
        $a = [];
        foreach ($slots as $s) {
            if (!empty($s['handwritingArea'])) $a[] = $this->hwToRect($s['handwritingArea']);
        }
        return $a;
    }

    protected function isValidAnswer($a)
    {
        if (empty($a)) return false;
        return !in_array($a, ['一致','不符','错误','正确','无','未','有','是','不','的']);
    }

    protected function cleanStem($text)
    {
        $t = preg_replace('/^[一二三四五六七八九十]+[、、．.．]\s*/u', '', $text);
        $t = preg_replace('/^\d+[、、．.．]\s*/u', '', $t);
        $t = preg_replace('/^\(\d+\)\s*/u', '', $t);
        $t = preg_replace('/[（(]\s*\d+\s*分\s*[）)]?/u', '', $t);
        return trim($t);
    }

    protected function extractScore($text)
    {
        if (preg_match('/[（(](\d+)\s*分[）)]/u', $text, $m)) return intval($m[1]);
        return 0;
    }

    protected function ptsToRect($pts)
    {
        if (empty($pts)) return ['x_min'=>0,'x_max'=>0,'y_min'=>0,'y_max'=>0];
        return ['x_min'=>min(array_column($pts,'x')),'x_max'=>max(array_column($pts,'x')),
                'y_min'=>min(array_column($pts,'y')),'y_max'=>max(array_column($pts,'y'))];
    }

    protected function hwToRect($hw)
    {
        if (empty($hw)) return ['x_min'=>0,'x_max'=>0,'y_min'=>0,'y_max'=>0];
        return ['x_min'=>$hw['left_x']??0,'x_max'=>$hw['right_x']??0,
                'y_min'=>$hw['left_y']??0,'y_max'=>$hw['right_y']??($hw['bottom']??0)];
    }

    protected function yOverlap($a, $b)
    {
        $min1 = $a['y_min']??0; $max1 = $a['y_max']??0;
        $min2 = $b['y_min']??0; $max2 = $b['y_max']??0;
        if ($max1 <= $min2 || $max2 <= $min1) return 0;
        $ovlp = min($max1,$max2) - max($min1,$min2);
        $h = min($max1-$min1, $max2-$min2);
        return $h > 0 ? $ovlp/$h : 0;
    }

    // ========================================================================
    // 汇总与输出
    // ========================================================================

    protected function calculateSummary()
    {
        $t = count($this->questions);
        $c = 0; $w = 0; $u = 0;
        foreach ($this->questions as $q) {
            $cr = $q['correctResult'] ?? self::CX;
            if ($cr === self::CR) $c++;
            elseif ($cr === self::CW) $w++;
            elseif ($cr === self::CU) $u++;
        }
        $this->slotCount = $t;
        $this->summary = ['total'=>$t,'correct'=>$c,'wrong'=>$w,'unanswered'=>$u,'accuracy'=>$t>0?round($c/$t*100,1):0];
    }

    protected function buildStandardResult()
    {
        return [
            'meta' => ['source'=>'data_fusion_v3','version'=>'3.0','generated_at'=>date('Y-m-d H:i:s')],
            'api_summary' => [
                'paper_cut' => ['status'=>$this->apiSuccessFlags['paper_cut']?'success':'failed'],
                'correct' => ['status'=>$this->apiSuccessFlags['correct']?'success':'failed','slots_count'=>$this->slotCount],
                'doc_analysis' => ['status'=>$this->apiSuccessFlags['doc_analysis']?'success':'failed'],
                'paddle_vl' => ['status'=>$this->apiSuccessFlags['paddle_vl']?'success':'failed'],
            ],
            'questions' => $this->questions,
            'summary' => $this->summary,
            'api_success_flags' => $this->apiSuccessFlags,
        ];
    }

    protected function buildReturn($success, $standardResult = [], $errors = [])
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

    protected function saveToDatabase($taskId, $standardResult)
    {
        $tbl = Task::getTableName();
        $data = [
            'standard_result' => json_encode($standardResult, JSON_UNESCAPED_UNICODE),
            'slot_count' => $this->slotCount,
            'fusion_status' => $this->fusionStatus,
            'updated_at' => time(),
        ];
        if ($this->fusionStatus === self::FUSION_COMPLETED) {
            $data['status'] = Task::STATUS_COMPLETED;
            $data['completed_at'] = time();
        } elseif ($this->fusionStatus === self::FUSION_FAILED) {
            $data['status'] = Task::STATUS_FAILED;
        }
        try {
            Yii::$app->db->createCommand()->update($tbl, $data, ['task_id' => $taskId])->execute();
            Yii::info("[V3] 保存: {$taskId}, " . count($this->questions) . "题", 'tutor');
        } catch (\Exception $e) {
            Yii::error("[V3] 保存失败: " . $e->getMessage(), 'tutor');
        }
    }
}
