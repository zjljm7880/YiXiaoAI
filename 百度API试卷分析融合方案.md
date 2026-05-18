# 百度多API试卷数据融合分析方案

## 一、各API数据能力评估

### 1. 五个API的数据特征对比

| 维度 | 试卷分析与识别 | 试卷切题 (paper_cut_edu) | 智能作业批改 (correct_edu) | 文档解析 (doc_analysis) | 千帆大模型 |
|------|--------------|------------------------|--------------------------|----------------------|-----------|
| **核心功能** | 综合调用切题+批改+大模型 | 按题切割，识别题干/答案 | 对填写内容判断对错 | 全文OCR+版面分析 | 大模型推理分析 |
| **题干识别** | ✅ 依赖试卷切题 | ✅ **最佳**，含完整stem和words级别坐标 | ❌ 不返回题干 | ✅ **最完整**，含LaTeX公式 | ❌ 不返回题干 |
| **学生答案提取** | ⚠️ 依赖试卷切题 | ✅ 提取手写答案，但OCR质量差（"10"误识、"马"误识） | ✅ 提取但大量为空字符串 | ⚠️ **最佳**，含原题参考答案（如578、135、12） | ❌ 不提取 |
| **正确答案** | ❌ 无 | ❌ 无（reference_answer始终为空） | ❌ 不直接给出，通过reason反推 | ✅ **唯一直接给出**（括号内标注如(578)） | ❌ 无 |
| **对错判断** | ❌ correct_failed | ❌ 无 | ✅ **最佳**，per-slot级别判断 | ❌ 无 | ✅ 但仅对3道错题 |
| **解题思路** | ❌ 无 | ❌ 无 | ✅ 通过reason给出计算过程 | ❌ 无 | ✅ **最佳**，自然语言分析 |
| **分值信息** | ❌ 无 | ❌ 无（score字段始终为0） | ❌ 无 | ✅ **唯一包含**（"每空2分,共34分"、总分100+10） | ❌ 无 |
| **版面/布局** | ❌ 无 | ✅ 题目级别坐标 | ✅ 题目+答案区域坐标 | ✅ **最详细**，layout级别坐标 | ❌ 无 |
| **公式/数学** | ❌ 无 | ❌ 纯文本，"36 ×3"丢失空格 | ❌ 无 | ✅ **最佳**，自动转LaTeX如$2\times4\times35$ | ❌ 无 |

### 2. 关键发现

#### ❌ 核心痛点：五个API各有短板，**没有任何一个能单独完成任务**

| 问题 | 涉及API | 具体表现 |
|------|--------|---------|
| **题干格式混乱** | 试卷切题 | 第3题比较大小被合并为一整坨文本，6个子题混在一起，无法区分每个子题 |
| **学生答案OCR质量差** | 试卷切题 | 第1题答案"10"（实际应为"3"）和"马"（实际应为"3"）；第7题识别为"XO"（实际为"100"涂改后） |
| **批改接口提取答案字段为空** | 智能作业批改 | 17个slot中仅5个有student_answer，其余12个为空字符串 |
| **切题数量不一致** | 试卷切题 vs 批改 | 切题识别8道大题，批改识别8道大题17个slot（因为一道题有多个填空） |
| **正确答案缺失** | 试卷切题、智能作业批改 | reference_answer字段始终为空 |
| **大模型分析不完整** | 千帆大模型 | 只分析了3道错题，且分析内容泛泛，未给出具体解题步骤 |
| **文件过大** | 试卷分析与识别 | 22.5万字符/9126行，结构冗余严重 |

---

## 二、数据融合策略：各字段的最优数据源

### 最终融合字段映射表

| 目标字段 | 最优数据源 | 备选数据源 | 融合策略 |
|---------|-----------|-----------|---------|
| **题号** | 文档解析 | 试卷切题 | 文档解析的Markdown天然有序号 |
| **题干原文** | 文档解析 | 试卷切题 | 文档解析格式最规范，含LaTeX公式；切题作为交叉验证 |
| **题型** | 试卷切题 | 文档解析 | 切题有明确type字段（填空题=2） |
| **分值（总分规则）** | 文档解析 | — | "每空2分,共34分"是唯一来源 |
| **学生答案** | 智能作业批改(reason) > 文档解析(括号内容) > 试卷切题(handwriting) | 三源交叉验证 | 优先从批改的reason中提取（"用户作答为490"），辅以文档解析的括号内手写值，最后用切题的handwriting words |
| **正确答案** | 文档解析(括号内标注) > 智能作业批改(reason推理) | 两源互补 | 文档解析直接标注如(578)；批改的reason包含计算结果 |
| **是否正确** | 智能作业批改(correctResult) | 千帆大模型 | 批改的per-slot判断最权威（correctResult: 1=对, 2=错） |
| **错误原因** | 智能作业批改(reason) | 千帆大模型(analysis) | 批改reason给出具体计算过程和对比 |
| **解题思路** | 千帆大模型(analysis) | 智能作业批改(reason) | 千帆给出自然语言建议；批改reason给出数学推理过程 |

---

## 三、具体实施方案

### 阶段一：数据标准化（PHP处理层）

#### 1.1 解析各API返回值

```php
// 文件路径约定
$sources = [
    'paper_analysis' => '试卷分析与识别.txt',  // 综合分析（含all_elements和doc_analysis）
    'paper_cut'      => '试卷切题.txt',         // paper_cut_edu
    'correct_edu'    => '智能作业批发.txt',      // correct_edu
    'doc_analysis'   => '文档解析.md',           // doc_analysis (Markdown格式)
    'qianfan'        => '千帆大模型.txt',        // QianfanServiceV2
];
```

#### 1.2 从文档解析Markdown中提取结构化数据

文档解析返回的是Markdown格式，需要正则提取：

```php
/**
 * 从文档解析的Markdown中提取题目数据
 * 
 * 文档解析的优势：
 * 1. 题干格式最完整，自动转换LaTeX公式
 * 2. 部分括号内已标注参考答案，如 (578)、(13)
 * 3. 包含分值信息："每空2分,共34分"
 */
function parseDocAnalysis($markdown) {
    $result = [
        'title' => '',           // 试卷标题
        'total_score' => 0,      // 总分
        'bonus_score' => 0,      // 附加分
        'sections' => [],        // 大题分区
        'questions' => [],       // 题目列表
    ];
    
    // 提取标题
    if (preg_match('/^# (.+)/m', $markdown, $m)) {
        $result['title'] = $m[1];
    }
    
    // 提取分值规则：如"每空2分,共34分"
    if (preg_match('/每[空题].*?(\d+)分.*?共(\d+)分/', $markdown, $m)) {
        $result['score_per_item'] = (int)$m[1];
        $result['section_total'] = (int)$m[2];
    }
    
    // 提取总分：如"满分:100 分 +10 分"
    if (preg_match('/满分[：:]\s*(\d+)\s*分\s*[+＋]\s*(\d+)\s*分/', $markdown, $m)) {
        $result['total_score'] = (int)$m[1];
        $result['bonus_score'] = (int)$m[2];
    }
    
    // 逐题提取（按题号匹配）
    preg_match_all('/(\d+)\.\s*(.+?)(?=\n\d+\.|\n##|$)/s', $markdown, $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
        $result['questions'][] = [
            'num' => (int)$match[1],
            'stem_raw' => trim($match[2]),
        ];
    }
    
    return $result;
}
```

#### 1.3 从试卷切题中提取学生答案（按slot级别）

```php
/**
 * 从试卷切题的elements中提取答案
 * 
 * 关键点：一个题干可能有多个答案element
 * 答案的type_code为2，word_type为handwriting
 */
function extractStudentAnswersFromPaperCut($paperCutData) {
    $answers = [];
    
    foreach ($paperCutData['data']['questions'] as $q) {
        $qNum = $q['num'];
        $slotIndex = 0;
        
        foreach ($q['elements'] as $elem) {
            if ($elem['type_code'] === '2') { // 答案元素
                foreach ($elem['words'] as $word) {
                    if ($word['type'] === 'handwriting') {
                        $answers[] = [
                            'question_num' => $qNum,
                            'slot_index'   => $slotIndex,
                            'text'         => $word['text'],
                            'confidence'   => $elem['probability'] ?? 0,
                            'location'     => $word['location'],
                        ];
                        $slotIndex++;
                    }
                }
            }
        }
    }
    
    return $answers;
}
```

#### 1.4 从智能作业批改中提取对错判断

```php
/**
 * 从智能作业批改中提取最权威的对错判断
 * 
 * correctResult: 1=正确, 2=错误
 * reason字段中包含：学生答案、正确答案、计算过程
 */
function extractCorrectionResults($correctData) {
    $results = [];
    
    foreach ($correctData['questions'] as $item) {
        // 从reason中提取学生答案
        $studentAnswer = '';
        if (preg_match('/用户作答为(\S+?)[，,。]/u', $item['reason'], $m)) {
            $studentAnswer = $m[1];
        } elseif (preg_match('/作答为(\S+?)[，,。]/u', $item['reason'], $m)) {
            $studentAnswer = $m[1];
        }
        
        // 从reason中提取正确答案
        $correctAnswer = '';
        if (preg_match('/正确结果为(\S+?)[，,。]/u', $item['reason'], $m)) {
            $correctAnswer = $m[1];
        } elseif (preg_match('/正确结果应为(\S+?)[，,。]/u', $item['reason'], $m)) {
            $correctAnswer = $m[1];
        }
        
        $results[] = [
            'question_id'   => $item['question_id'],
            'slot_id'       => $item['slot_id'],
            'is_correct'    => $item['correct_result'] === 1,
            'reason'        => $item['reason'],
            'student_answer'=> $studentAnswer,
            'correct_answer'=> $correctAnswer,
            'handwriting_area' => $item['handwriting_area'],
        ];
    }
    
    return $results;
}
```

### 阶段二：多源数据融合（核心算法）

#### 2.1 建立题目-槽位(Slot)映射

这是最关键的一步——五个API的题目编号方式不同：

| API | 题目标识方式 | 示例 |
|-----|------------|------|
| 试卷切题 | 题号(num) | 第3题包含6个子答案 |
| 智能作业批改 | question_id + slot序号 | `...03` 的 `_2_0`到`_2_5` |
| 文档解析 | Markdown序号 | `3.` |
| 千帆大模型 | question_num | 1, 2, 3（只分析了3道错题） |

**融合方案：以智能作业批改的slot为基准单元**

```php
/**
 * 核心融合函数：将五个API的数据融合为统一结构
 */
function mergeAllSources($docAnalysis, $paperCut, $correctEdu, $qianfan) {
    $merged = [];
    
    // ---- Step 1: 以批改的slot为基准骨架 ----
    $slotGroups = [];
    foreach ($correctEdu['questions'] as $slot) {
        $qId = $slot['question_id'];
        $seq = (int)preg_replace('/.*_(\d+)$/', '$1', $slot['slot_id']);
        if (!isset($slotGroups[$qId])) {
            $slotGroups[$qId] = [];
        }
        $slotGroups[$qId][$seq] = $slot;
    }
    
    // ---- Step 2: 试卷切题按题号对齐 ----
    // 批改的question_id后缀对应切题的num
    // fde4c9246fea00ab10450dbe2b88961b01 -> 题号1
    // fde4c9246fea00ab10450dbe2b88961b02 -> 题号2
    // 以此类推...
    $qNumMap = [];
    foreach ($paperCut['data']['questions'] as $q) {
        $qNumMap[$q['num']] = $q;
    }
    
    $qIndex = 0;
    foreach ($slotGroups as $qId => $slots) {
        $qIndex++;
        $cutData = $qNumMap[$qIndex] ?? null;
        
        $question = [
            'question_num'  => $qIndex,
            'type'          => $cutData['type'] ?? '未知',
            'stem'          => '',  // 从文档解析填充
            'slots'         => [],
        ];
        
        // ---- Step 3: 融合每个slot ----
        foreach ($slots as $seq => $slot) {
            $slotIndex = $seq; // slot从0开始
            
            // 3a. 学生答案：优先批改reason > 切题handwriting
            $studentAnswer = extractFromReason($slot['reason'], 'student') 
                           ?? getCutHandwriting($cutData, $slotIndex) 
                           ?? '';
            
            // 3b. 正确答案：优先文档解析 > 批改reason推理
            $correctAnswer = getDocAnswer($docAnalysis, $qIndex, $slotIndex)
                           ?? extractFromReason($slot['reason'], 'correct')
                           ?? '';
            
            // 3c. 对错判断
            $isCorrect = $slot['correct_result'] === 1;
            
            // 3d. 解题思路：从千帆或批改reason中获取
            $solution = getQianfanAnalysis($qianfan, $qIndex) 
                     ?? ($slot['reason'] ?: '');
            
            $question['slots'][] = [
                'slot_index'    => $slotIndex,
                'student_answer'=> $studentAnswer,
                'correct_answer'=> $correctAnswer,
                'is_correct'    => $isCorrect,
                'reason'        => $slot['reason'],
                'solution'      => $solution,
            ];
        }
        
        $merged[] = $question;
    }
    
    return $merged;
}
```

#### 2.2 学生答案提取的优先级策略

**这是整个方案中最难的部分，因为各API的学生答案质量差异巨大：**

```php
/**
 * 学生答案三级提取策略
 */
function extractStudentAnswer($correctSlot, $cutElements, $docText, $slotIndex) {
    $answer = '';
    $source = '';
    
    // 【第一优先级】从智能作业批改的reason中正则提取
    // reason格式举例：
    // "该题计算102×5-20，正确结果为490，用户作答为490，与结果一致"
    // "题干为36×3的积是几位数，36×3=108，是三位数，用户填写108，未按照要求回答位数"
    if (preg_match('/用户(?:作答|填写)为["""]?(\S+?)["""]?[，,。]/u', $correctSlot['reason'], $m)) {
        $answer = $m[1];
        $source = 'correct_edu_reason';
    }
    // "识别作答为112，经核算图中共有112朵花"
    elseif (preg_match('/识别作答为(\S+?)[，,。]/u', $correctSlot['reason'], $m)) {
        $answer = $m[1];
        $source = 'correct_edu_reason';
    }
    // "作答内容为2个书架总层数"（文字答案）
    elseif (preg_match('/作答内容为(.+?)[，,。]/u', $correctSlot['reason'], $m)) {
        $answer = $m[1];
        $source = 'correct_edu_reason';
    }
    // "疑似为200"（涂改后答案）
    elseif (preg_match('/疑似为(\S+?)[，,。]/u', $correctSlot['reason'], $m)) {
        $answer = $m[1];
        $source = 'correct_edu_reason';
    }
    
    // 【第二优先级】从文档解析的括号内手写值提取
    // 文档解析的括号内容有时直接包含学生填写的值
    if (empty($answer) && $docText) {
        // 匹配括号内的数值（需要按位置对齐到具体slot）
        // 这一步需要更复杂的逻辑，通常需要结合坐标信息
    }
    
    // 【第三优先级】从试卷切题的handwriting words中获取
    if (empty($answer) && $cutElements) {
        $handwritingAnswers = [];
        foreach ($cutElements as $elem) {
            if ($elem['type_code'] === '2') {
                foreach ($elem['words'] as $word) {
                    if ($word['type'] === 'handwriting') {
                        $handwritingAnswers[] = $word['text'];
                    }
                }
            }
        }
        if (isset($handwritingAnswers[$slotIndex])) {
            $answer = $handwritingAnswers[$slotIndex];
            $source = 'paper_cut_handwriting';
        }
    }
    
    return [
        'text'   => $answer,
        'source' => $source,
    ];
}
```

### 阶段三：分值计算

#### 3.1 分值分配规则

```
来源：文档解析
- "一、填一填。(每空2分,共34分)"
- "满分:100 分 +10 分"
```

**分配策略：**

```php
/**
 * 分值计算
 * 
 * 一、填一填：每空2分，共34分（17个空）
 * 每个slot就是一个空，每个slot 2分
 * 
 * 二三四和附加题：需要从后续页面分析
 * 当前仅处理第一面的8道题（第一大部分）
 */
function calculateScores($mergedQuestions, $scorePerSlot = 2) {
    $totalScore = 0;
    $earnedScore = 0;
    
    foreach ($mergedQuestions as $q) {
        $qScore = 0;
        $qEarned = 0;
        
        foreach ($q['slots'] as $slot) {
            $qScore += $scorePerSlot;
            if ($slot['is_correct']) {
                $qEarned += $scorePerSlot;
            }
        }
        
        // 注意：批改是"从宽处理"，某些涂改答案被判定正确
        // 实际应用中可配置严格/宽松模式
        
        $q['question_score'] = $qScore;
        $q['earned_score']   = $qEarned;
        
        $totalScore += $qScore;
        $earnedScore += $qEarned;
    }
    
    return [
        'total_score' => $totalScore,
        'earned_score'=> $earnedScore,
        'accuracy'    => $totalScore > 0 
            ? round($earnedScore / $totalScore * 100, 1) 
            : 0,
    ];
}
```

### 阶段四：最终输出结构

#### 4.1 融合后的统一JSON结构

```json
{
  "paper_info": {
    "title": "第一单元过关测试卷",
    "subject": "数学",
    "grade": "三年级",
    "total_score": 100,
    "bonus_score": 10,
    "time_limit": "90分钟"
  },
  "scoring_rules": {
    "section_1": {
      "name": "填一填",
      "score_per_slot": 2,
      "total_slots": 17,
      "section_total": 34
    }
  },
  "summary": {
    "total_slots": 17,
    "correct": 15,
    "wrong": 2,
    "accuracy": "88.2%",
    "earned_score": 30,
    "section_score": 34
  },
  "questions": [
    {
      "question_num": 1,
      "type": "填空题",
      "stem": "36×3的积是()位数；250×4的积的末尾有()个0。",
      "stem_latex": "36×3的积是( )位数；250×4的积的末尾有( )个0。",
      "score": 4,
      "slots": [
        {
          "slot_index": 0,
          "sub_stem": "36×3的积是()位数",
          "student_answer": "108",
          "student_answer_source": "correct_edu_reason",
          "correct_answer": "3",
          "correct_answer_source": "correct_edu_reason",
          "is_correct": false,
          "error_type": "答非所问",
          "reason": "题目要求判断位数，学生填写了积108而非位数3",
          "solution": "36×3=108，108是三位数，所以答案应为3",
          "score": 2,
          "earned": 0
        },
        {
          "slot_index": 1,
          "sub_stem": "250×4的积的末尾有()个0",
          "student_answer": "3",
          "student_answer_source": "correct_edu_reason",
          "correct_answer": "3",
          "correct_answer_source": "correct_edu_reason",
          "is_correct": true,
          "reason": "250×4=1000，末尾有3个0",
          "solution": "250×4=1000，1000末尾有3个0",
          "score": 2,
          "earned": 2
        }
      ],
      "earned_score": 2,
      "mistake_analysis": "第1空未审清题意，题目问的是'位数'而非'积的值'"
    }
  ]
}
```

---

## 四、各API的致命问题与规避方案

### 问题1：试卷切题的学生答案OCR质量不可信

**现象：**
| 真实答案 | 切题识别结果 | 偏差 |
|---------|------------|------|
| 3 | "10" | 完全错误 |
| 3 | "马" | 完全错误 |
| 100（涂改后） | "XO" | 完全错误 |
| 每个书架能放多少本书 | "午个书架能放多少本书" | 错别字 |

**规避方案：**
- 试卷切题的手写OCR **仅作为备选**，不作为主要数据源
- 优先使用智能作业批改的reason中提取的答案（准确率更高）
- 对涂改/模糊字迹，批改接口通过图片区域分析比纯OCR更可靠

### 问题2：智能作业批改的student_answer字段大量为空

**现象：** 17个slot中仅5个有值，其余12个为空字符串。

**规避方案：**
- 不使用student_answer字段，改用reason字段的正则提取
- reason格式稳定，包含"用户作答为XXX"的模式

### 问题3：各API题目编号对齐困难

**现象：**
- 试卷切题按大题编号（num: 1-8），一个大题可能包含多个slot
- 智能作业批改按question_id+slot_id编号
- 千帆大模型按question_num编号（且只分析3道）

**规避方案：**
- 以智能作业批改为基准，通过question_id后缀顺序映射到试卷切题的num
- 建立显式映射表（见下方）

### 问题4：题干分割问题（第3题最严重）

**现象：** 第3题"在○里填上><或="包含6个小比较式，切题将其全部合并为一整坨文本。

**规避方案：**
- 使用文档解析的Markdown作为题干主源（已自然按行分割）
- 对比较大小类题目，用正则按行拆分为独立子题

---

## 五、question_id ↔ 题号 映射表

| 批改 question_id 后缀 | 切题 num | 对应题目 |
|----------------------|---------|---------|
| `...61b01` | 1 | 36×3的积是几位数; 250×4的积末尾有几个0 |
| `...61b02` | 2 | 比102的5倍少20的数; ()的8倍是88; 12的9倍是() |
| `...61b03` | 3 | 在○里填上><或=（6个小比较式） |
| `...61b04` | 4 | 估一估,图中大约有()朵花 |
| `...61b05` | 5 | 书架问题（2个空） |
| `...61b06` | 6 | 32个星期零4天=( )天 |
| `...61b07` | 7 | 25米泳道游4个来回 |
| `...61b08` | 8 | □94×3与□49×3的差值 |

---

## 六、第1面试卷完整分析结果（示例）

基于五个API数据的交叉验证，第1面（第一大题填空题，共8题17个空）的分析结果：

| 题号 | 子空 | 题干摘要 | 学生答案 | 正确答案 | 对错 | 分值 |
|-----|------|---------|---------|---------|------|------|
| 1-1 | 第1空 | 36×3的积是()位数 | 108 | 3 | ❌ | 2 |
| 1-2 | 第2空 | 250×4的积末尾有()个0 | 3 | 3 | ✅ | 2 |
| 2-1 | 第1空 | 比102的5倍少20的数是() | 490 | 490 | ✅ | 2 |
| 2-2 | 第2空 | ()的8倍是88 | 11 | 11 | ✅ | 2 |
| 2-3 | 第3空 | 12的9倍是() | 108 | 108 | ✅ | 2 |
| 3-1 | 第1空 | 68×8 ○ 560 | < | < | ✅ | 2 |
| 3-2 | 第2空 | 800 ○ 360×2 | > | > | ✅ | 2 |
| 3-3 | 第3空 | 3×123 ○ 132×2 | < | > | ❌ | 2 |
| 3-4 | 第4空 | 195×4 ○ 800 | < | < | ✅ | 2 |
| 3-5 | 第5空 | 156×6 ○ 156×2×3 | = | = | ✅ | 2 |
| 3-6 | 第6空 | 0×950 ○ 0+950 | < | < | ✅ | 2 |
| 4-1 | 第1空 | 图中大约有()朵花 | 112 | 112 | ✅ | 2 |
| 5-1 | 第1空 | 2×4×35先算的是() | 2个书架一共有多少层 | 2个书架一共有多少层 | ✅ | 2 |
| 5-2 | 第2空 | 2×(4×35)先算的是() | 午个书架能放多少本书 | 每个书架能放多少本书 | ✅(宽容) | 2 |
| 6-1 | 第1空 | 32星期零4天=()天 | 578(涂改) | 578 | ✅(涂改) | 2 |
| 7-1 | 第1空 | 4个来回游了()米 | 100→200(涂改) | 200 | ✅(涂改) | 2 |
| 8-1 | 第1空 | □94×3比□49×3小() | 13→135(涂改) | 135 | ✅(涂改) | 2 |

**统计：** 17空，答对15空，答错2空，得分 30/34 = 88.2%

### 错题详细分析

#### 错题1：第1题第1空
- **题干：** 36×3的积是( )位数
- **学生答案：** 108
- **正确答案：** 3（三位数）
- **错误类型：** 审题不清——题目问的是"位数"，学生答的是"积的值"
- **解题思路：** 先算36×3=108，再判断108是三位数，所以答案为3

#### 错题2：第3题第3空
- **题干：** 3×123 ○ 132×2
- **学生答案：** <
- **正确答案：** >
- **错误类型：** 计算错误
- **解题思路：** 3×123=369，132×2=264，369>264，所以填>

---

## 七、技术实现路线图

### 推荐架构

```
                    ┌─────────────────────────┐
                    │   原始试卷图片           │
                    └────────────┬────────────┘
                                 │
              ┌──────────────────┼──────────────────┐
              ▼                  ▼                   ▼
     ┌────────────────┐ ┌──────────────┐  ┌──────────────┐
     │  文档解析API    │ │ 试卷切题API   │  │ 作业批改API   │
     │ (doc_analysis) │ │(paper_cut)   │  │(correct_edu) │
     └───────┬────────┘ └──────┬───────┘  └──────┬───────┘
             │                 │                  │
             ▼                 ▼                  ▼
     ┌──────────────────────────────────────────────────┐
     │            数据融合引擎 (PHP)                      │
     │  1. 题目-槽位映射                                   │
     │  2. 多源答案优先级提取                               │
     │  3. 正确答案推理                                    │
     │  4. 分值计算                                       │
     │  5. 错误分析生成                                    │
     └──────────────────────┬───────────────────────────┘
                            │
                            ▼
     ┌──────────────────────────────────────────────────┐
     │           千帆大模型 (补充解题思路)                  │
     │  仅针对错题，生成个性化解题建议                       │
     └──────────────────────┬───────────────────────────┘
                            │
                            ▼
     ┌──────────────────────────────────────────────────┐
     │              统一输出 JSON                        │
     │  题干 + 学生答案 + 正确答案 + 对错 + 解题思路 + 分值  │
     └──────────────────────────────────────────────────┘
```

### 实现步骤

1. **Step 1**：搭建数据解析层，分别解析5个API的返回值
2. **Step 2**：实现题目-槽位映射算法（question_id ↔ num）
3. **Step 3**：实现学生答案三级提取（批改reason > 文档解析 > 切题handwriting）
4. **Step 4**：实现正确答案提取（文档解析括号值 + 批改reason推理）
5. **Step 5**：实现分值计算逻辑
6. **Step 6**：对错题调用千帆大模型生成个性化解题思路
7. **Step 7**：输出统一JSON + 前端展示

### 关键建议

1. **不要依赖试卷切题的handwriting OCR**——质量太差，"10"和"马"这种误识别会导致严重错误
2. **智能作业批改的reason字段是金矿**——包含学生答案、正确答案、计算过程，需要仔细正则提取
3. **文档解析的Markdown是最结构化的**——题干、公式、分值信息都从这里获取
4. **千帆大模型适合作为锦上添花**——只在错题分析阶段调用，给出自然语言解题建议
5. **涂改答案需要特殊处理**——批改接口的"从宽处理"策略值得借鉴，但建议做成可配置项（严格/宽松模式）
