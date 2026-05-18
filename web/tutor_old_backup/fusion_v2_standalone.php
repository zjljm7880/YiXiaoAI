<?php
/**
 * V2数据融合服务 - 独立版本（不依赖Yii）
 */

class DataFusionServiceV2Standalone
{
    /**
     * 批改结果常量
     */
    const CORRECT_RIGHT = 1;
    const CORRECT_WRONG = 2;
    const CORRECT_UNANSWERED = 3;
    const CORRECT_UNKNOWN = 0;

    /**
     * 题型类型码映射
     */
    const TYPE_NAME_MAP = [
        '3' => '计算题',
        '5' => '应用题',
        '2' => '填空题',
        '1' => '选择题',
        '0' => '其他',
    ];

    /**
     * 执行标准化融合
     *
     * @param string $taskId 任务ID
     * @param array|null $paddleResult PaddleVL结果
     * @param array|null $paperCutResult 试卷切题结果
     * @param array|null $correctResult 智能批改结果
     * @param array|null $docAnalysisResult 文档分析结果
     * @param array $options 额外配置
     * @return array
     */
    public function fuse($taskId, $paddleResult, $paperCutResult, $correctResult, $docAnalysisResult, $options = [])
    {
        $result = [
            'success' => false,
            'fusion_error' => null,
            'task_id' => $taskId,
            'questions' => [],
            'summary' => [],
            'standard_result' => null,
        ];

        try {
            // 阶段1: 检查数据源
            $apiSummary = $this->checkApiData($paddleResult, $paperCutResult, $correctResult, $docAnalysisResult);

            // 如果没有任何数据，返回错误
            if ($apiSummary['has_data'] === false) {
                $result['fusion_error'] = '没有任何API数据可用';
                return $result;
            }

            // 阶段2: 解析数据
            $paperCutData = $paperCutResult['raw_result'] ?? null;
            $correctData = $correctResult['raw_result'] ?? null;
            $docAnalysisData = $docAnalysisResult['raw_result'] ?? null;

            // 阶段3: 构建题目骨架
            $skeleton = $this->buildSkeletonFromPaperCut($paperCutData);

            if (empty($skeleton)) {
                $result['fusion_error'] = 'PaperCut未提供有效的大题骨架';
                return $result;
            }

            // 阶段4: 匹配批改数据
            if ($correctData) {
                $this->matchCorrectSlots($skeleton, $correctData);
            }

            // 阶段5: 补充OCR数据
            if ($docAnalysisData) {
                $this->enrichWithDocAnalysis($skeleton, $docAnalysisData);
            }

            // 阶段6: 计算统计
            $summary = $this->calculateSummary($skeleton);

            // 阶段7: 组装结果
            $result['success'] = true;
            $result['questions'] = $skeleton;
            $result['summary'] = $summary;
            $result['api_success_flags'] = $apiSummary['flags'];
            $result['standard_result'] = $this->buildStandardResult($taskId, $skeleton, $summary, $apiSummary);

        } catch (Exception $e) {
            $result['fusion_error'] = $e->getMessage();
        }

        return $result;
    }

    /**
     * 检查API数据可用性
     */
    private function checkApiData($paddleResult, $paperCutResult, $correctResult, $docAnalysisResult)
    {
        $flags = [
            'paddle_vl' => !empty($paddleResult),
            'paper_cut' => !empty($paperCutResult),
            'correct' => !empty($correctResult),
            'doc_analysis' => !empty($docAnalysisResult),
        ];

        $hasData = $flags['paper_cut'] || $flags['correct'];

        return [
            'has_data' => $hasData,
            'flags' => $flags,
        ];
    }

    /**
     * 从PaperCut构建题目骨架
     */
    private function buildSkeletonFromPaperCut($paperCutData)
    {
        $skeleton = [];

        if (empty($paperCutData)) {
            return $skeleton;
        }

        // PaperCut数据结构
        $qusResults = $paperCutData['qus_result'] ?? [];

        foreach ($qusResults as $index => $qus) {
            $area = $qus['area'] ?? [];
            $content = $this->extractTextFromArea($area);

            // 提取题号
            $questionNum = $this->extractQuestionNumber($content);

            // 提取题型
            $typeCode = $this->detectTypeFromContent($content);
            $typeName = self::TYPE_NAME_MAP[$typeCode] ?? '其他';

            // 检测是否为竖式计算（用竖式计算的特征）
            $isVerticalCalc = $this->isVerticalCalculation($content);

            // 提取分值（如果有）
            $score = $this->extractScore($content);

            $skeleton[] = [
                'question_num' => $questionNum ?: ($index + 1),
                'type_code' => $typeCode,
                'type_name' => $typeName,
                'is_vertical_calc' => $isVerticalCalc,
                'stem' => $this->extractStem($content),
                'full_stem' => $content,
                'score' => $score,
                'area' => $area,
                'probability' => $area['probability'] ?? 0.9,
                'correct_slots' => [],
                'doc_student_words' => [],
            ];
        }

        return $skeleton;
    }

    /**
     * 从区域提取文本内容
     */
    private function extractTextFromArea($area)
    {
        $text = '';

        // 可能的数据结构1: text字段
        if (!empty($area['text'])) {
            $text = is_array($area['text']) ? implode(' ', $area['text']) : $area['text'];
        }

        // 可能的数据结构2: words字段
        if (!empty($area['words'])) {
            $words = array_map(function($w) {
                return is_array($w) ? ($w['word'] ?? $w['content'] ?? '') : $w;
            }, $area['words']);
            $text = implode(' ', $words);
        }

        return trim($text);
    }

    /**
     * 提取题号
     */
    private function extractQuestionNumber($content)
    {
        // 匹配常见题号格式: 二、1、2、3 等
        if (preg_match('/^([一二三四五六七八九十]+)[.、]/u', $content, $matches)) {
            return $matches[1];
        }
        if (preg_match('/^(\d+)[\.、]/', $content, $matches)) {
            return (int)$matches[1];
        }
        if (preg_match('/^\s*([1-9]\d*)\s*[.、]?/', $content, $matches)) {
            return (int)$matches[1];
        }

        return null;
    }

    /**
     * 检测题型
     */
    private function detectTypeFromContent($content)
    {
        $contentLower = mb_strtolower($content);

        if (strpos($contentLower, '竖式') !== false || strpos($contentLower, '用竖式') !== false) {
            return '3'; // 计算题
        }
        if (strpos($contentLower, '脱式') !== false) {
            return '3'; // 计算题
        }
        if (strpos($contentLower, '应用题') !== false || strpos($contentLower, '解答题') !== false) {
            return '5'; // 应用题
        }
        if (strpos($contentLower, '填空') !== false) {
            return '2'; // 填空题
        }
        if (strpos($contentLower, '选择') !== false) {
            return '1'; // 选择题
        }

        return '0'; // 其他
    }

    /**
     * 检测是否为竖式计算
     */
    private function isVerticalCalculation($content)
    {
        $contentLower = mb_strtolower($content);
        return strpos($contentLower, '竖式') !== false || strpos($contentLower, '用竖式') !== false;
    }

    /**
     * 提取分值
     */
    private function extractScore($content)
    {
        // 匹配 "(8分)" 或 "(8分)" 等格式
        if (preg_match('/\((\d+)\s*分\)/', $content, $matches)) {
            return (int)$matches[1];
        }
        return 5; // 默认5分
    }

    /**
     * 提取题干
     */
    private function extractStem($content)
    {
        // 移除题号部分，保留主干
        $stem = preg_replace('/^[一二三四五六七八九十1-9]+[\.、]\s*/u', '', $content);
        $stem = preg_replace('/\([\d.]+\s*分\)/', '', $stem);
        return trim($stem);
    }

    /**
     * 匹配批改数据
     */
    private function matchCorrectSlots(&$skeleton, $correctData)
    {
        // 百度correct数据结构
        $imageResults = $correctData['result']['task_result']['imageResults'] ?? [];

        $allSlots = [];

        foreach ($imageResults as $imageResult) {
            $slots = $imageResult['result'] ?? [];

            foreach ($slots as $slot) {
                $slot['source'] = 'correct';

                // 提取位置信息
                $location = $slot['location'] ?? [];
                $slot['y'] = $location['top'] ?? 0;
                $slot['x'] = $location['left'] ?? 0;

                $allSlots[] = $slot;
            }
        }

        // 按Y坐标排序
        usort($allSlots, function($a, $b) {
            return $a['y'] - $b['y'];
        });

        // 匹配slot到大题
        foreach ($skeleton as &$question) {
            $questionArea = $question['area'];
            $qY = $questionArea['top'] ?? 0;
            $qHeight = $questionArea['height'] ?? 200;
            $qBottom = $qY + $qHeight;

            foreach ($allSlots as $index => $slot) {
                $sY = $slot['y'];

                // 如果slot在当前大题区域内
                if ($sY >= $qY && $sY <= $qBottom) {
                    $slot['slot_index'] = $index;
                    $question['correct_slots'][] = $slot;
                    unset($allSlots[$index]);
                }
            }
        }
    }

    /**
     * 补充文档分析数据
     */
    private function enrichWithDocAnalysis(&$skeleton, $docAnalysisData)
    {
        // 提取OCR文字
        $words = $docAnalysisData['words_result'] ?? [];
        $markdown = $docAnalysisData['markdown'] ?? '';

        foreach ($skeleton as &$question) {
            $questionArea = $question['area'];
            $qY = $questionArea['top'] ?? 0;
            $qHeight = $questionArea['height'] ?? 200;
            $qBottom = $qY + $qHeight;

            // 匹配在该区域内的文字
            $questionWords = [];
            foreach ($words as $word) {
                $wY = $word['location']['top'] ?? 0;
                if ($wY >= $qY && $wY <= $qBottom) {
                    $questionWords[] = $word['words'] ?? '';
                }
            }

            $question['doc_student_words'] = $questionWords;
        }
    }

    /**
     * 计算统计信息
     */
    private function calculateSummary($skeleton)
    {
        $total = 0;
        $correct = 0;
        $wrong = 0;
        $unanswered = 0;

        foreach ($skeleton as $question) {
            foreach ($question['correct_slots'] as $slot) {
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

        $accuracy = $total > 0 ? round($correct / $total * 100, 1) : 0;

        return [
            'total' => $total,
            'correct' => $correct,
            'wrong' => $wrong,
            'unanswered' => $unanswered,
            'accuracy' => $accuracy,
        ];
    }

    /**
     * 构建标准化结果
     */
    private function buildStandardResult($taskId, $skeleton, $summary, $apiSummary)
    {
        $questions = [];

        foreach ($skeleton as $index => $question) {
            $qNum = count($question['correct_slots']) > 0 ? 1 : 0;

            foreach ($question['correct_slots'] as $slot) {
                $qNum++;
                $correctResult = $slot['correctResult'] ?? self::CORRECT_UNKNOWN;

                $questions[] = [
                    'question_id' => $index + 1,
                    'slot_id' => $qNum,
                    'type' => $question['type_name'],
                    'question' => $question['stem'],
                    'student_answer' => $slot['student_answer'] ?? '',
                    'correct_answer' => $slot['correct_answer'] ?? '',
                    'correct_result' => $correctResult === self::CORRECT_RIGHT ? 1 : 2,
                    'reason' => $slot['reason'] ?? '',
                ];
            }
        }

        return [
            'success' => true,
            'summary' => [
                'total' => $summary['total'],
                'correct' => $summary['correct'],
                'wrong' => $summary['wrong'],
                'accuracy' => $summary['accuracy'],
            ],
            'questions' => $questions,
        ];
    }
}

echo "<h2>V2 Standalone 服务测试</h2>";
echo "<p style='color:green'>✅ DataFusionServiceV2Standalone 类定义成功！</p>";
