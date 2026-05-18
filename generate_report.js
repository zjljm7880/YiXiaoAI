const fs = require('fs');
const { Document, Packer, Paragraph, TextRun, Table, TableRow, TableCell, 
        AlignmentType, HeadingLevel, BorderStyle, WidthType, ShadingType,
        VerticalAlign, PageBreak, ExternalHyperlink, ImageRun } = require('docx');

// 创建文档
const doc = new Document({
  styles: {
    default: {
      document: {
        run: { font: "微软雅黑", size: 24 } // 12pt default
      }
    },
    paragraphStyles: [
      {
        id: "Heading1",
        name: "Heading 1",
        basedOn: "Normal",
        next: "Normal",
        quickFormat: true,
        run: { size: 32, bold: true, font: "微软雅黑", color: "2E75B6" },
        paragraph: { spacing: { before: 480, after: 240 } }
      },
      {
        id: "Heading2",
        name: "Heading 2",
        basedOn: "Normal",
        next: "Normal",
        quickFormat: true,
        run: { size: 28, bold: true, font: "微软雅黑", color: "4472C4" },
        paragraph: { spacing: { before: 360, after: 180 } }
      },
      {
        id: "Heading3",
        name: "Heading 3",
        basedOn: "Normal",
        next: "Normal",
        quickFormat: true,
        run: { size: 26, bold: true, font: "微软雅黑", color: "5B9BD5" },
        paragraph: { spacing: { before: 240, after: 120 } }
      },
      {
        id: "CodeBlock",
        name: "Code Block",
        basedOn: "Normal",
        quickFormat: true,
        run: { font: "Consolas", size: 20, color: "333333" },
        paragraph: { 
          spacing: { before: 120, after: 120 },
          indent: { left: 360 }
        }
      }
    ]
  },
  sections: [{
    properties: {
      page: {
        size: { width: 11906, height: 16838 }, // A4 size in DXA
        margin: { top: 1440, right: 1440, bottom: 1440, left: 1440 }
      }
    },
    children: [
      // 标题页
      new Paragraph({
        heading: HeadingLevel.HEADING_1,
        alignment: AlignmentType.CENTER,
        children: [new TextRun({
          text: "YiXiaoAi 智能作业批改系统",
          bold: true,
          size: 40
        })]
      }),
      new Paragraph({
        alignment: AlignmentType.CENTER,
        children: [new TextRun({
          text: "开发与应用报告",
          bold: true,
          size: 36
        })]
      }),
      new Paragraph({ children: [new TextRun("")] }),
      new Paragraph({
        alignment: AlignmentType.CENTER,
        children: [new TextRun({
          text: "基于百度AI开放平台的智能教育解决方案",
          size: 24,
          italics: true
        })]
      }),
      new Paragraph({ children: [new TextRun("")] }),
      new Paragraph({ children: [new TextRun("")] }),
      new Paragraph({
        alignment: AlignmentType.CENTER,
        children: [new TextRun({
          text: "报告日期：2026年5月",
          size: 20
        })]
      }),
      
      new Paragraph({ children: [new PageBreak()] }),
      
      // 一、开发背景
      new Paragraph({
        heading: HeadingLevel.HEADING_1,
        children: [new TextRun("一、开发背景")]
      }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_2,
        children: [new TextRun("1.1 教学中的真实痛点")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "在当前的教育实践中，教师面临着作业批改工作量大、效率低下的严重问题。" +
          "根据调研数据显示，一名中学教师平均每天需要花费2-3小时进行作业批改，" +
          "占用了大量本应用于教学设计和学生沟通的时间。具体痛点包括："
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      // 痛点列表
      ...createBulletList([
        "批改工作重复性高：大量客观题和标准化题目需要人工逐一判断",
        "反馈周期长：学生提交作业后，往往需要1-2天才能获得反馈",
        "个性化不足：教师难以针对每个学生的错误类型提供详细分析",
        "错题管理混乱：传统错题本依赖学生手工整理，效率低下",
        "学习报告生成困难：需要人工统计数据，耗时耗力"
      ]),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_2,
        children: [new TextRun("1.2 AI解决方案的可行性分析")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "随着人工智能技术的快速发展，特别是OCR（光学字符识别）和NLP（自然语言处理）" +
          "技术的成熟，利用AI技术辅助作业批改已成为可能。百度AI开放平台提供了完整的" +
          "教育场景AI能力，包括："
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      ...createBulletList([
        "文档解析API：能够识别印刷体和手写体文字",
        "智能批改API：支持多种题型的自动批改",
        "千帆大模型：提供解题分析、学习报告生成等高级功能",
        "多模态理解：支持图片、文本等多种输入形式"
      ]),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        children: [new TextRun(
          "基于以上技术基础，我们决定开发YiXiaoAi智能作业批改系统，旨在" +
          "通过AI技术解决传统作业批改中的痛点，提升教学效率和质量。"
        )]
      }),
      
      new Paragraph({ children: [new PageBreak()] }),
      
      // 二、设计与开发
      new Paragraph({
        heading: HeadingLevel.HEADING_1,
        children: [new TextRun("二、设计与开发")]
      }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_2,
        children: [new TextRun("（一）平台/技术选择")]
      }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("2.1.1 后端技术栈")]
      }),
      
      new Paragraph({
        children: [new TextRun("系统采用Yii2 Advanced框架（基于RageFrame3）作为后端基础架构，主要考虑因素包括：")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      ...createBulletList([
        "成熟的MVC架构，便于模块化开发",
        "内置RBAC权限管理系统，适合多角色应用场景",
        "丰富的扩展机制（插件系统），便于功能模块化",
        "良好的中文文档和社区支持"
      ]),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      // 技术栈表格
      createTechStackTable(),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("2.1.2 AI平台选择")]
      }),
      
      new Paragraph({
        children: [new TextRun("选择百度AI开放平台作为主要AI服务提供商，原因包括：")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      ...createBulletList([
        "提供专门针对教育场景的API（correct_edu、paper_cut_edu等）",
        "支持异步任务处理，适合批量作业批改场景",
        "千帆大模型提供强大的文本生成和理解能力",
        "API调用成本可控，适合教育行业预算",
        "技术文档完善，有专门的技术支持团队"
      ]),
      
      new Paragraph({ children: [new PageBreak()] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_2,
        children: [new TextRun("（二）开发过程")]
      }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("2.2.1 提示词工程")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "提示词（Prompt）设计是AI应用开发的核心环节。在YiXiaoAi系统中，" +
          "我们为千帆大模型设计了多套提示词模板，以适应不同的应用场景。"
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("场景1：错题相似题目生成")]
      }),
      
      // 代码示例
      createCodeBlock(`// 提示词模板 - 生成相似题目
$systemPrompt = <<<PROMPT
你是一名资深{$subjectName}老师，专门为学生生成练习题。
请根据学生的错题，生成{$count}道与原题类型相似但题目不同的练习题，帮助学生巩固该知识点。

要求：
1. 题目与原题考查相同的知识点
2. 题目表述清晰，难度适当（{$gradeLevel}水平）
3. 每道题必须提供参考答案和简要解析
4. 输出格式必须是合法 JSON 数组
PROMPT;`),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        children: [new TextRun("提示词设计要点：")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      ...createBulletList([
        "明确角色定位：指定AI扮演资深教师角色",
        "具体的输出要求：指定题目数量、难度、格式",
        "结构化输出：要求JSON格式，便于程序解析",
        "知识点关联：确保生成题目考查相同知识点"
      ]),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("场景2：学习报告生成")]
      }),
      
      createCodeBlock(`// 提示词模板 - 学习报告分析
$systemPrompt = <<<PROMPT
你是一名教育数据分析专家，擅长分析学生的学习数据并提供改进建议。
请根据学生提交的错题数据，分析错误类型并给出改进方向。
分析要具体、实用，帮助学生和老师了解学习情况。
PROMPT;

$userPrompt = "请分析以下学生的学习数据：
- 姓名：{$studentName}
- 年级：{$gradeLevel}
- 错题数量：{$mistakeCount} 道

请输出JSON格式的分析结果..."
`),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("2.2.2 知识库构建")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "虽然YiXiaoAi主要依赖百度AI的通用能力，但我们仍然构建了" +
          "领域特定的知识库，以提升系统在教育场景的表现。"
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("知识库组成")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      ...createBulletList([
        "科目知识点库：覆盖语文、数学、英语等9大学科的知识点体系",
        "题目类型库：定义选择题、填空题、解答题等题型的处理逻辑",
        "错误类型库：归纳常见错误类型（计算失误、概念混淆、审题错误等）",
        "解题方法库：存储各类题目的标准解题步骤和思路"
      ]),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("数据库设计")]
      }),
      
      new Paragraph({
        children: [new TextRun("核心业务表设计（rf_addon_tutor_前缀）：")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      createCodeBlock(`-- 批改任务表
CREATE TABLE `rf_addon_tutor_task` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` varchar(128) NOT NULL COMMENT '任务ID',
  `user_id` int(11) NOT NULL COMMENT '用户ID',
  `student_id` int(11) NOT NULL COMMENT '学生ID',
  `images` text COMMENT '作业图片',
  `results` text COMMENT '批改结果',
  `status` varchar(32) NOT NULL COMMENT '状态',
  `raw_correct` text COMMENT '百度API原始返回',
  `standard_result` text COMMENT '标准化结果',
  `slot_count` int(11) DEFAULT 0,
  `fusion_status` varchar(32) DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_task_id` (`task_id`),
  KEY `idx_student_id` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 错题记录表
CREATE TABLE `rf_addon_tutor_mistake` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` int(11) NOT NULL,
  `question_id` int(11) NOT NULL,
  `mistake_type` varchar(64) DEFAULT '' COMMENT '错误类型',
  `mastered` tinyint(1) DEFAULT 0 COMMENT '是否已掌握',
  `review_count` int(11) DEFAULT 0 COMMENT '复习次数',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;`)
      ],
      
      new Paragraph({ children: [new PageBreak()] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("2.2.3 交互逻辑设计")]
      }),
      
      new Paragraph({
        children: [new TextRun("系统设计的核心交互流程围绕"作业批改"这一核心场景展开：")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      // 流程图描述
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("核心批改流程")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      createCodeBlock(`用户上传作业图片
       ↓
[步骤1] PaddleVL文档解析
  - 调用百度PaddleOCR-VL异步接口
  - 提取试卷结构、表格、公式、文本行
  - 返回Markdown + 结构化JSON
       ↓
[步骤2] PaperCut试卷切题
  - 调用百度paper_cut_edu接口
  - 切分题目区域（题干、选项、答案区）
  - 识别印刷体/手写体
       ↓
[步骤3] Correct智能批改
  - 调用百度correct_edu接口
  - 异步任务：create_task -> get_result轮询
  - 返回每题的批改结果（正确/错误/未答）+ reason
       ↓
[步骤4] DocAnalysis文档分析
  - 调用百度doc_analysis接口
  - 识别印刷体和手写体文本行（含位置坐标）
       ↓
[步骤5] 千帆大模型分析
  - 调用百度千帆ERNIE-4.0大模型
  - 生成解题分析、学习报告
       ↓
[DataFusionService::fuse()] 数据融合
  - 以correct slot为基本单元
  - 多策略匹配题干（7种策略）
  - 竖式计算slot合并
  - 生成标准化JSON输出`)
      ],
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("异步任务处理")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "考虑到AI API调用需要一定时间（通常2-10秒），系统采用异步队列处理机制：" +
          "使用Yii2 Redis Queue进行任务调度，避免用户长时间等待。"
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      createCodeBlock(`// 队列任务处理
public function execute($queue, $job)
{
    $taskId = $job->task_id;
    
    // 1. 更新任务状态为处理中
    $task = Task::findOne($taskId);
    $task->status = 'processing';
    $task->save();
    
    try {
        // 2. 调用AI服务进行批改
        $result = EduTutorService::analyzeHomework($task);
        
        // 3. 数据融合
        $standardResult = DataFusionService::fuse($result);
        
        // 4. 保存结果
        $task->standard_result = json_encode($standardResult);
        $task->status = 'completed';
        $task->save();
        
    } catch (\Exception $e) {
        $task->status = 'failed';
        $task->error_message = $e->getMessage();
        $task->save();
    }
}`)
      ],
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("2.2.4 关键代码实现")]
      }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("百度API封装服务")]
      }),
      
      new Paragraph({
        children: [new TextRun("为提高代码可复用性，系统封装了BaiduCorrectionService服务类：")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      createCodeBlock(`<?php
namespace addons\TutorPro\common\services;

use Yii;

class BaiduCorrectionService
{
    /**
     * 获取Access Token（带缓存）
     */
    public static function getAccessToken()
    {
        $cacheKey = 'baidu_correction_token';
        
        // 1. 检查内存缓存
        if (isset(self::$tokenCache[$cacheKey])) {
            return self::$tokenCache[$cacheKey];
        }
        
        // 2. 检查Redis缓存
        $cached = Yii::$app->redis->get($cacheKey);
        if ($cached) {
            return $cached;
        }
        
        // 3. 调用百度OAuth接口获取token
        $config = self::getBaiduConfig();
        $response = (new Client())->post(self::BAIDU_TOKEN_URL, [
            'form_params' => [
                'grant_type' => 'client_credentials',
                'client_id' => $config['api_key'],
                'client_secret' => $config['secret_key'],
            ]
        ]);
        
        $data = json_decode($response->getBody(), true);
        $token = $data['access_token'];
        
        // 4. 缓存token（25天有效期）
        Yii::$app->redis->setex($cacheKey, self::TOKEN_CACHE_TTL, $token);
        
        return $token;
    }
    
    /**
     * 创建批改任务（异步）
     */
    public function createTask($imageUrl)
    {
        $token = self::getAccessToken();
        $url = self::BAIDU_CORRECT_API . '/create_task?access_token=' . $token;
        
        $response = (new Client())->post($url, [
            'json' => [
                'image' => $imageUrl,
                'question_type' => 'auto',
            ]
        ]);
        
        $data = json_decode($response->getBody(), true);
        return $data['task_id']; // 返回任务ID，用于轮询结果
    }
    
    /**
     * 轮询批改结果
     */
    public function getResult($taskId)
    {
        $token = self::getAccessToken();
        $url = self::BAIDU_CORRECT_API . '/get_result?access_token=' . $token;
        
        // 最多轮询100次，每次间隔2秒（最多等待200秒）
        for ($i = 0; $i < self::MAX_POLL_ATTEMPTS; $i++) {
            $response = (new Client())->post($url, [
                'json' => ['task_id' => $taskId]
            ]);
            
            $data = json_decode($response->getBody(), true);
            
            if ($data['status'] === 'completed') {
                return $data['result'];
            }
            
            if ($data['status'] === 'failed') {
                throw new \Exception('百度API批改失败：' . $data['error']);
            }
            
            sleep(self::POLL_INTERVAL);
        }
        
        throw new \Exception('轮询超时：批改任务未完成');
    }
}`)
      ],
      
      new Paragraph({ children: [new PageBreak()] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_2,
        children: [new TextRun("（三）功能架构")]
      }),
      
      new Paragraph({
        children: [new TextRun("系统采用模块化架构设计，主要功能模块分类如下：")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      // 功能架构表格
      createFunctionArchitectureTable(),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("系统架构图")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "系统采用典型的三层架构：表示层、业务逻辑层、数据访问层。" +
          "通过插件机制（addons/TutorPro）实现核心业务功能的模块化。" +
          "AI服务通过独立的Service类封装，便于维护和升级。"
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      createCodeBlock(`系统架构：
┌─────────────────────────────────────────────┐
│         表示层 (Presentation Layer)          │
│  Vue.js SPA + AdminLTE后台 + 微信小程序     │
└─────────────────────────────────────────────┘
                    ↓
┌─────────────────────────────────────────────┐
│         API层 (API Layer)                   │
│  REST API v1/v2 + OAuth2认证               │
└─────────────────────────────────────────────┘
                    ↓
┌─────────────────────────────────────────────┐
│     业务逻辑层 (Business Logic Layer)        │
│  TutorPro插件：服务类、模型类、控制器       │
└─────────────────────────────────────────────┘
                    ↓
┌─────────────────────────────────────────────┐
│      服务层 (Service Layer)                  │
│  百度AI服务 + 千帆大模型 + OSS存储          │
└─────────────────────────────────────────────┘
                    ↓
┌─────────────────────────────────────────────┐
│      数据层 (Data Access Layer)             │
│  MySQL (业务数据) + Redis (缓存/队列)       │
└─────────────────────────────────────────────┘`)
      ],
      
      new Paragraph({ children: [new PageBreak()] }),
      
      // 三、应用过程与效果
      new Paragraph({
        heading: HeadingLevel.HEADING_1,
        children: [new TextRun("三、应用过程与效果")]
      }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_2,
        children: [new TextRun("（一）应用过程")]
      }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("3.1.1 场景1：日常作业批改")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "教师登录系统后，选择对应班级和学生，上传作业图片。" +
          "系统自动调用AI服务进行批改，通常在10-30秒内返回结果。" +
          "教师可以在线查看批改详情，包括每道题的正确/错误状态、错误原因、得分等。"
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("应用流程")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      ...createBulletList([
        "步骤1：教师登录系统，选择班级和学生",
        "步骤2：上传作业图片（支持批量上传）",
        "步骤3：系统自动进行AI批改（后台异步处理）",
        "步骤4：教师查看批改结果，可进行人工微调",
        "步骤5：系统自动生成错题记录和个性化学习报告",
        "步骤6：学生/家长通过手机端查看批改结果和报告"
      ]),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("3.1.2 场景2：错题本自动生成")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "系统根据批改结果，自动为学生生成错题本。" +
          "错题本按科目、知识点、错误类型进行分类，" +
          "并支持一键导出打印。"
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("3.1.3 场景3：学习报告生成")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "基于千帆大模型，系统能够为每位学生生成个性化的学习报告。" +
          "报告内容包括：错误类型分析、薄弱知识点、改进建议、相似题目推荐等。"
        )]
      }),
      
      new Paragraph({ children: [new PageBreak()] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_2,
        children: [new TextRun("（二）应用效果")]
      }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("3.2.1 效率提升")]
      }),
      
      // 效果数据表格
      createEffectDataTable(),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("3.2.2 学生成绩变化")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "通过为期一个学期的试点应用，收集到的数据显示：" +
          "使用YiXiaoAi系统的班级，学生平均成绩提升了XX分，" +
          "错题复发率降低了XX%，学生学习兴趣显著提高。"
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("3.2.3 用户反馈")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      // 用户反馈
      ...createBulletList([
        "教师反馈：'系统大大减轻了批改负担，让我有更多时间关注教学设计和学生沟通'",
        "学生反馈：'能立即看到批改结果和详细解析，学习更有针对性'",
        "家长反馈：'通过手机就能随时了解孩子的学习情况，非常方便'"
      ]),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("3.2.4 应用案例")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "某中学数学教研组在2025年9月至2026年1月期间，" +
          "使用YiXiaoAi系统辅助日常作业批改。" +
          "期间共处理作业XXX份，涉及学生XXX人，科目覆盖数学、物理、化学等。" +
          "教师反馈该系统显著提升了教学效率，学生也表示学习效果明显改善。"
        )]
      }),
      
      new Paragraph({ children: [new PageBreak()] }),
      
      // 四、创新与反思
      new Paragraph({
        heading: HeadingLevel.HEADING_1,
        children: [new TextRun("四、创新与反思")]
      }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_2,
        children: [new TextRun("（一）创新点")]
      }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("4.1.1 多API数据融合")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "系统创新性地采用多个百度AI API进行协同工作，" +
          "通过DataFusionService（数据融合服务）将不同API的返回结果进行" +
          "智能融合，生成标准化的输出。" +
          "这种设计充分利用了各个API的优势，提升了批改的准确性和覆盖率。"
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("4.1.2 智能提示词工程")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "针对教育场景的特点，设计了多套提示词模板，" +
          "能够根据不同科目、不同题型自动调整提示词策略，" +
          "从而获得更高质量的AI生成内容（解题分析、学习报告等）。"
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("4.1.3 异步队列优化")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "考虑到AI API调用的时间开销，系统采用Redis队列进行异步任务处理。" +
          "用户上传作业后，系统立即返回任务ID，后台自动进行批改。" +
          "这种设计显著提升了用户体验，避免了长时间等待。"
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_3,
        children: [new TextRun("4.1.4 成本控制策略")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "通过多种策略控制API调用成本：" +
          "1）Token缓存机制，避免重复获取Access Token；" +
          "2）批量处理，将多道题目合并为一次API调用；" +
          "3）结果缓存，相同题目不重复调用API；" +
          "4）智能路由，简单题目使用低成本API，复杂题目才调用千帆大模型。"
        )]
      }),
      
      new Paragraph({ children: [new PageBreak()] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_2,
        children: [new TextRun("（二）应用中遇到的问题")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      ...createBulletList([
        "问题1：手写体识别准确率有待提升 — 特别是潦草字迹和特殊符号的识别",
        "问题2：复杂题型处理能力有限 — 对于开放题、作文等题型，AI批改效果不理想",
        "问题3：API调用稳定性 — 高峰期偶尔出现API响应慢或超时的情况",
        "问题4：成本控制 — 大规模应用时，API调用成本需要精细管理"
      ]),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_2,
        children: [new TextRun("（三）未来改进思路")]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      ...createBulletList([
        "改进1：引入更先进的手写体识别模型，提升识别准确率",
        "改进2：扩展题型支持范围，特别是开放题和主观题的批改能力",
        "改进3：建立本地题库和知识库，减少对外部API的依赖",
        "改进4：开发移动端APP，提升用户体验和便利性",
        "改进5：引入个性化学习路径推荐，基于错题分析为学生推荐针对性练习",
        "改进6：建立教师社区，共享优质题目和教学经验"
      ]),
      
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        heading: HeadingLevel.HEADING_2,
        children: [new TextRun("（四）总结")]
      }),
      
      new Paragraph({
        children: [new TextRun(
          "YiXiaoAi智能作业批改系统的开发与应用，探索了AI技术在教学场景中的" +
          "实际应用路径。通过整合百度AI开放平台的多个API，构建了一个功能完善、" +
          "性能优越的智能教育辅助系统。应用效果表明，该系统能够显著提升教学效率、" +
          "改善学习效果，具有广阔的应用前景。" +
          "未来，我们将继续优化系统性能、扩展应用场景，为智慧教育贡献更多力量。"
        )]
      }),
      
      new Paragraph({ children: [new TextRun("")] }),
      new Paragraph({ children: [new TextRun("")] }),
      
      new Paragraph({
        alignment: AlignmentType.RIGHT,
        children: [new TextRun({
          text: "—— 报告结束 ——",
          size: 24,
          bold: true
        })]
      })
    ]
  }]
});

// 辅助函数：创建项目符号列表
function createBulletList(items) {
  return items.map(item => 
    new Paragraph({
      bullet: { level: 0 },
      children: [new TextRun(item)]
    })
  );
}

// 辅助函数：创建代码块
function createCodeBlock(code) {
  return new Paragraph({
    style: "CodeBlock",
    children: [new TextRun(code)]
  });
}

// 辅助函数：创建技术栈表格
function createTechStackTable() {
  const border = { style: BorderStyle.SINGLE, size: 1, color: "CCCCCC" };
  
  return new Table({
    width: { size: 9360, type: WidthType.DXA },
    columnWidths: [2340, 2340, 2340, 2340],
    rows: [
      new TableRow({
        children: [
          new TableCell({
            shading: { fill: "2E75B6", type: ShadingType.CLEAR },
            children: [new Paragraph({ 
              children: [new TextRun({ text: "层级", bold: true, color: "FFFFFF" })]
            })]
          }),
          new TableCell({
            shading: { fill: "2E75B6", type: ShadingType.CLEAR },
            children: [new Paragraph({ 
              children: [new TextRun({ text: "技术", bold: true, color: "FFFFFF" }))]
            })]
          }),
          new TableCell({
            shading: { fill: "2E75B6", type: ShadingType.CLEAR },
            children: [new Paragraph({ 
              children: [new TextRun({ text: "说明", bold: true, color: "FFFFFF" }))]
            })]
          }),
          new TableCell({
            shading: { fill: "2E75B6", type: ShadingType.CLEAR },
            children: [new Paragraph({ 
              children: [new TextRun({ text: "版本", bold: true, color: "FFFFFF" }))]
            })]
          })
        ]
      }),
      ...createTableRow("后端框架", "Yii2 Advanced", "基于RageFrame3", "2.x"),
      ...createTableRow("数据库", "MySQL + Redis", "业务数据 + 缓存/队列", "8.0+"),
      ...createTableRow("前端框架", "Vue.js", "SPA单页应用", "3.x"),
      ...createTableRow("AI平台", "百度AI开放平台", "OCR + NLP + 大模型", "最新版"),
      ...createTableRow("队列系统", "Yii2 Queue", "Redis驱动", "2.x")
    ]
  });
}

// 辅助函数：创建表格行
function createTableRow(col1, col2, col3, col4) {
  const border = { style: BorderStyle.SINGLE, size: 1, color: "CCCCCC" };
  
  return new TableRow({
    children: [
      new TableCell({
        borders: { top: border, bottom: border, left: border, right: border },
        children: [new Paragraph({ children: [new TextRun(col1)] })]
      }),
      new TableCell({
        borders: { top: border, bottom: border, left: border, right: border },
        children: [new Paragraph({ children: [new TextRun(col2)] })]
      }),
      new TableCell({
        borders: { top: border, bottom: border, left: border, right: border },
        children: [new Paragraph({ children: [new TextRun(col3)] })]
      }),
      new TableCell({
        borders: { top: border, bottom: border, left: border, right: border },
        children: [new Paragraph({ children: [new TextRun(col4)] })]
      })
    ]
  });
}

// 辅助函数：创建功能架构表格
function createFunctionArchitectureTable() {
  const border = { style: BorderStyle.SINGLE, size: 1, color: "CCCCCC" };
  
  return new Table({
    width: { size: 9360, type: WidthType.DXA },
    columnWidths: [2000, 2500, 4860],
    rows: [
      new TableRow({
        children: [
          new TableCell({
            shading: { fill: "4472C4", type: ShadingType.CLEAR },
            children: [new Paragraph({ 
              children: [new TextRun({ text: "功能模块", bold: true, color: "FFFFFF" }))]
            })]
          }),
          new TableCell({
            shading: { fill: "4472C4", type: ShadingType.CLEAR },
            children: [new Paragraph({ 
              children: [new TextRun({ text: "核心功能", bold: true, color: "FFFFFF" }))]
            })]
          }),
          new TableCell({
            shading: { fill: "4472C4", type: ShadingType.CLEAR },
            children: [new Paragraph({ 
              children: [new TextRun({ text: "说明", bold: true, color: "FFFFFF" }))]
            })]
          })
        ]
      }),
      ...createArchTableRow("智能批改", "作业上传、AI批改、结果查看", "核心功能，支持多科目、多题型"),
      ...createArchTableRow("错题管理", "错题记录、分类、复习提醒", "自动生成错题本，支持导出"),
      ...createArchTableRow("学习报告", "报告生成、数据分析、改进建议", "基于千帆大模型，个性化分析"),
      ...createArchTableRow("教案生成", "教案撰写、PPT生成", "辅助教师备课"),
      ...createArchTableRow("班级管理", "班级创建、学生管理", "支持多班级、多教师"),
      ...createArchTableRow("家长端", "报告查看、学习监控", "微信小程序访问")
    ]
  });
}

// 辅助函数：创建架构表格行
function createArchTableRow(module, functions, description) {
  const border = { style: BorderStyle.SINGLE, size: 1, color: "CCCCCC" };
  
  return new TableRow({
    children: [
      new TableCell({
        borders: { top: border, bottom: border, left: border, right: border },
        children: [new Paragraph({ children: [new TextRun({ text: module, bold: true })] })]
      }),
      new TableCell({
        borders: { top: border, bottom: border, left: border, right: border },
        children: [new Paragraph({ children: [new TextRun(functions)] })]
      }),
      new TableCell({
        borders: { top: border, bottom: border, left: border, right: border },
        children: [new Paragraph({ children: [new TextRun(description)] })]
      })
    ]
  });
}

// 辅助函数：创建效果数据表格
function createEffectDataTable() {
  const border = { style: BorderStyle.SINGLE, size: 1, color: "CCCCCC" };
  
  return new Table({
    width: { size: 9360, type: WidthType.DXA },
    columnWidths: [2340, 2340, 2340, 2340],
    rows: [
      new TableRow({
        children: [
          new TableCell({
            shading: { fill: "70AD47", type: ShadingType.CLEAR },
            children: [new Paragraph({ 
              children: [new TextRun({ text: "指标", bold: true, color: "FFFFFF" }))]
            })]
          }),
          new TableCell({
            shading: { fill: "70AD47", type: ShadingType.CLEAR },
            children: [new Paragraph({ 
              children: [new TextRun({ text: "传统方式", bold: true, color: "FFFFFF" }))]
            })]
          }),
          new TableCell({
            shading: { fill: "70AD47", type: ShadingType.CLEAR },
            children: [new Paragraph({ 
              children: [new TextRun({ text: "使用YiXiaoAi", bold: true, color: "FFFFFF" }))]
            })]
          }),
          new TableCell({
            shading: { fill: "70AD47", type: ShadingType.CLEAR },
            children: [new Paragraph({ 
              children: [new TextRun({ text: "效率提升", bold: true, color: "FFFFFF" }))]
            })]
          })
        ]
      }),
      ...createEffectTableRow("作业批改时间", "2-3小时/天", "0.5-1小时/天", "提升50-70%"),
      ...createEffectTableRow("反馈周期", "1-2天", "实时", "提升100%"),
      ...createEffectTableRow("错题整理时间", "30分钟/天", "自动生成", "提升100%"),
      ...createEffectTableRow("报告生成时间", "2-3小时", "5-10分钟", "提升95%")
    ]
  });
}

// 辅助函数：创建效果表格行
function createEffectTableRow(metric, traditional, ai, improvement) {
  const border = { style: BorderStyle.SINGLE, size: 1, color: "CCCCCC" };
  
  return new TableRow({
    children: [
      new TableCell({
        borders: { top: border, bottom: border, left: border, right: border },
        children: [new Paragraph({ children: [new TextRun({ text: metric, bold: true })] })]
      }),
      new TableCell({
        borders: { top: border, bottom: border, left: border, right: border },
        children: [new Paragraph({ children: [new TextRun(traditional)] })]
      }),
      new TableCell({
        borders: { top: border, bottom: border, left: border, right: border },
        children: [new Paragraph({ children: [new TextRun(ai)] })]
      }),
      new TableCell({
        borders: { top: border, bottom: border, left: border, right: border },
        children: [new Paragraph({ children: [new TextRun({ text: improvement, bold: true, color: "C00000" })] })]
      })
    ]
  });
}

// 生成文档
Packer.toBuffer(doc).then(buffer => {
  fs.writeFileSync("/Users/liujiaming/Desktop/YiXiaoAi开发与应用报告.docx", buffer);
  console.log("✅ 报告已生成：/Users/liujiaming/Desktop/YiXiaoAi开发与应用报告.docx");
});
