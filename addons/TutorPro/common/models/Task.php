<?php

namespace addons\TutorPro\common\models;

use Yii;
use yii\db\ActiveRecord;

/**
 * 批改任务模型
 *
 * @property int $id
 * @property string $task_id 任务ID
 * @property int $user_id 用户ID
 * @property int $student_id 学生ID
 * @property string $student_name 学生姓名
 * @property string $images 图片路径JSON
 * @property string $image_urls 图片URL JSON
 * @property string $results 识别结果JSON
 * @property string $subject 科目
 * @property int $grade_level 年级
 * @property string $status 状态
 * @property string $api_type 上传类型: homework/exam/composition
 * @property string $baidu_task_id 百度API任务ID
 * @property string $submit_status 提交状态: pending/success/failed
 * @property string $submit_error 提交错误信息
 * @property string $result_status 结果状态: pending/success/failed
 * @property string $result_error 获取结果错误信息
 * @property int $retry_count 重试次数
 * @property int $created_at 创建时间
 * @property int $updated_at 更新时间
 * @property int $submit_at 提交时间
 * @property int $completed_at 完成时间
 * @property string $raw_paper_cut 题目切割API原始返回
 * @property string $raw_correct 批改API原始返回
 * @property string $raw_handwriting 手写识别API原始返回
 * @property string $raw_doc_analysis 文档分析API原始返回
 * @property string $standard_result 标准化融合结果JSON（slots数组）
 * @property int $slot_count 槽位/小题数量
 * @property string $fusion_status 融合状态：pending/processing/completed/failed
 * @property string $fusion_error 融合错误信息
 * @property string $api_success_flags 各API成功标志
 */
class Task extends ActiveRecord
{
    // 任务状态
    const STATUS_PENDING = 'pending';
    const STATUS_SUBMITTING = 'submitting';
    const STATUS_PROCESSING = 'processing';
    const STATUS_COMPLETED = 'completed';
    const STATUS_FAILED = 'failed';
    
    // 上传类型
    const API_TYPE_HOMEWORK = 'homework';
    const API_TYPE_EXAM = 'exam';
    const API_TYPE_COMPOSITION = 'composition';
    
    // 提交状态
    const SUBMIT_PENDING = 'pending';
    const SUBMIT_SUCCESS = 'success';
    const SUBMIT_FAILED = 'failed';
    
    // 结果状态
    const RESULT_PENDING = 'pending';
    const RESULT_SUCCESS = 'success';
    const RESULT_FAILED = 'failed';

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%addon_tutor_task}}';
    }
    
    /**
     * 获取表名（兼容旧表名）
     */
    public static function getTableName()
    {
        $tableName = '{{%addon_tutor_task}}';
        if (Yii::$app->db->getTableSchema($tableName) === null) {
            return 'rf_addon_tutor_task';
        }
        return $tableName;
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['task_id'], 'required'],
            [['user_id', 'student_id', 'grade_level', 'retry_count', 'created_at', 'updated_at', 'submit_at', 'completed_at'], 'integer'],
            [['images', 'image_urls', 'results', 'submit_error', 'result_error'], 'string'],
            [['task_id', 'student_name', 'subject', 'status', 'api_type', 'baidu_task_id', 'submit_status', 'result_status'], 'string', 'max' => 128],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'task_id' => '任务ID',
            'user_id' => '用户ID',
            'student_id' => '学生ID',
            'student_name' => '学生姓名',
            'images' => '图片',
            'image_urls' => '图片URL',
            'results' => '结果',
            'subject' => '科目',
            'grade_level' => '年级',
            'status' => '状态',
            'api_type' => '上传类型',
            'baidu_task_id' => '百度任务ID',
            'submit_status' => '提交状态',
            'submit_error' => '提交错误',
            'result_status' => '结果状态',
            'result_error' => '结果错误',
            'retry_count' => '重试次数',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
            'submit_at' => '提交时间',
            'completed_at' => '完成时间',
            'raw_paper_cut' => '切题原始数据',
            'raw_correct' => '批改原始数据',
            'raw_handwriting' => '手写识别原始数据',
            'raw_doc_analysis' => '文档分析原始数据',
            'standard_result' => '标准化批改结果',
            'teacher_corrections' => '教师批改结果覆盖',
        ];
    }
    
    /**
     * 获取图片数组
     */
    public function getImageList()
    {
        return json_decode($this->images, true) ?? [];
    }
    
    /**
     * 获取结果数组（统一数据接口）
     * 
     * 优先从 standard_result 读取（标准化数据），如果没有则回退到 results 字段
     * 前端所有页面都调用此方法获取数据，无需关心底层存储格式
     * 
     * @return array
     */
    public function getResultData()
    {
        // 首先检查结果中是否已有 slots（已转换格式），有则直接返回
        $results = json_decode($this->results, true);
        if (!empty($results) && !empty($results['slots'])) {
            // 已有转换后的数据，直接返回，避免重复转换
            return $results;
        }
        
        // 否则使用标准化数据
        if (!empty($this->standard_result)) {
            $standardData = json_decode($this->standard_result, true);
            if (!empty($standardData)) {
                // V1格式：有slots字段
                if (!empty($standardData['slots'])) {
                    return $this->convertStandardToLegacy($standardData);
                }
                // V2格式：有questions字段
                if (!empty($standardData['questions'])) {
                    return $this->convertStandardV2ToLegacy($standardData);
                }
            }
        }
        
        // 回退到原始 results 字段
        return $results ?? [];
    }
    
    /**
     * 将标准化数据转换为旧格式（兼容前端）
     * 
     * 标准化格式 → 旧格式：
     * - slots[].num → questions[].num
     * - slots[].type → questions[].type
     * - slots[].stem → questions['.stem']
     * - slots[].student_answer → questions[].student_answer
     * - slots[].correct_answer → questions[].correct_answer
     * - slots[].correct_result → questions[].correct_result
     * - slots[].reason → questions[].reason
     * - slots[].location → questions[].location
     * - summary.total/correct/wrong → summary.total/correct/wrong
     * 
     * @param array $standardData
     * @return array
     */
    private function convertStandardToLegacy($standardData)
    {
        $questions = [];
        
        foreach ($standardData['slots'] ?? [] as $slot) {
            $questions[] = [
                'question_id' => $slot['num'] ?? 0,
                'num' => $slot['num'] ?? 0,
                'type' => $slot['type'] ?? '未知',
                'stem' => $slot['stem'] ?? $slot['content'] ?? '',
                'options_array' => $slot['options_array'] ?? [],
                'student_answer' => $slot['student_answer'] ?? '',
                'correct_answer' => $slot['correct_answer'] ?? '',
                'reference_answer' => $slot['correct_answer'] ?? '',
                'correct_result' => $slot['correct_result'] ?? 0,
                'is_correct' => isset($slot['is_correct']) ? ($slot['is_correct'] ? true : false) : null,
                'reason' => $slot['reason'] ?? '',
                'correction_mark' => $slot['correction_mark'] ?? '',
                'location' => $slot['location'] ?? [],
                'analysis' => $slot['analysis'] ?? $slot['merged_reason'] ?? '',
                'solution_approach' => $slot['solution_approach'] ?? $slot['reason'] ?? '',
            ];
        }
        
        $summary = $standardData['summary'] ?? [];
        
        return [
            'task_id' => $this->task_id,
            'batch_id' => $this->task_id,
            'subject' => $this->subject,
            'subject_name' => $this->getSubjectName($this->subject),
            'grade_level' => $this->grade_level,
            'student_id' => $this->student_id,
            'student_name' => $this->student_name,
            'upload_type' => $this->api_type,
            'corrected_image_url' => '',
            'slots' => $questions,
            'summary' => [
                'total' => $summary['total'] ?? count($questions),
                'total_score' => 0,
                'earned_score' => 0,
                'correct' => $summary['correct'] ?? 0,
                'wrong' => $summary['wrong'] ?? 0,
                'wrong_count' => $summary['wrong'] ?? 0,
                'unanswered_count' => $summary['unanswered'] ?? 0,
                'score' => $summary['accuracy'] ?? 0,
            ],
            'cut_success' => !empty($standardData['api_success_flags']['paper_cut'] ?? false),
            'correct_success' => !empty($standardData['api_success_flags']['correct'] ?? false),
            'doc_analysis_success' => !empty($standardData['api_success_flags']['doc_analysis'] ?? false),
            'has_mistakes' => ($summary['wrong'] ?? 0) > 0,
            'created_at' => date('Y-m-d H:i:s', $this->created_at),
            'standard_result' => $standardData, // 包含原始标准化数据
        ];
    }

    /**
     * 将V2标准化数据转换为旧格式（兼容前端）
     * 
     * V2格式：questions[] 包含 correct_slots[]
     * 转换为：questions[] 扁平化（每个correct_slot作为一个question）
     * 
     * @param array $standardData
     * @return array
     */
    public function convertStandardV2ToLegacy($standardData)
    {
        $questions = [];
        $questionsV2 = $standardData['questions'] ?? [];
        $summary = $standardData['summary'] ?? [];
        
        foreach ($questionsV2 as $qIndex => $q) {
            $correctSlots = $q['correct_slots'] ?? [];
            $parentStem = $q['stem'] ?? '';
            $parentFullStem = $q['full_stem'] ?? '';
            
            // 检查是否为应用题：父题干包含较多中文字符（至少15个）且不是纯算式
            // 计算题通常只有少量中文指令（如"用竖式计算"），应用题有大量描述文字
            $isApplicationProblem = !empty($parentStem) 
                && preg_match('/[\x{4e00}-\x{9fff}]{15,}/u', $parentStem)
                && !preg_match('/^\s*\d+\s*[×\*×xX\+\-]\s*\d+\s*=\s*$/u', $parentStem);
            
            // 从父问题题干中提取子题算式列表
            $subStems = $this->extractSubQuestionStemsFromParent($parentStem, $parentFullStem);

            // ========= 新增：用 reason 中的算式对 correct_slots 重新排序 =========
            // 解决 Python API 返回的 correct_slots 顺序与子题不匹配的问题
            // （例如：correct_slots[1] 的 reason 说的是 85×7，但应该对应 395×2）
            if (!empty($subStems) && count($subStems) === count($correctSlots)) {
                $reorderedSlots = [];
                foreach ($correctSlots as $cs) {
                    $csReason = $cs['merged_reason'] ?? $cs['reason'] ?? '';
                    $matchedIndex = $this->matchSlotToSubStemByExpr($csReason, $subStems);
                    if ($matchedIndex !== null && !isset($reorderedSlots[$matchedIndex])) {
                        $reorderedSlots[$matchedIndex] = $cs;
                    }
                }
                ksort($reorderedSlots);
                if (count($reorderedSlots) === count($correctSlots)) {
                    $correctSlots = array_values($reorderedSlots);
                }
            }
            
            foreach ($correctSlots as $sIndex => $slot) {
                $innerSlots = $slot['inner_slots'] ?? [];
                $slotCount = $slot['slot_count'] ?? count($innerSlots);
                
                // 获取当前slot的子题题干
                $slotStem = $slot['stem'] ?? '';
                $slotReason = $slot['merged_reason'] ?? $slot['reason'] ?? '';
                
                // 如果slot的stem是合并的父问题stem，尝试提取子题stem
                if (empty($slotStem) || $slotStem === $parentStem) {
                    if (!empty($subStems)) {
                        if (count($subStems) === 1) {
                            // 只有一个子题，直接使用
                            $slotStem = $subStems[0];
                        } else {
                            // 多个子题：尝试通过reason内容匹配找到正确的subStem
                            $matchedIndex = $this->matchSubStemToSlot($subStems, $slotReason, $sIndex);
                            if ($matchedIndex !== null && isset($subStems[$matchedIndex])) {
                                $slotStem = $subStems[$matchedIndex];
                            } elseif (isset($subStems[$sIndex])) {
                                // 回退到索引对应
                                $slotStem = $subStems[$sIndex];
                            }
                        }
                    }
                    
                    // 如果仍然为空，尝试从reason中提取（仅限计算题，不涉及应用题）
                    if (empty($slotStem)) {
                        if (!$isApplicationProblem) {
                            $extractedStem = $this->extractCalcStemFromReason($slotReason);
                            if (!empty($extractedStem)) {
                                $slotStem = $extractedStem;
                            }
                        }
                    }
                    
                    // 如果还是空（应用题等），使用父题干
                    if (empty($slotStem)) {
                        $slotStem = $parentStem;
                    }
                }
                
                // ========== 新增：应用题题干完整性检查 ==========
                // 如果当前 slotStem 只包含子问题（如"(1)若星星是儿童..."），
                // 而父题干包含完整题目描述，则使用父题干
                if ($isApplicationProblem && !empty($parentStem) && !empty($slotStem)) {
                    // 检查 slotStem 是否是子问题片段（以(1)、(2)等开头）
                    $isSubQuestionFragment = preg_match('/^\s*\(\d+\)[^()]*$/u', $slotStem);
                    // 或者检查 parentStem 包含更多内容（长度明显更长）
                    $parentHasMoreContent = mb_strlen($parentStem) > mb_strlen($slotStem) + 10;
                    // 额外检查：如果 slotStem 不是纯算式（不包含运算符+等号），说明是应用题片段
                    $isNotPureCalculation = !preg_match('/\d+\s*[×\*×xX\+\-\÷\/]\s*\d+/u', $slotStem);
                    if (($isSubQuestionFragment || $parentHasMoreContent) && $isNotPureCalculation) {
                        $slotStem = $parentStem;
                    }
                }
                
                // 合并的计算题（竖式计算等）：
                // 如果inner_slots都是评价性文本（无独立stem/answer），则整个Slot作为一道题
                // 如果inner_slots有独立题目结构（有stem），则展开为独立题目
                if ($slotCount > 1 && !empty($innerSlots)) {
                    // 检查inner_slots是否包含独立题目结构（有stem字段且非空）
                    $hasIndependentStems = false;
                    foreach ($innerSlots as $inner) {
                        if (!empty($inner['stem'])) {
                            $hasIndependentStems = true;
                            break;
                        }
                    }

                    if ($hasIndependentStems) {
                        // inner_slots有独立题目结构：展开为独立题目
                        foreach ($innerSlots as $iIndex => $inner) {
                            $innerResult = $inner['correctResult'] ?? 0;
                            $innerIsCorrect = null;
                            if ($innerResult == 1) {
                                $innerIsCorrect = true;
                            } elseif ($innerResult == 2) {
                                $innerIsCorrect = false;
                            }

                            // 从 inner slot 提取答案
                            // 优先使用 inner 中已有的 student_answer/correct_answer 字段
                            $innerStudentAnswer = $inner['student_answer'] ?? '';
                            $innerCorrectAnswer = $inner['correct_answer'] ?? '';
                            $innerReason = $inner['reason'] ?? '';
                            if (!empty($innerReason)) {
                                if (empty($innerStudentAnswer)) {
                                    $innerStudentAnswer = $this->extractStudentAnswerFromReason($innerReason);
                                }
                                if (empty($innerCorrectAnswer)) {
                                    $innerCorrectAnswer = $this->extractCorrectAnswerFromReason($innerReason);
                                }
                            }

                            // inner的stem：优先使用提取的子题stem，否则从inner reason提取（仅限计算题）
                            $innerStem = $slotStem;
                            if (empty($innerStem) && !empty($innerReason) && !$isApplicationProblem) {
                                $innerStem = $this->extractCalcStemFromReason($innerReason);
                            }

                            $questions[] = [
                                'question_id' => ($qIndex + 1) . '_' . ($sIndex + 1) . '_' . ($iIndex + 1),
                                'num' => ($qIndex + 1) . '_' . ($sIndex + 1) . '_' . ($iIndex + 1),
                                'type' => $slot['type'] ?? ($q['type'] ?? '未知'),
                                'stem' => $innerStem,
                                'stem_source' => $slot['stem_source'] ?? $q['stem_source'] ?? '',
                                'options_array' => $slot['options_array'] ?? $q['options_array'] ?? [],
                                'student_answer' => $innerStudentAnswer,
                                'correct_answer' => $innerCorrectAnswer,
                                'reference_answer' => $innerCorrectAnswer,
                                'correct_result' => $innerResult,
                                'is_correct' => $innerIsCorrect,
                                'reason' => $innerReason,
                                'correction_mark' => $q['correction_mark'] ?? '',
                                'location' => $slot['questionArea'] ?? $slot['location'] ?? [],
                                'analysis' => $slot['merged_reason'] ?? $slot['analysis'] ?? '',
                                'solution_approach' => $inner['solution_approach'] ?? $innerReason,
                                'full_stem' => $slot['full_stem'] ?? $parentFullStem,
                                'slot_count' => $slotCount,
                                'inner_slots' => $innerSlots,
                                'question_id_v2' => $slot['questionId'] ?? '',
                                'type_name' => $q['type_name'] ?? '',
                                'question_area' => $q['questionArea'] ?? [],
                            ];
                        }
                    } else {
                        // inner_slots无独立题目结构（评价性文本）：整个Slot作为一道题
                        $correctResult = $slot['correctResult'] ?? 0;
                        $isCorrect = null;
                        if ($correctResult == 1) {
                            $isCorrect = true;
                        } elseif ($correctResult == 2) {
                            $isCorrect = false;
                        }

                        // 合并所有inner的reason为完整解题思路
                        $mergedSolution = '';
                        foreach ($innerSlots as $inner) {
                            $innerReason = $inner['reason'] ?? '';
                            if (!empty($innerReason)) {
                                $mergedSolution .= ($mergedSolution ? '；' : '') . $innerReason;
                            }
                        }

                        // ========== 新增：从 slot 的 merged reason 中提取答案 ==========
                        $slotStudentAnswer = $slot['student_answer'] ?? '';
                        $slotCorrectAnswer = $slot['correct_answer'] ?? '';
                        // 使用合并后的 reason（包含该 slot 所有 inner 的 reason）
                        $mergedReasonForExtract = $slot['merged_reason'] ?? $slotReason;
                        if (empty($slotStudentAnswer) && !empty($mergedReasonForExtract)) {
                            $slotStudentAnswer = $this->extractStudentAnswerFromReason($mergedReasonForExtract);
                        }
                        if (empty($slotCorrectAnswer) && !empty($mergedReasonForExtract)) {
                            $slotCorrectAnswer = $this->extractCorrectAnswerFromReason($mergedReasonForExtract);
                        }

                        $questions[] = [
                            'question_id' => ($qIndex + 1) . '_' . ($sIndex + 1),
                            'num' => ($qIndex + 1) . '_' . ($sIndex + 1),
                            'type' => $slot['type'] ?? ($q['type'] ?? '未知'),
                            'stem' => $slotStem,
                            'stem_source' => $slot['stem_source'] ?? $q['stem_source'] ?? '',
                            'options_array' => $slot['options_array'] ?? $q['options_array'] ?? [],
                            'student_answer' => $slotStudentAnswer,
                            'correct_answer' => $slotCorrectAnswer,
                            'reference_answer' => $slotCorrectAnswer,
                            'correct_result' => $correctResult,
                            'is_correct' => $isCorrect,
                            'reason' => $slotReason,
                            'correction_mark' => $q['correction_mark'] ?? '',
                            'location' => $slot['questionArea'] ?? $slot['location'] ?? [],
                            'analysis' => $slot['merged_reason'] ?? $slot['analysis'] ?? '',
                            'solution_approach' => $mergedSolution ?: $slotReason,
                            'full_stem' => $slot['full_stem'] ?? $parentFullStem,
                            'slot_count' => $slotCount,
                            'inner_slots' => $innerSlots,
                            'question_id_v2' => $slot['questionId'] ?? '',
                            'type_name' => $q['type_name'] ?? '',
                            'question_area' => $q['questionArea'] ?? [],
                        ];
                    }
                } else {
                    $correctResult = $slot['correctResult'] ?? 0;
                    $isCorrect = null;
                    if ($correctResult == 1) {
                        $isCorrect = true;
                    } elseif ($correctResult == 2) {
                        $isCorrect = false;
                    }
                    
                    // 从 slot reason 提取答案（脱式计算、应用题等）
                    $studentAnswer = $slot['student_answer'] ?? '';
                    $correctAnswer = $slot['correct_answer'] ?? '';
                    $slotReason = $slot['merged_reason'] ?? $slot['reason'] ?? '';
                    
                    if (empty($studentAnswer) && !empty($slotReason)) {
                        $studentAnswer = $this->extractStudentAnswerFromReason($slotReason);
                    }
                    if (empty($correctAnswer) && !empty($slotReason)) {
                        $correctAnswer = $this->extractCorrectAnswerFromReason($slotReason);
                    }
                    
                    // 应用题特殊处理：从reason中提取列式结果作为答案
                    if (empty($studentAnswer) && !empty($slotReason)) {
                        $studentAnswer = $this->extractApplicationStudentAnswer($slotReason);
                    }
                    if (empty($correctAnswer) && !empty($slotReason)) {
                        $correctAnswer = $this->extractApplicationCorrectAnswer($slotReason);
                    }
                    
                    // 确保reason不为空
                    if (empty($slotReason)) {
                        $slotReason = $slot['merged_reason'] ?? $slot['reason'] ?? $q['reason'] ?? '';
                    }
                    
                    $questions[] = [
                        'question_id' => ($qIndex + 1) . '_' . ($sIndex + 1),
                        'num' => ($qIndex + 1) . '_' . ($sIndex + 1),
                        'type' => $slot['type'] ?? ($q['type'] ?? '未知'),
                        'stem' => $slotStem,
                        'stem_source' => $slot['stem_source'] ?? $q['stem_source'] ?? '',
                        'options_array' => $slot['options_array'] ?? $q['options_array'] ?? [],
                        'student_answer' => $studentAnswer,
                        'correct_answer' => $correctAnswer,
                        'reference_answer' => $correctAnswer,
                        'correct_result' => $correctResult,
                        'is_correct' => $isCorrect,
                        'reason' => $slotReason,
                        'correction_mark' => $q['correction_mark'] ?? '',
                        'location' => $slot['questionArea'] ?? $slot['location'] ?? [],
                        'analysis' => $slot['analysis'] ?? $slot['merged_reason'] ?? '',
                        'solution_approach' => $slot['solution_approach'] ?? $slot['merged_reason'] ?? $slotReason,
                        'full_stem' => $slot['full_stem'] ?? $parentFullStem,
                        'slot_count' => $slotCount,
                        'inner_slots' => $innerSlots,
                        'question_id_v2' => $slot['questionId'] ?? '',
                        'type_name' => $q['type_name'] ?? '',
                        'question_area' => $q['questionArea'] ?? [],
                    ];
                }
            }
        }
        
        // ========== 后处理：修正 is_correct 字段 ==========
        // 当 is_correct 为 null 或 false 且学生答案与正确答案匹配时，修正为正确
        foreach ($questions as $index => $q) {
            // 修正：处理 is_correct 为 null、false 或 0 的情况
            $needCheck = ($q['is_correct'] !== true);
            if ($needCheck) {
                $studentAnswer = $q['student_answer'] ?? '';
                $correctAnswer = $q['correct_answer'] ?? '';
                
                if (!empty($studentAnswer) && !empty($correctAnswer)) {
                    // 标准化答案：移除空格、单位（千克、克等），转为小写
                    $normalize = function($ans) {
                        $ans = preg_replace('/\s+/u', '', $ans);
                        $ans = preg_replace('/[千克克斤升毫升个只块张元角分]/u', '', $ans);
                        return mb_strtolower($ans);
                    };
                    
                    $normStudent = $normalize($studentAnswer);
                    $normCorrect = $normalize($correctAnswer);
                    
                    $isMatch = false;
                    
                    if ($normStudent === $normCorrect) {
                        $isMatch = true;
                    } else {
                        // 尝试数字比较（允许小数）
                        $studentNum = floatval($studentAnswer);
                        $correctNum = floatval($correctAnswer);
                        if (($studentNum != 0 || $correctNum != 0)) {
                            if (abs($studentNum - $correctNum) < 0.01) {
                                $isMatch = true;
                            }
                        }
                    }
                    
                    if ($isMatch) {
                        $questions[$index]['is_correct'] = true;
                        // 同时修正 correct_result 字段
                        $questions[$index]['correct_result'] = 1;
                    }
                }
            }
        }
        
        return [
            'task_id' => $this->task_id,
            'batch_id' => $this->task_id,
            'subject' => $this->subject,
            'subject_name' => $this->getSubjectName($this->subject),
            'grade_level' => $this->grade_level,
            'student_id' => $this->student_id,
            'student_name' => $this->student_name,
            'upload_type' => $this->api_type,
            'corrected_image_url' => '',
            'slots' => $questions,
            'summary' => [
                'total' => $summary['total'] ?? count($questions),
                'total_score' => 0,
                'earned_score' => 0,
                'correct' => $summary['correct'] ?? 0,
                'wrong' => $summary['wrong'] ?? 0,
                'wrong_count' => $summary['wrong'] ?? 0,
                'unanswered_count' => $summary['unanswered'] ?? 0,
                'score' => $summary['accuracy'] ?? 0,
            ],
            'cut_success' => !empty($standardData['api_success_flags']['paper_cut'] ?? false),
            'correct_success' => !empty($standardData['api_success_flags']['correct'] ?? false),
            'doc_analysis_success' => !empty($standardData['api_success_flags']['doc_analysis'] ?? false),
            'paddle_vl_success' => !empty($standardData['api_success_flags']['paddle_vl'] ?? false),
            'has_mistakes' => ($summary['wrong'] ?? 0) > 0,
            'created_at' => date('Y-m-d H:i:s', $this->created_at),
            'standard_result' => $standardData, // 包含原始标准化数据
        ];
    }
    
    /**
     * 获取科目名称
     */
    private function getSubjectName($subject)
    {
        $subjectMap = [
            'math' => '数学',
            'chinese' => '语文',
            'english' => '英语',
            'physics' => '物理',
            'chemistry' => '化学',
            'biology' => '生物',
            'politics' => '政治',
            'history' => '历史',
            'geography' => '地理',
        ];
        return $subjectMap[$subject] ?? $subject;
    }
    
    /**
     * 检查是否完成
     */
    public function isCompleted()
    {
        return $this->status === self::STATUS_COMPLETED;
    }
    
    /**
     * 检查是否失败
     */
    public function isFailed()
    {
        return $this->status === self::STATUS_FAILED;
    }
    
    /**
     * 检查是否需要重试
     */
    public function needsRetry()
    {
        return ($this->submit_status === self::SUBMIT_FAILED || $this->result_status === self::RESULT_FAILED)
            && $this->retry_count < 10;
    }
    
    /**
     * 获取待处理的任务
     */
    public static function getPendingTasks($limit = 10)
    {
        $tableName = self::getTableName();
        
        return self::findBySql("
            SELECT * FROM {$tableName} 
            WHERE (submit_status = 'pending' OR result_status = 'pending')
            AND retry_count < 10
            AND status NOT IN ('completed', 'submitting', 'processing')
            ORDER BY created_at ASC 
            LIMIT {$limit}
        ")->all();
    }
    
    /**
     * 创建任务记录
     */
    public static function createTask($taskId, $studentId, $studentName, $subject, $gradeLevel, $apiType, $imagePaths = [])
    {
        $tableName = self::getTableName();
        
        $columns = [
            'task_id' => $taskId,
            'user_id' => 0,
            'student_id' => $studentId,
            'student_name' => $studentName,
            'images' => json_encode($imagePaths, JSON_UNESCAPED_UNICODE),
            'image_urls' => json_encode($imagePaths, JSON_UNESCAPED_UNICODE),
            'results' => '',
            'subject' => $subject,
            'grade_level' => $gradeLevel,
            'status' => self::STATUS_PENDING,
            'api_type' => $apiType,
            'baidu_task_id' => '',
            'submit_status' => self::SUBMIT_PENDING,
            'submit_error' => null,
            'result_status' => self::RESULT_PENDING,
            'result_error' => null,
            'retry_count' => 0,
            'created_at' => time(),
            'updated_at' => time(),
            'submit_at' => null,
            'completed_at' => null,
        ];
        
        $db = Yii::$app->db;
        $db->createCommand()->insert($tableName, $columns)->execute();
        
        return $db->lastInsertID;
    }
    
    /**
     * 更新任务状态
     */
    public static function updateTaskStatus($taskId, $status, $results = null)
    {
        $tableName = self::getTableName();
        
        $updateData = [
            'status' => $status,
            'updated_at' => time(),
        ];
        
        if ($results !== null) {
            $updateData['results'] = json_encode($results, JSON_UNESCAPED_UNICODE);
        }
        
        if ($status === self::STATUS_COMPLETED) {
            $updateData['completed_at'] = time();
        }
        
        return Yii::$app->db->createCommand()
            ->update($tableName, $updateData, ['task_id' => $taskId])
            ->execute();
    }
    
    /**
     * 更新提交状态
     */
    public static function updateSubmitStatus($taskId, $submitStatus, $baiduTaskId = '', $error = null)
    {
        $tableName = self::getTableName();
        
        $updateData = [
            'submit_status' => $submitStatus,
            'baidu_task_id' => $baiduTaskId,
            'updated_at' => time(),
            'submit_at' => time(),
        ];
        
        if ($error !== null) {
            $updateData['submit_error'] = $error;
        }
        
        if ($submitStatus === self::SUBMIT_SUCCESS) {
            $updateData['status'] = self::STATUS_PROCESSING;
        }
        
        return Yii::$app->db->createCommand()
            ->update($tableName, $updateData, ['task_id' => $taskId])
            ->execute();
    }
    
    /**
     * 更新结果状态
     * 
     * @param string $taskId
     * @param int $resultStatus
     * @param array|null $results
     * @param string|null $error
     * @param int $totalScore 总分
     */
    public static function updateResultStatus($taskId, $resultStatus, $results = null, $error = null, $totalScore = 0)
    {
        $tableName = self::getTableName();
        
        $updateData = [
            'result_status' => $resultStatus,
            'updated_at' => time(),
        ];
        
        if ($results !== null) {
            $updateData['results'] = json_encode($results, JSON_UNESCAPED_UNICODE);
        }
        
        if ($error !== null) {
            $updateData['result_error'] = $error;
        }
        
        // 保存总分
        if ($totalScore > 0) {
            $updateData['total_score'] = $totalScore;
        }
        
        if ($resultStatus === self::RESULT_SUCCESS) {
            $updateData['status'] = self::STATUS_COMPLETED;
            $updateData['completed_at'] = time();
        }
        
        return Yii::$app->db->createCommand()
            ->update($tableName, $updateData, ['task_id' => $taskId])
            ->execute();
    }
    
    /**
     * 更新批改图片 URL（用于缓存动态生成的图片路径）
     */
    public static function updateCorrectedImageUrl($taskId, $correctedImageUrl)
    {
        $tableName = self::getTableName();
        
        // 更新 results 字段中的 corrected_image_url
        $task = self::findByTaskId($taskId);
        if (!$task) return false;
        
        $results = $task->getResultData();
        $results['corrected_image_url'] = $correctedImageUrl;
        
        return Yii::$app->db->createCommand()
            ->update($tableName, [
                'results' => json_encode($results, JSON_UNESCAPED_UNICODE),
                'updated_at' => time(),
            ], ['task_id' => $taskId])
            ->execute();
    }

    /**
     * 将 LLM 生成的答案更新到 standard_result JSON 中
     *
     * @param string $taskId 任务ID
     * @param array $answers [{num: 1, correct_answer: "..."}, ...]
     * @return bool
     */
    public static function updateStandardResultAnswers($taskId, array $answers)
    {
        if (empty($answers)) {
            return false;
        }

        $task = self::findByTaskId($taskId);
        if (!$task) return false;

        $standard = json_decode($task->standard_result, true) ?: [];

        // 在 slots 和 questions 两个数组中都更新
        foreach (['slots', 'questions', 'details'] as $key) {
            if (empty($standard[$key])) continue;
            foreach ($standard[$key] as &$item) {
                $num = $item['num'] ?? $item['question_id'] ?? null;
                foreach ($answers as $ans) {
                    $ansNum = $ans['num'] ?? null;
                    if ($ansNum !== null && $num == $ansNum && !empty($ans['correct_answer'])) {
                        $item['correct_answer'] = $ans['correct_answer'];
                    }
                }
            }
            unset($item);
        }

        $tableName = self::getTableName();
        return Yii::$app->db->createCommand()
            ->update($tableName, [
                'standard_result' => json_encode($standard, JSON_UNESCAPED_UNICODE),
                'updated_at' => time(),
            ], ['task_id' => $taskId])
            ->execute();
    }

    /**
     */
    public static function incrementRetryCount($taskId)
    {
        $tableName = self::getTableName();
        
        return Yii::$app->db->createCommand()
            ->update($tableName, [
                'retry_count' => new \yii\db\Expression('retry_count + 1'),
                'updated_at' => time(),
            ], ['task_id' => $taskId])
            ->execute();
    }
    
    /**
     * 标记任务失败
     */
    public static function markFailed($taskId, $error)
    {
        $tableName = self::getTableName();
        
        return Yii::$app->db->createCommand()
            ->update($tableName, [
                'status' => self::STATUS_FAILED,
                'result_status' => self::RESULT_FAILED,
                'result_error' => $error,
                'updated_at' => time(),
                'completed_at' => time(),
            ], ['task_id' => $taskId])
            ->execute();
    }
    
    /**
     * 根据task_id获取任务
     */
    public static function findByTaskId($taskId)
    {
        $tableName = self::getTableName();
        
        return self::findBySql("SELECT * FROM {$tableName} WHERE task_id = :task_id", [
            ':task_id' => $taskId
        ])->one();
    }
    
    /**
     * 获取标准化融合结果
     * 
     * @return array
     */
    public function getStandardResult()
    {
        if (empty($this->standard_result)) {
            // 兼容旧数据：从 results 字段转换
            $results = $this->getResultData();
            if (!empty($results['questions'])) {
                return [
                    'version' => '1.0',
                    'generated_at' => date('Y-m-d H:i:s'),
                    'slot_count' => count($results['questions']),
                    'slots' => $results['questions'],
                    'summary' => $results['summary'] ?? [],
                    'api_success_flags' => [
                        'paddle_vl' => false,
                        'paper_cut' => false,
                        'correct' => true,
                        'doc_analysis' => false,
                        'qianfan' => false,
                    ],
                    'converted_from_legacy' => true,
                ];
            }
            return [];
        }
        
        $result = json_decode($this->standard_result, true) ?? [];
        
        // 检测V2格式：有questions但没有slots
        if (!empty($result['questions']) && empty($result['slots']) && !empty($result['questions'][0]['correct_slots'])) {
            // V2格式：需要flatten correct_slots
            $slots = [];
            foreach ($result['questions'] as $q) {
                foreach ($q['correct_slots'] as $slot) {
                    // 将V2 slot字段映射为legacy字段
                    $legacySlot = [
                        'num' => $slot['questionId'] ?? 0,
                        'type' => $slot['type'] ?? 17,
                        'type_code' => $slot['type'] ?? 17,
                        'stem' => $slot['stem'] ?? '',
                        'full_stem' => $slot['full_stem'] ?? $q['full_stem'] ?? '',
                        'stem_source' => $slot['stem_source'] ?? '',
                        'options' => $slot['options'] ?? [],
                        'options_array' => $slot['options_array'] ?? $q['options_array'] ?? [],
                        'correct_result' => $slot['correctResult'] ?? 0,
                        'is_correct' => ($slot['correctResult'] ?? 0) === 1,
                        'reason' => $slot['merged_reason'] ?? '',
                        'correction_mark' => ($slot['correctResult'] ?? 0) === 1 ? '√' : '×',
                        'student_answer' => $slot['student_answer'] ?? '',
                        'student_answer_source' => 'correct',
                        'correct_answer' => $slot['correct_answer'] ?? '',
                        'correct_answer_source' => 'correct',
                        'analysis' => $slot['analysis'] ?? $slot['merged_reason'] ?? '',
                        'location' => $slot['questionArea'] ?? [],
                        'questionArea' => $slot['questionArea'] ?? [],
                        'cropUrl' => $slot['cropUrl'] ?? '',
                        'slot_count' => $slot['slot_count'] ?? 1,
                        'inner_slots' => $slot['inner_slots'] ?? [],
                        'merged_reason' => $slot['merged_reason'] ?? '',
                        'correctResult' => $slot['correctResult'] ?? 0,
                    ];
                    $slots[] = $legacySlot;
                }
            }
            $result['slots'] = $slots;
            $result['slot_count'] = count($slots);
            // 保留V2原始数据
            $result['version'] = '2.0';
        }
        
        return $result;
    }
    
    /**
     * 获取slots数组
     * 
     * @return array
     */
    public function getSlots()
    {
        $result = $this->getStandardResult();
        return $result['slots'] ?? [];
    }
    
    /**
     * 获取批改统计
     * 
     * @return array
     */
    public function getCorrectionSummary()
    {
        $slots = $this->getSlots();
        
        $total = count($slots);
        $correct = 0;
        $wrong = 0;
        $unanswered = 0;
        
        foreach ($slots as $slot) {
            $result = $slot['correct_result'] ?? 0;
            if ($result === 1) {
                $correct++;
            } elseif ($result === 2) {
                $wrong++;
            } elseif ($result === 3) {
                $unanswered++;
            }
        }
        
        return [
            'total' => $total,
            'correct' => $correct,
            'wrong' => $wrong,
            'unanswered' => $unanswered,
            'accuracy' => $total > 0 ? round($correct / $total * 100, 1) : 0,
        ];
    }
    
    /**
     * 检查融合是否完成
     * 
     * @return bool
     */
    public function isFusionCompleted()
    {
        return $this->fusion_status === 'completed' && !empty($this->standard_result);
    }
    
    /**
     * 更新标准化融合结果
     * 
     * @param array $standardResult
     * @param string $fusionStatus
     * @param string $fusionError
     * @param array $apiSuccessFlags
     * @return bool
     */
    public static function updateStandardResult($taskId, $standardResult, $fusionStatus = 'completed', $fusionError = '', $apiSuccessFlags = [])
    {
        $tableName = self::getTableName();
        
        $flagsString = '';
        if (!empty($apiSuccessFlags)) {
            $flagsString = implode(',', array_map(function($k, $v) {
                return $k . ':' . ($v ? 1 : 0);
            }, array_keys($apiSuccessFlags), array_values($apiSuccessFlags)));
        }
        
        $updateData = [
            'standard_result' => json_encode($standardResult, JSON_UNESCAPED_UNICODE),
            'slot_count' => $standardResult['slot_count'] ?? 0,
            'fusion_status' => $fusionStatus,
            'fusion_error' => $fusionError,
            'api_success_flags' => $flagsString,
            'updated_at' => time(),
        ];
        
        if ($fusionStatus === 'completed') {
            $updateData['status'] = self::STATUS_COMPLETED;
            $updateData['completed_at'] = time();
        } elseif ($fusionStatus === 'failed') {
            $updateData['status'] = self::STATUS_FAILED;
        }
        
        return Yii::$app->db->createCommand()
            ->update($tableName, $updateData, ['task_id' => $taskId])
            ->execute() > 0;
    }

    /**
     * 从reason中提取学生答案
     * 从DataFusionServiceV2复制，供convertStandardV2ToLegacy使用
     */
    private function extractStudentAnswerFromReason($reason)
    {
        if (empty($reason)) {
            return '';
        }

        $patterns = [
            // === 新增：Python 算法高优先级模式 ===
            '/用户将[^\s，。]*写为\s*([^\s，。]+)/u',               // "用户将减号写为加号"
            '/用户结果[为:：]\s*([^\s，。]+)/u',                    // "用户结果为2"
            // === 原有模式 ===
            // 模式1: "用户作答为XXX" 或 "作答为XXX"
            '/用户作答[的为]?\s*([^，。；、]+?)(?:，|。|$)/u',
            '/识别作答[为]?\s*([^，。；、]+?)(?:，|。|$)/u',
            '/作答[为]?\s*([^，。；、]+?)(?:，|。|$)/u',
            // 模式2: "结果为XXX" 或 "结果填写为XXX"
            '/(?:最终)?结果[填写为]?\s*(\d+)/u',
            // 模式3: "竖式结果为XXX"
            '/竖式结果[为]?\s*(\d+)/u',
            // 模式4: 提取等号后的数字作为学生答案（如"85×7=595"中的595）
            '/=\s*(\d+)(?:\s*[，。]|$)/u',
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

        // 退回策略：提取最后一个等号后的数字（适用于多步运算）
        if (preg_match_all('/[=＝]\s*(\d+)/u', $reason, $eqMatches)) {
            $allEquals = [];
            foreach ($eqMatches[1] as $num) {
                if (preg_match('/^\d+$/', $num)) {
                    $allEquals[] = $num;
                }
            }
            if (!empty($allEquals)) {
                return end($allEquals);
            }
        }

        return '';
    }

    /**
     * 从reason中提取正确答案
     * 从DataFusionServiceV2复制，供convertStandardV2ToLegacy使用
     */
    private function extractCorrectAnswerFromReason($reason)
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
            // 模式1: "正确结果为XXX" 或 "正确答案为XXX"
            '/正确结果[为]?\s*(\d+)/u',
            '/正确答案[为]?\s*(\d+)/u',
            // 模式2: "应为XXX"
            '/(?:正确)?结果应为\s*(\d+)/u',
            // 模式3: "标准答案为XXX"
            '/标准答案[为]?\s*(\d+)/u',
        ];

        // 特殊处理：提取所有等号后的数字，返回最后一个（适用于多步运算如 336+120=456，456×2=912）
        $allEquals = [];
        if (preg_match_all('/[=＝]\s*(\d+)/u', $reason, $eqMatches)) {
            foreach ($eqMatches[1] as $num) {
                if (preg_match('/^\d+$/', $num)) {
                    $allEquals[] = $num;
                }
            }
        }
        // 如果有多个等号结果，优先返回高优先级匹配的，否则返回最后一个
        if (!empty($allEquals)) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $reason, $matches)) {
                    $answer = trim($matches[1]);
                    if (preg_match('/^\d+$/', $answer)) {
                        return $answer;
                    }
                }
            }
            // 退回策略：返回最后一个等号后的数字（多步运算的最终结果）
            return end($allEquals);
        }

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $reason, $matches)) {
                $answer = trim($matches[1]);
                if (preg_match('/^\d+$/', $answer)) {
                    return $answer;
                }
            }
        }

        return '';
    }

    /**
     * 从父问题题干中提取子题算式列表
     * 
     * 例如："用竖式计算。260×3= 395×2= 85×7= 105×6="
     * 返回：["260×3=", "395×2=", "85×7=", "105×6="]
     * 
     * 例如："计算下面各题。(336+120)×2 200-66×3 22×6×4"
     * 返回：["(336+120)×2", "200-66×3", "22×6×4"]
     */
    private function extractSubQuestionStemsFromParent($parentStem, $parentFullStem = '')
    {
        $text = $parentStem ?: $parentFullStem;
        if (empty($text)) {
            return [];
        }
        
        // 移除题号前缀和指令文字
        $text = preg_replace('/^\d+[\.、]\s*/u', '', $text);
        $text = preg_replace('/用竖式计算[。\.]\s*/u', '', $text);
        $text = preg_replace('/计算下面各题[。\.]\s*/u', '', $text);
        $text = preg_replace('/\(\d+分\)\s*/u', '', $text);
        
        $subStems = [];
        
        // 模式1：算式以等号结尾（竖式计算）
        // 260×3= 395×2= 85×7= 105×6=
        if (preg_match_all('/(\d+\s*[×\*×xX]\s*\d+\s*=)/u', $text, $matches)) {
            foreach ($matches[1] as $match) {
                // 去除数字和运算符之间的多余空格
                $cleaned = preg_replace('/(\d)\s+([×\*×xX=])/u', '$1$2', trim($match));
                $cleaned = preg_replace('/([×\*×xX])\s+(\d)/u', '$1$2', $cleaned);
                $subStems[] = $cleaned;
            }
        }
        
        // 模式2：脱式计算（不含等号），按空白分割后逐个匹配
        // (336+120)×2  200-66×3  22×6×4
        if (empty($subStems)) {
            // 先按多个空白分割成片段
            $parts = preg_split('/\s{2,}|\s*\n\s*/u', trim($text));
            if (count($parts) <= 1) {
                // 如果只有一个片段，尝试按"数字/)右括号+空格+数字/("分割
                $parts = preg_split('/(?<=[\)\d])\s+(?=[\d\(])/u', trim($text));
            }
            foreach ($parts as $part) {
                $part = trim($part);
                if (empty($part)) continue;
                // 每个片段必须包含运算符
                if (preg_match('/[\+\-\×\*\÷\/\(]/u', $part) && preg_match('/\d/u', $part)) {
                    // 过滤：如果中文占比超过30%，说明是应用题子问题，不是算式
                    preg_match_all('/[\x{4e00}-\x{9fff}]/u', $part, $chineseMatches);
                    $chineseCount = count($chineseMatches[0] ?? []);
                    $totalLength = mb_strlen($part);
                    $chineseRatio = $totalLength > 0 ? $chineseCount / $totalLength : 0;
                    if ($chineseRatio > 0.3) {
                        continue; // 跳过中文占比高的片段（应用题子问题）
                    }
                    
                    // 去除数字和运算符之间的多余空格（保留括号内的空格）
                    $cleaned = preg_replace('/(\d)\s+([\+\-\×\*\÷\/=])/u', '$1$2', $part);
                    $cleaned = preg_replace('/([\+\-\×\*\÷\/=])\s+(\d)/u', '$1$2', $cleaned);
                    $subStems[] = $cleaned;
                }
            }
        }
        
        return $subStems;
    }

    /**
     * 从reason中提取计算题算式作为stem
     * 
     * 例如："85×7的正确计算结果为595..." → "85×7="
     * 例如："计算时66×3的正确结果应为198..." → "66×3="
     */
    private function extractCalcStemFromReason($reason)
    {
        if (empty($reason)) {
            return '';
        }
        
        // 模式1：提取 "数字×数字" 或 "数字+数字" 等算式
        if (preg_match('/(\d+\s*[×\*×xX\+\-]\s*\d+)/u', $reason, $matches)) {
            return trim($matches[1]) . '=';
        }
        
        // 模式2：提取带括号的算式
        if (preg_match('/([\(\d][\d\s\+\-\×\*\(\)]+\d)/u', $reason, $matches)) {
            $expr = trim($matches[1]);
            if (preg_match('/[\+\-\×\*]/u', $expr)) {
                return $expr . '=';
            }
        }
        
        return '';
    }

    /**
     * 通过reason内容匹配找到正确的subStem索引
     * 
     * 当subStems的文本顺序与correct_slots的批改顺序不一致时，
     * 通过比较reason中的数字/算式特征来找到最匹配的subStem
     * 
     * 改进：优先使用精确匹配策略（如"395×2的正确计算结果"），
     * 避免数字重叠导致的误匹配。
     * 
     * @param array $subStems 提取的子题题干列表
     * @param string $slotReason slot的reason文本
     * @param int $defaultIndex 默认回退索引
     * @return int|null 匹配到的subStem索引，未匹配则返回null
     */
    private function matchSubStemToSlot($subStems, $slotReason, $defaultIndex)
    {
        if (empty($slotReason) || empty($subStems)) {
            return null;
        }
        
        // 如果只有一个subStem，直接返回
        if (count($subStems) === 1) {
            return 0;
        }
        
        // ========== 新增：优先使用精确匹配策略 ==========
        // 策略1：检查reason中是否明确提到某个subStem的算式
        // 例如："395×2的正确计算结果为790" → 匹配 "395×2="
        foreach ($subStems as $index => $subStem) {
            $cleanStem = str_replace('=', '', $subStem);
            // 匹配模式："{cleanStem}的正确计算结果" 或 "计算{cleanStem}" 或 "{cleanStem}=结果"
            $patterns = [
                '/' . preg_quote($cleanStem, '/') . '.*?正确/u',
                '/计算.*?' . preg_quote($cleanStem, '/') . '/u',
                '/' . preg_quote($cleanStem, '/') . '\s*=\s*\d+/u',
            ];
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $slotReason)) {
                    return $index;
                }
            }
        }
        
        // 策略2：使用评分函数
        $scores = [];
        
        foreach ($subStems as $index => $subStem) {
            $scores[$index] = $this->calculateMatchScore($slotReason, $subStem);
        }
        
        // 找到最高分
        $maxScore = max($scores);
        $bestIndices = array_keys($scores, $maxScore);
        
        // 如果最高分是0，无法匹配
        if ($maxScore <= 0) {
            return null;
        }
        
        // 如果只有一个最高分，直接返回
        if (count($bestIndices) === 1) {
            return $bestIndices[0];
        }
        
        // 多个相同最高分：使用更精确的特征匹配
        // 尝试找到唯一最佳匹配
        $bestIndex = $this->findUniqueBestMatch($subStems, $slotReason, $scores, $defaultIndex);
        
        return $bestIndex;
    }
    
    /**
     * 在多个相同最高分的候选中，找到唯一最佳匹配
     * 
     * 改进：添加基于位置的决胜局逻辑，优先选择算式在reason中出现位置更早的。
     * 这可以避免数字重叠导致的误匹配（如395×2=和85×7=）。
     * 
     * @param array $subStems
     * @param string $slotReason
     * @param array $scores
     * @param int $defaultIndex
     * @return int|null
     */


    /**
     * 从 reason 中提取算式，再匹配到对应的子题索引
     * 
     * 策略：从 reason 中提取数学算式（如 "85×7"），
     * 然后在 subStems 中找到包含该算式的子题，返回其索引。
     * 
     * 这比 calculateMatchScore() 更可靠，因为它直接匹配算式。
     *
     * @param string $slotReason slot 的 reason 文本
     * @param array $subStems 提取的子题题干列表
     * @return int|null 匹配到的 subStem 索引，未匹配则返回 null
     */
    /**
     * 从 reason 中提取算式，再匹配到对应的子题索引
     * 
     * 策略：从 reason 中提取数学算式（如 "85×7"），
     * 然后在 subStems 中找到包含该算式的子题，返回其索引。
     * 
     * 这比 calculateMatchScore() 更可靠，因为它直接匹配算式。
     *
     * @param string $slotReason slot 的 reason 文本
     * @param array $subStems 提取的子题题干列表
     * @return int|null 匹配到的 subStem 索引，未匹配则返回 null
     */
    private function matchSlotToSubStemByExpr($slotReason, $subStems)
    {
        if (empty($slotReason) || empty($subStems)) {
            return null;
        }

        // 步骤1：从 reason 中提取所有数学算式
        $exprPatterns = [
            '/(\d+\s*[×\*×xX]\s*\d+)/u',          // 乘法：260×3
            '/(\d+\s*[＋+]\s*\d+)/u',          // 加法
            '/(\d+\s*[－－]\s*\d+)/u',          // 减法
            '/(\d+\s*[÷\/?\/]\s*\d+)/u',         // 除法
            '/(「\d」\s*[+\-×\*÷\/?\/]\s*「\d」+)/u', // 带括号： (336+120)×2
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

    private function findUniqueBestMatch($subStems, $slotReason, $scores, $defaultIndex)
    {
        $maxScore = max($scores);
        $bestIndices = array_keys($scores, $maxScore);
        
        if (count($bestIndices) === 1) {
            return $bestIndices[0];
        }
        
        // ========== 新增：基于位置的决胜局 ==========
        // 策略1：选择完整算式在reason中出现位置更早的
        $bestIndex = null;
        $bestPos = PHP_INT_MAX;
        foreach ($bestIndices as $index) {
            $subStem = $subStems[$index];
            $cleanStem = str_replace('=', '', $subStem);
            $pos = mb_strpos($slotReason, $cleanStem);
            if ($pos !== false && $pos < $bestPos) {
                $bestPos = $pos;
                $bestIndex = $index;
            }
        }
        if ($bestIndex !== null) {
            return $bestIndex;
        }
        
        // ========== 原有逻辑：通过更精确的特征区分 ==========
        foreach ($bestIndices as $index) {
            $subStem = $subStems[$index];
            
            // 特征1：完整的算式作为子串出现在reason中
            // 例如：stem="395×2="，reason中包含"395×2的正确计算结果为790"
            $cleanStem = str_replace('=', '', $subStem);
            if (mb_strpos($slotReason, $cleanStem) !== false) {
                return $index;
            }
            
            // 特征2：stem中的第一个数字在reason中的位置
            // 提取stem中的第一个数字
            if (preg_match('/(\d+)/u', $subStem, $matches)) {
                $firstNum = $matches[1];
                // 如果reason中明确提到"计算时{firstNum}..."或"{firstNum}的正确计算"
                $patterns = [
                    '/计算时' . preg_quote($firstNum, '/') . '/u',
                    '/' . preg_quote($firstNum, '/') . '的正确计算/u',
                    '/' . preg_quote($firstNum, '/') . '×/u',
                ];
                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $slotReason)) {
                        return $index;
                    }
                }
            }
        }
        
        // ========== 新增：回退到默认索引之前，尝试数字顺序匹配 ==========
        // 策略2：检查stem中的数字是否按相同顺序出现在reason中
        foreach ($bestIndices as $index) {
            $subStem = $subStems[$index];
            preg_match_all('/\d+/u', $subStem, $stemNums);
            $stemNums = $stemNums[0] ?? [];
            
            if (count($stemNums) >= 2) {
                $allInOrder = true;
                $prevPos = -1;
                foreach ($stemNums as $num) {
                    $pos = mb_strpos($slotReason, $num);
                    if ($pos === false || $pos <= $prevPos) {
                        $allInOrder = false;
                        break;
                    }
                    $prevPos = $pos;
                }
                if ($allInOrder) {
                    return $index;
                }
            }
        }
        
        // 如果仍然无法区分，回退到默认索引
        return isset($subStems[$defaultIndex]) ? $defaultIndex : $bestIndices[0];
    }
    
    /**
     * 计算reason与stem的匹配分数
     * 
     * 匹配策略：
     * 1. stem中的每个数字如果在reason中出现，+1分
     * 2. stem中的运算符如果在reason中出现，+0.5分
     * 3. 完整的算式子串匹配（如"395×2"在reason中出现），+5分
     * 4. 连续数字序列匹配（如22×6×4中的22、6、4），+2分
     * 
     * @param string $reason
     * @param string $stem
     * @return float
     */
    private function calculateMatchScore($reason, $stem)
    {
        if (empty($reason) || empty($stem)) {
            return 0;
        }
        
        $score = 0;
        
        // 从stem中提取所有数字
        preg_match_all('/\d+/u', $stem, $stemNumbers);
        $stemNums = $stemNumbers[0] ?? [];
        
        // 从reason中提取所有数字
        preg_match_all('/\d+/u', $reason, $reasonNumbers);
        $reasonNums = $reasonNumbers[0] ?? [];
        
        // 策略1：stem中的每个数字如果在reason中出现，+1分
        foreach ($stemNums as $num) {
            if (in_array($num, $reasonNums)) {
                $score += 1;
            }
        }
        
        // 策略2：stem中的运算符如果在reason中出现，+0.5分
        $operators = ['+', '-', '×', '*', '÷', '/', '(', ')'];
        foreach ($operators as $op) {
            if (mb_strpos($stem, $op) !== false && mb_strpos($reason, $op) !== false) {
                $score += 0.5;
            }
        }
        
        // 策略3：完整的算式子串匹配（高权重）
        $cleanStem = str_replace('=', '', $stem);
        if (mb_strpos($reason, $cleanStem) !== false) {
            $score += 5;
        }
        
        // 策略4：连续数字序列匹配（如"22×6×4"中的"22"、"6"、"4"按顺序出现）
        if (count($stemNums) >= 2) {
            $sequenceMatch = true;
            foreach ($stemNums as $i => $num) {
                if ($i === 0) continue;
                $prevNum = $stemNums[$i - 1];
                $prevPos = mb_strpos($reason, $prevNum);
                $currPos = mb_strpos($reason, $num);
                if ($prevPos === false || $currPos === false || $currPos <= $prevPos) {
                    $sequenceMatch = false;
                    break;
                }
            }
            if ($sequenceMatch) {
                $score += 2;
            }
        }
        
        return $score;
    }

    /**
     * 从应用题reason中提取学生答案
     * 
     * 例如："用户作答列式为2×64×3，计算过程为128×3=384（千克）..."
     * 返回："384"
     */
    private function extractApplicationStudentAnswer($reason)
    {
        if (empty($reason)) {
            return '';
        }
        
        // 模式1："计算过程为...=数字"
        if (preg_match('/计算过程为[^=]*=\s*(\d+)/u', $reason, $matches)) {
            return $matches[1];
        }
        
        // 模式2："列式为...=数字"
        if (preg_match('/列式为[^=]*=\s*(\d+)/u', $reason, $matches)) {
            return $matches[1];
        }
        
        // 模式3：匹配等号后紧跟中文单位或标点之前的数字（单位列表仅保留数学题常见量词）
        // 使用[\x{4e00}-\x{9fff}]匹配任意CJK汉字，避免枚举过长
        if (preg_match('/=\s*(\d+)\s*[\x{4e00}-\x{9fff}\x{ff08}\x{3002}\x{3001}]/u', $reason, $matches)) {
            return $matches[1];
        }
        
        return '';
    }

    /**
     * 从应用题reason中提取正确答案
     * 针对应用题的答案格式，如"正确答案应为384千克"、"正确的计算结果为..."
     */
    private function extractApplicationCorrectAnswer($reason)
    {
        if (empty($reason)) {
            return '';
        }

        // 模式1：正确答案/正确结果 + 数字 + 单位
        if (preg_match('/正确(?:答案|结果)[为应是]\s*(\d+)/u', $reason, $m)) {
            return $m[1];
        }

        // 模式2：应该是/应为 + 数字
        if (preg_match('/(?:应该|应|正确)[为是]\s*(\d+)\s*[\x{4e00}-\x{9fff}]/u', $reason, $m)) {
            return $m[1];
        }

        // 模式3："最终答案为XXX"
        if (preg_match('/最终答案[为:：]\s*(\d+)/u', $reason, $m)) {
            return $m[1];
        }

        // 模式4：退化到通用正确答案提取
        return $this->extractCorrectAnswerFromReason($reason);
    }
}
