# 百度API试卷批改数据融合方案 V2（详细落地版）

> 基于 `H:\phpstudy_pro\WWW\YiXiaoAi\addons\TutorPro\api_raw_exports` 下全部6个JSON文件的深度分析。

---

## 一、数据源总览

本次分析涵盖6个数据文件，对应5个百度API：

| 文件 | 对应API | 核心作用 | 数据量 |
|------|---------|---------|--------|
| `raw_paper_cut.json` | 试卷切题 API | 题目切分与区域定位 | 4道题 |
| `raw_correct.json` | 智能作业批改 API | 对/错判断、批改原因 | 9个slot |
| `raw_doc_analysis.json` | 文档解析 API（旧版） | 文字OCR + 公式识别 | 48词 + 20公式 |
| `raw_paddle_vl.json` | PaddleVL文档解析 | 返回Markdown/JSON解析URL | 2个URL |
| `full_task.json` | 数据库完整记录 | 包含以上所有原始数据 + 融合结果 | 226KB |
| `standard_result.json` | 现有融合结果 | 已有的标准化输出 | 13道子题 |

---

## 二、各API数据结构详解

### 2.1 raw_paper_cut（试卷切题）— 题目骨架

```json
{
  "qus_result_num": 4,
  "qus_result": [
    {
      "qus_type": "3",           // 题型码: 0=未知 1=选择 2=填空 3=计算 4=应用 5=解答
      "qus_probability": 0.8256, // 切题置信度
      "qus_location": {           // 题目区域（矩形四角坐标）
        "points": [{"x":181,"y":205}, {"x":1610,"y":205}, {"x":1610,"y":601}, {"x":181,"y":601}]
      },
      "qus_figure": [],           // 附图区域
      "elem_text": {              // 题目文字聚合
        "stem_text": "2.用竖式计算。 (8分) 260 ×3= 395 ×2= 85 ×7= 105 ×6=",
        "answer_text": "780 595 790 630 260 13 ...",  // OCR识别的答案（质量差，不可信）
        "subqus_text": "",        // 子题文本
        "option_text": "",        // 选项文本
        "interpretation_text": "" // 解析文本
      },
      "qus_element": [            // 题目组成元素（关键！）
        {
          "elem_type": "0",       // 0=文本 2=手写答案 4=图片/表格
          "elem_probability": 0.88,
          "elem_word": [          // 识别的文字
            {"word": "2.用竖式计算。 (8分)", "word_type": "print", "word_location": {...}}
          ],
          "elem_location": {"points": [...]},  // 元素区域
          "elem_text": {"stem_text": "...", "answer_text": "..."}
        }
      ]
    }
  ],
  "direction": 0
}
```

**可用字段**：
- ✅ `qus_location.points` → 题目矩形区域（x_min, x_max, y_min, y_max）
- ✅ `qus_type` → 题型分类
- ✅ `elem_text.stem_text` → 题干文本（最完整，含题号和分值）
- ✅ `elem_text.subqus_text` → 子题文本
- ✅ `qus_element[].elem_word[].word_type` → 区分印刷/手写（`print` / `handwriting`）
- ✅ `qus_element[].elem_location` → 每个元素的精确位置
- ⚠️ `elem_text.answer_text` → OCR质量差，不可作为主要答案来源

### 2.2 raw_correct（智能作业批改）— 批改结果

```json
{
  "isAllFinished": true,
  "imageResults": [
    {
      "result": [                 // 批改槽位数组（每道小题一个slot）
        {
          "correctResult": 1,     // 1=正确 2=错误
          "questionId": "92606e90...",  // 批改题目ID
          "type": 17,             // 17=填空/计算 5=应用题
          "question": "",         // 题目文本（通常为空）
          "questionArea": [       // 题目区域（与paper_cut可交叉验证）
            {"left_x":235, "right_x":578, "left_y":279, "right_y":578}
          ],
          "cropUrl": "http://...",  // 题目裁剪图片URL（可直接展示）
          "slot": [               // 内部子slot（计算题有2个：过程+结果）
            {
              "correctResult": 1,  // 子slot批改结果
              "reason": "题目为85×7，正确结果为595，竖式计算过程正确...",  // ⭐金矿字段
              "handwritingArea": { // 学生书写区域
                "left_x":444, "right_x":566, "left_y":294, "right_y":373
              },
              "seqence": 1,        // 子slot序号
              "slotId": "92606e..."
            }
          ]
        }
      ]
    }
  ]
}
```

**可用字段**：
- ✅ `correctResult` → 1=正确 2=错误（最可靠的批改结果）
- ✅ `slot[].reason` → **核心金矿**，包含：题目算式、正确答案、学生答案、错误原因
- ✅ `questionArea` → 批改区域坐标（用于与paper_cut匹配）
- ✅ `cropUrl` → 题目裁剪图（可直接前端展示）
- ✅ `handwritingArea` → 学生书写区域（用于标注位置）
- ✅ `type` → 17=计算/填空题 5=应用题

**reason字段解析规则**（从实际数据中总结的正则）：

| 信息类型 | 正则模式 | 示例匹配 |
|---------|---------|---------|
| 题目算式 | `题目为(.+?)，` | `题目为85×7，` |
| 正确答案 | `正确结果[为是]\s*(\S+)` | `正确结果为595` |
| 学生答案 | `用户作答.*?(\S+)|作答.*?(\S+)` | `用户作答的竖式结果为190` |
| 错误原因 | `(.+)` | `计算结果错误` |
| 计算过程 | `(.+?)，` | `竖式计算过程正确` |

### 2.3 raw_doc_analysis（文档解析旧版）— OCR补充

```json
{
  "layouts_num": 35,
  "results_num": 50,
  "words_result": [              // 文字识别结果
    {
      "type": "handwriting",     // print=印刷体 handwriting=手写体
      "words": "780",            // 识别文字
      "location": {"top":475, "left":1310, "width":141, "height":72}  // 精确位置
    }
  ],
  "formula_result": [             // 公式识别结果
    {
      "form_words": "8 5 × 7 = 5 9 5",  // LaTeX风格公式
      "form_location": {"top":278, "left":239, "width":293, "height":87}
    }
  ],
  "layouts": [                    // 版面分析
    {"layout": "text", "layout_location": [197,213,657,271], "layout_idx": [0]}
  ]
}
```

**可用字段**：
- ✅ `words_result[].type` → 区分印刷/手写
- ✅ `words_result[].words` → 文字内容
- ✅ `words_result[].location` → 精确坐标
- ✅ `formula_result[].form_words` → 公式（LaTeX格式）
- ⚠️ 公式识别有误差：如 "595" 识别为 "790"、"—3" 误识别

### 2.4 raw_paddle_vl（PaddleVL）— 结构化解析

```json
{
  "success": true,
  "status": "success",
  "markdown_url": "https://.../file-xxx.md?authorization=...",
  "parse_result_url": "https://.../file-xxx.json?authorization=..."
}
```

**可用字段**：
- ✅ `markdown_url` → 返回Markdown格式的试卷解析（需下载）
- ✅ `parse_result_url` → 返回JSON格式的结构化解析（需下载）
- 💡 此数据源返回的是下载URL，需要额外HTTP请求获取内容
- 💡 上一轮分析确认：JSON格式包含layout type分类、Y坐标、图片URL等丰富信息

### 2.5 standard_result（现有融合结果）— 对比参考

现有13道子题的融合结果，主要问题：
- **题号混乱**：num=1~13 没有区分大题/小题
- **题干缺失严重**：大部分 `stem=""`
- **答案来源标注不清**：`student_answer_source` 和 `correct_answer_source` 多为null
- **位置信息缺失**：所有 `location` 都是 `{x:0,y:0,left:0,top:0,width:80,height:60}` 默认值
- **缺少批改位置**：没有 `handwritingArea` 和 `cropUrl`

---

## 三、各API共通点与互补关系

### 3.1 共通点（跨API的一致性）

| 维度 | paper_cut | correct | doc_analysis | paddle_vl |
|------|-----------|---------|-------------|-----------|
| 题目区域 | ✅ `qus_location.points` | ✅ `questionArea` | ✅ `words_result[].location` | ✅ (JSON中) |
| 文字/答案 | ⚠️ answer_text质量差 | ✅ reason中提取 | ✅ words_result (手写/印刷) | ✅ Markdown |
| 题型分类 | ✅ `qus_type` (0-5) | ✅ `type` (5/17) | ❌ | ✅ (JSON中) |
| 分值信息 | ✅ stem_text中提取 | ❌ | ✅ words_result中 | ✅ Markdown中 |
| 批改对错 | ❌ | ✅ `correctResult` | ❌ | ❌ |
| 批改原因 | ❌ | ✅ `reason` | ❌ | ❌ |
| 裁剪图片 | ❌ | ✅ `cropUrl` | ❌ | ❌ |

### 3.2 互补关系图

```
试卷图片
  │
  ├─→ paper_cut ─→ 题目骨架（区域、题干、题型、分值、元素）
  │                    │
  ├─→ correct ───────→ 批改结果（对/错、reason、cropUrl、handwritingArea）
  │                    │
  ├─→ doc_analysis ──→ OCR补充（手写文字、公式、印刷文本）
  │                    │
  └─→ paddle_vl ─────→ 结构化解析（Markdown/JSON，含图片URL）
                       │
                       ▼
                  【数据融合】
                       │
                       ▼
              标准化输出（standard_fusion_v2.json）
```

### 3.3 匹配策略（关键算法）

**paper_cut ↔ correct 的匹配**：使用 Y坐标范围重叠度

```
对每个 correct slot:
  slot_area = questionArea → {y_min, y_max}
  对每个 paper_cut question:
    question_area = qus_location → {y_min, y_max}
    overlap = Y轴重叠长度 / min(slot高度, question高度)
    if overlap > 0.3: 匹配成功
```

**匹配结果验证**（本次数据）：

| correct slot | 匹配paper_cut题目 | Y重叠度 | correctResult |
|-------------|-------------------|---------|---------------|
| slot[0] 85×7 | Q2 竖式计算 | 1.00 | 1 (正确) |
| slot[1] 105×6 | Q2 竖式计算 | 1.00 | 1 (正确) |
| slot[2] 395×2 | Q2 竖式计算 | 0.99 | 2 (错误) |
| slot[3] 260×3 | Q2 竖式计算 | 0.96 | 1 (正确) |
| slot[4] 200-66×3 | Q3 脱式计算 | 1.00 | 1 (正确) |
| slot[5] 22×6×4 | Q3 脱式计算 | 1.00 | 1 (正确) |
| slot[6] (336+120)×2 | Q3 脱式计算 | 1.00 | 2 (错误) |
| slot[7] 电商问题 | Q1 应用题 | 1.00 | 1 (正确) |
| slot[8] 自助餐 | Q2 自助餐 | 1.00 | 2 (错误) |

> ⚠️ **发现问题**：paper_cut只识别出4道大题，而correct有9个slot（把竖式计算的4个小题拆开了）。一个paper_cut题目会对应多个correct slots。

---

## 四、标准化数据格式定义

### 4.1 顶层结构

```jsonc
{
  "meta": {
    "source": "data_fusion_v2",           // 融合版本
    "task_id": "task_xxx",                // 任务ID
    "student_id": "24",                   // 学生ID
    "student_name": "裴若楠",             // 学生姓名
    "subject": "math",                    // 学科
    "api_type": "exam",                   // API类型
    "image_url": "[...]",                 // 原始图片路径
    "created_at": "1777417593",           // 创建时间
    "paddle_vl_status": "success",        // PaddleVL状态
    "paddle_vl_markdown_url": "...",      // Markdown下载URL
    "paddle_vl_parse_url": "..."          // JSON解析下载URL
  },
  
  "api_summary": {
    "paper_cut": {"status": "success", "questions_detected": 4},
    "correct": {"status": "success", "slots_count": 9, "is_all_finished": true},
    "doc_analysis": {"status": "success", "words_count": 48, "formulas_count": 20},
    "paddle_vl": {"status": "success"}
  },
  
  "questions": [/* 题目数组 */],
  
  "raw_data_refs": {
    "paper_cut_file": "raw_paper_cut.json",
    "correct_file": "raw_correct.json",
    "doc_analysis_file": "raw_doc_analysis.json",
    "paddle_vl_file": "raw_paddle_vl.json"
  }
}
```

### 4.2 题目结构（questions[]）

```jsonc
{
  // ---- 基础信息 ----
  "question_num": 2,                       // 题号（从paper_cut提取）
  "display_num": "2",                      // 展示用题号（字符串，支持"2(1)"格式）
  "type": "3",                             // 题型码（paper_cut: qus_type）
  "type_name": "计算题",                    // 题型名称（映射表）
  "stem": "用竖式计算。 260 ×3= 395 ×2= 85 ×7= 105 ×6=",  // 清理后的题干
  "score": 8,                              // 分值（从题干提取）
  "probability": 0.8256,                   // paper_cut切题置信度
  
  // ---- 批改结果 ----
  "is_correct": true,                      // 整体对错（所有子slot都正确才算true）
  "correction_mark": "√",                  // 批改标记 "√" / "×" / ""
  "score_got": null,                       // 得分（需要额外逻辑计算）
  
  // ---- 答案区域 ----
  "student_answer": "790",                 // 学生最终答案
  "student_answer_source": "correct_reason", // 答案来源标注
  "correct_answer": "790",                 // 正确答案
  
  // ---- 解题分析 ----
  "reason": "题目为85×7，正确结果为595...",  // 批改原因（correct API reason）
  "analysis": null,                        // 错题分析（可由千帆大模型补充）
  
  // ---- 位置信息 ----
  "area": {                                // 题目整体区域（paper_cut qus_location）
    "x_min": 181, "x_max": 1610,
    "y_min": 205, "y_max": 601
  },
  "crop_url": "http://...",                // 题目裁剪图（correct cropUrl）
  "handwriting_areas": [                   // 学生书写区域（correct handwritingArea）
    {"x_min":444, "x_max":566, "y_min":294, "y_max":373}
  ],
  
  // ---- 批改Slot详情 ----
  "correct_slots": [                       // 关联的所有correct slots
    {
      "question_id": "92606e90...",
      "type": 17,
      "correct_result": 1,
      "area": {"x_min":235, "x_max":578, "y_min":279, "y_max":578},
      "crop_url": "http://...",
      "inner_slots": [                     // 子slot详情
        {
          "correct_result": 1,
          "reason": "题目为85×7，正确结果为595...",
          "handwriting_area": {...},
          "slot_id": "..."
        }
      ]
    }
  ],
  
  // ---- 子题 ----
  "sub_questions": [                       // 子题（从paper_cut subqus_text解析）
    {
      "sub_num": 1,
      "stem": "若星星是儿童,哪种付费方式更省钱?",
      "score": 5
    }
  ],
  
  // ---- OCR补充数据 ----
  "doc_formulas": [                        // 文档解析的公式
    {"latex": "2 6 0 \\times 3 = 7 8 0", "location": {...}}
  ],
  "doc_student_words": [                   // 文档解析的手写文字
    "780", "595", "630", "790"
  ],
  "stem_elements": [                       // 印刷体元素
    {"type": "print", "words": "85 ×7=", "location": {...}}
  ],
  "answer_elements": [                     // 手写体元素
    {"type": "handwriting", "words": "595", "location": {...}}
  ],
  "figure_elements": []                    // 图片/表格元素
}
```

### 4.3 字段来源映射表

| 标准化字段 | 优先来源 | 备选来源 | 提取方式 |
|-----------|---------|---------|---------|
| `question_num` | paper_cut `stem_text` 正则 | - | `re.match(r'(\d+)[.、]', stem_text)` |
| `type` / `type_name` | paper_cut `qus_type` | correct `type` | 映射表: 3→计算题, 5→应用题 |
| `stem` | paper_cut `elem_text.stem_text` | doc_analysis `words_result` | 正则清理题号和分值 |
| `score` | paper_cut `stem_text` | - | `re.search(r'（(\d+)分）', stem)` |
| `is_correct` | correct `correctResult` | - | 所有子slot都为1才为true |
| `student_answer` | correct `reason` 正则 | doc_analysis `handwriting` words | 从reason提取或OCR |
| `correct_answer` | correct `reason` 正则 | - | `re.search(r'正确结果[为是](\S+)', reason)` |
| `reason` | correct `slot[].reason` | - | 直接取第一个非空reason |
| `analysis` | 千帆大模型 | correct reason（含"错误"时） | 大模型补充或从reason截取 |
| `area` | paper_cut `qus_location` | - | 四角坐标→矩形 |
| `crop_url` | correct `cropUrl` | - | 直接取 |
| `handwriting_areas` | correct `slot[].handwritingArea` | - | 从所有关联slot汇总 |
| `doc_formulas` | doc_analysis `formula_result` | - | 按Y坐标筛选在题目区域内的 |
| `doc_student_words` | doc_analysis `words_result` | - | 筛选 type=handwriting 且在题目区域内 |

### 4.4 答案来源优先级

```
学生答案 (student_answer):
  1️⃣ correct API → reason字段正则提取（最可靠）
  2️⃣ doc_analysis → handwriting words（区域内的手写文字）
  3️⃣ paper_cut → answer_text（最不可靠，最后兜底）

正确答案 (correct_answer):
  1️⃣ correct API → reason字段正则提取（唯一可靠来源）
  2️⃣ 千帆大模型 → 如果correct未给出
```

---

## 五、融合流程（PHP实现伪代码）

```php
class DataFusionServiceV2
{
    /**
     * 融合所有API数据为标准化格式
     * 
     * @param array $rawPaperCut   raw_paper_cut JSON
     * @param array $rawCorrect    raw_correct JSON
     * @param array $rawDocAnalysis raw_doc_analysis JSON
     * @param array $rawPaddleVL   raw_paddle_vl JSON
     * @param array $fullTask      数据库完整记录
     * @return array 标准化输出
     */
    public function fuse(array $rawPaperCut, array $rawCorrect, 
                         array $rawDocAnalysis, array $rawPaddleVL, 
                         array $fullTask): array
    {
        // ========== 步骤1: 从 paper_cut 构建题目骨架 ==========
        $questions = $this->buildSkeletonFromPaperCut($rawPaperCut);
        
        // ========== 步骤2: 从 correct 匹配批改结果 ==========
        $correctSlots = $this->extractCorrectSlots($rawCorrect);
        $this->matchCorrectToQuestions($questions, $correctSlots);
        
        // ========== 步骤3: 从 doc_analysis 补充OCR ==========
        $this->enrichWithDocAnalysis($questions, $rawDocAnalysis);
        
        // ========== 步骤4: 从 paddle_vl 补充（如果URL可用） ==========
        if ($rawPaddleVL['status'] === 'success') {
            $this->enrichWithPaddleVL($questions, $rawPaddleVL);
        }
        
        // ========== 步骤5: 计算汇总信息 ==========
        $this->calculateSummary($questions);
        
        // ========== 步骤6: 组装最终输出 ==========
        return $this->buildOutput($questions, $fullTask, $rawPaddleVL);
    }
    
    /**
     * 步骤1: 从paper_cut构建题目骨架
     */
    private function buildSkeletonFromPaperCut(array $paperCut): array
    {
        $questions = [];
        foreach ($paperCut['qus_result'] as $index => $q) {
            $stemText = $q['elem_text']['stem_text'] ?? '';
            
            $questions[] = [
                'index'         => $index,
                'question_num'  => $this->extractQuestionNum($stemText),
                'type'          => $q['qus_type'],
                'type_name'     => $this->typeNameMap[$q['qus_type']] ?? '未知',
                'stem'          => $this->cleanStem($stemText),
                'full_stem'     => $stemText,
                'score'         => $this->extractScore($stemText),
                'area'          => $this->pointsToRect($q['qus_location']['points']),
                'probability'   => $q['qus_probability'],
                'sub_questions' => $this->parseSubQuestions($q['elem_text']['subqus_text']),
                // 待填充
                'is_correct'        => null,
                'student_answer'    => null,
                'correct_answer'    => null,
                'reason'            => null,
                'analysis'          => null,
                'correction_mark'   => '',
                'crop_url'          => '',
                'correct_slots'     => [],
                'handwriting_areas' => [],
                'doc_formulas'      => [],
                'doc_student_words' => [],
            ];
        }
        return $questions;
    }
    
    /**
     * 步骤2: 将correct slots匹配到paper_cut题目
     * 匹配策略：Y坐标范围重叠度 > 0.3
     */
    private function matchCorrectToQuestions(array &$questions, array $correctSlots): void
    {
        foreach ($correctSlots as $slot) {
            $slotArea = $this->questionAreaToRect($slot['questionArea']);
            $bestMatch = null;
            $bestOverlap = 0;
            
            foreach ($questions as &$q) {
                $overlap = $this->yOverlapRatio($slotArea, $q['area']);
                if ($overlap > $bestOverlap) {
                    $bestOverlap = $overlap;
                    $bestMatch = &$q;
                }
            }
            
            if ($bestMatch && $bestOverlap > 0.3) {
                $bestMatch['correct_slots'][] = $slot;
                
                // 从reason提取答案
                foreach ($slot['slot'] as $innerSlot) {
                    $reason = $innerSlot['reason'] ?? '';
                    if (!$reason) continue;
                    
                    // 提取正确答案
                    if (preg_match('/正确结果[为是]\s*(\S+)/u', $reason, $m)) {
                        $bestMatch['correct_answer'] = $m[1];
                    }
                    
                    // 标记错误
                    if ($innerSlot['correctResult'] == 2) {
                        $bestMatch['is_correct'] = false;
                        $bestMatch['analysis'] = $reason;
                    }
                    
                    // 首个reason作为主reason
                    if (!$bestMatch['reason']) {
                        $bestMatch['reason'] = $reason;
                    }
                    
                    // handwriting area
                    if ($innerSlot['handwritingArea']) {
                        $bestMatch['handwriting_areas'][] = 
                            $this->hwAreaToRect($innerSlot['handwritingArea']);
                    }
                }
                
                // crop_url
                if (!$bestMatch['crop_url'] && $slot['cropUrl']) {
                    $bestMatch['crop_url'] = $slot['cropUrl'];
                }
            }
            unset($q); // 解除引用
        }
        
        // 计算整体is_correct和correction_mark
        foreach ($questions as &$q) {
            if (empty($q['correct_slots'])) continue;
            
            $allCorrect = true;
            $hasCorrect = false;
            foreach ($q['correct_slots'] as $cs) {
                if ($cs['correctResult'] == 1) $hasCorrect = true;
                if ($cs['correctResult'] == 2) $allCorrect = false;
                foreach ($cs['slot'] as $iss) {
                    if ($iss['correctResult'] == 2) $allCorrect = false;
                }
            }
            
            if ($hasCorrect) {
                $q['is_correct'] = $allCorrect;
                $q['correction_mark'] = $allCorrect ? '√' : '×';
            }
        }
        unset($q);
    }
    
    /**
     * 步骤3: 从doc_analysis补充OCR信息
     */
    private function enrichWithDocAnalysis(array &$questions, array $docAnalysis): void
    {
        $words = $docAnalysis['words_result'] ?? [];
        $formulas = $docAnalysis['formula_result'] ?? [];
        
        foreach ($questions as &$q) {
            $area = $q['area'];
            
            // 筛选手写文字
            $handwritingWords = [];
            foreach ($words as $w) {
                $wTop = $w['location']['top'];
                if ($area['y_min'] <= $wTop && $wTop <= $area['y_max']) {
                    if ($w['type'] === 'handwriting') {
                        $handwritingWords[] = $w['words'];
                    }
                }
            }
            $q['doc_student_words'] = $handwritingWords;
            
            // 筛选公式
            $areaFormulas = [];
            foreach ($formulas as $f) {
                $fTop = $f['form_location']['top'];
                if ($area['y_min'] <= $fTop && $fTop <= $area['y_max']) {
                    $areaFormulas[] = [
                        'latex' => $f['form_words'],
                        'location' => $f['form_location'],
                    ];
                }
            }
            $q['doc_formulas'] = $areaFormulas;
            
            // 如果student_answer为空，从OCR尝试提取
            if (!$q['student_answer'] && !empty($handwritingWords)) {
                $q['student_answer'] = $handwritingWords[0];
                $q['student_answer_source'] = 'doc_analysis_ocr';
            }
        }
        unset($q);
    }
}
```

---

## 六、现有方案 vs 新方案对比

| 维度 | 现有 standard_result | 新方案 fusion_v2 |
|------|---------------------|-----------------|
| 题目数量 | 13道（大题拆小题，编号混乱） | 4道（按paper_cut大题组织） |
| 题干 | 大部分为空 | 从paper_cut提取完整题干 |
| 题型 | 全部"填空题"（错误） | 按paper_cut正确分类 |
| 学生答案 | source多为null | 标注来源：correct_reason/doc_analysis_ocr |
| 正确答案 | 部分缺失 | 从correct reason正则提取 |
| 批改原因 | 有但不完整 | 保留原始reason + 错题分析 |
| 批改位置 | ❌ 无 | ✅ handwritingArea + cropUrl |
| 题目区域 | 默认值{x:0,y:0} | paper_cut精确坐标 |
| 公式数据 | ❌ 无 | ✅ doc_analysis公式 |
| 子题结构 | ❌ 无 | ✅ 从subqus_text解析 |
| API调用状态 | ❌ 无 | ✅ api_summary |
| 原始数据溯源 | ❌ 无 | ✅ raw_data_refs |

---

## 七、数据质量评估与已知问题

### 7.1 各数据源质量评级

| 数据源 | 质量 | 说明 |
|--------|------|------|
| correct批改结果 | ⭐⭐⭐⭐⭐ | correctResult准确，reason信息丰富 |
| correct reason | ⭐⭐⭐⭐ | 答案提取可靠，但有时把中间结果当最终答案 |
| paper_cut题干 | ⭐⭐⭐⭐ | 题干完整，区域坐标准确，但answer_text不可信 |
| doc_analysis OCR | ⭐⭐⭐ | 手写识别有误差（"12.8"实为"128"、"70"实为"595"） |
| doc_analysis公式 | ⭐⭐⭐ | 公式格式化输出但有OCR误差 |
| paddle_vl | ⭐⭐⭐⭐ | 需额外下载，但结构化信息丰富 |

### 7.2 本次数据发现的具体问题

1. **395×2=790 正确，但竖式中间步骤识别为190（错误）**
   - correct slot[2] 的 inner_slot[0] 判定错误，inner_slot[1] 判定正确
   - 说明竖式计算的中间步骤批改不可靠，应看最终结果

2. **336+120=456（正确），但学生写成了450**
   - correct reason: "识别作答第一步336+120计算错误，正确和应为456"
   - doc_analysis OCR: "=450×2" 确认学生确实写错了

3. **22×6=132，132×4=528 正确，但OCR识别为728**
   - doc_analysis formula: "EA28" 误识别
   - correct reason确认: "最终结果填写的数值经识别为528"

4. **自助餐题(1): 学生只写了"115+751"，未完整计算**
   - correct判定: 错误
   - reason: "用户未完整计算两种方式的总费用"

### 7.3 score_got 计算逻辑（待实现）

当前方案中 `score_got` 为null，需要额外逻辑：
- 如果一道大题内所有correct slots都正确 → score_got = score
- 如果部分错误 → 需要按小题分值比例扣分
- 具体扣分规则需确认业务需求

---

## 八、实施建议

### 8.1 PHP实现步骤

1. **创建 `DataFusionServiceV2.php`**（替代现有 `DataFusionService.php`）
2. **实现5步融合流程**：paper_cut骨架 → correct匹配 → doc_analysis补充 → paddle_vl补充 → 汇总
3. **修改 `ProcessCorrectionJob`**：调用V2融合服务
4. **数据库字段**：`results` 字段存储V2格式JSON
5. **前端适配**：使用新的标准化格式渲染批改结果

### 8.2 关键函数清单

| 函数名 | 输入 | 输出 | 说明 |
|--------|------|------|------|
| `buildSkeleton()` | raw_paper_cut | questions[] | 构建题目骨架 |
| `matchCorrectSlots()` | questions[], correct_slots | questions[] | Y坐标匹配 |
| `extractAnswerFromReason()` | reason string | student_answer, correct_answer | 正则提取答案 |
| `enrichWithDocAnalysis()` | questions[], doc_analysis | questions[] | OCR补充 |
| `yOverlapRatio()` | area1, area2 | float 0-1 | Y轴重叠度计算 |
| `pointsToRect()` | points[] | {x_min, x_max, y_min, y_max} | 四角转矩形 |
| `calculateScoreGot()` | questions[] | questions[] | 计算得分 |

---

## 九、附：生成的标准化数据文件

已基于6个API的真实数据生成标准化示例文件：

- **`standard_fusion_v2.json`** — 4道题目的完整融合数据，包含：
  - Q2 竖式计算（8分）：4个correct slots，其中395×2有错误标记
  - Q3 脱式计算（9分）：3个correct slots，(336+120)×2有错误
  - Q1 电商应用题（5分）：1个correct slot，正确
  - Q2 自助餐应用题（10分）：1个correct slot，错误
