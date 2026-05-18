<?php

namespace addons\TutorPro\common\services;

use Yii;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use addons\TutorPro\common\models\Config;

/**
 * 百度千帆大模型服务
 * 
 * 使用永久 API Key（Bearer Token 格式）直接调用
 * API Key 格式：bce-v3/ALTAK-xxx/xxx
 * API: https://qianfan.baidubce.com/v2/chat/completions
 */
class QianfanService
{
    /**
     * 千帆 Chat Completions 接口
     */
    const CHAT_URL = 'https://qianfan.baidubce.com/v2/chat/completions';

    /**
     * 默认模型 - 使用支持的模型
     */
    const DEFAULT_MODEL = 'ernie-4.0-8k-latest';

    /**
     * 永久 API Key（Bearer Token）
     * 从数据库配置读取，不再硬编码
     */
    protected $apiKey = null;

    /**
     * HTTP 客户端
     * @var Client
     */
    protected $client;

    public function __construct()
    {
        // 尝试从数据库读取配置
        try {
            $dbConfig = Config::getAllValues();
            if (!empty($dbConfig['qianfan_api_key'])) {
                $this->apiKey = $dbConfig['qianfan_api_key'];
            }
        } catch (\Exception $e) {
            // 使用默认值
        }

        $this->client = new Client([
            'timeout'  => 120,
            'verify'   => false,
            // 使用 HTTP 1.0 避免某些服务器问题
            'version' => '1.0',
        ]);
    }

    // ============================================================
    // 公共接口
    // ============================================================

    /**
     * 发送对话请求
     */
    public function chat(array $messages, string $model = self::DEFAULT_MODEL, float $temperature = 0.7): string
    {
        $payload = [
            'model'          => $model,
            'messages'       => $messages,
            'temperature'    => $temperature,
            'top_p'          => 0.8,
            'penalty_score'  => 1.0,
            'stop'           => [],
            'use_audio'      => false,
            'compression'    => false,
        ];

        try {
            // 使用原生 curl 发送请求（避免 Guzzle 可能的问题）
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, self::CHAT_URL);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ]);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 120);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($error) {
                throw new \Exception('cURL 错误: ' . $error);
            }

            $data = json_decode($response, true);

            if (isset($data['error'])) {
                $errMsg = $data['error']['message'] ?? json_encode($data['error']);
                throw new \Exception('千帆 API 返回错误: ' . $errMsg);
            }

            $content = $data['choices'][0]['message']['content'] ?? '';
            if ($content === '') {
                throw new \Exception('千帆 API 返回内容为空');
            }

            return $content;

        } catch (\Exception $e) {
            Yii::error('千帆请求错误: ' . $e->getMessage(), __METHOD__);
            throw new \Exception('请求千帆大模型失败: ' . $e->getMessage());
        }
    }

    /**
     * 为错题生成类似题目
     * 默认生成5道题
     */
    public function generateSimilarQuestions(array $mistake, int $count = 5): array
    {
        $count = max(1, min(10, $count)); // 最多10道

        $subjectMap = [
            'chinese'   => '语文', 'math'      => '数学', 'english'   => '英语',
            'physics'   => '物理', 'chemistry' => '化学', 'biology'   => '生物',
            'history'   => '历史', 'geography' => '地理', 'politics'  => '政治',
        ];
        $subjectName  = $subjectMap[$mistake['subject'] ?? ''] ?? ($mistake['subject'] ?? '');
        $gradeLevel   = $mistake['grade_level'] ?? '初中';
        $questionText = $mistake['question_content'] ?? '';
        $correctAnswer = $mistake['correct_answer'] ?? '';
        $reason       = $mistake['reason'] ?? '';

        $systemPrompt = <<<PROMPT
你是一名资深{$subjectName}老师，专门为学生生成练习题。
请根据学生的错题，生成{$count}道与原题类型相似但题目不同的练习题，帮助学生巩固该知识点。

要求：
1. 题目与原题考查相同的知识点
2. 题目表述清晰，难度适当（{$gradeLevel}水平）
3. 每道题必须提供参考答案和简要解析
4. 输出格式必须是合法 JSON 数组，示例如下：
[
  {
    "question": "题目内容",
    "answer": "参考答案",
    "analysis": "解题思路或解析"
  }
]
PROMPT;

        $userPrompt = "原题信息：
- 科目：{$subjectName}
- 题目：{$questionText}
- 正确答案：{$correctAnswer}
- 错误原因分析：{$reason}

请生成{$count}道类似练习题。";

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt],
        ];

        try {
            $response = $this->chat($messages);
            
            // 提取 JSON
            $response = trim($response);
            if (preg_match('/\[.*\]/s', $response, $matches)) {
                $questions = json_decode($matches[0], true);
                if (is_array($questions) && count($questions) > 0) {
                    return $questions;
                }
            }
            
            throw new \Exception('无法解析生成的题目');

        } catch (\Exception $e) {
            Yii::error('生成类似题目失败: ' . $e->getMessage(), __METHOD__);
            throw $e;
        }
    }

    /**
     * 生成教案
     */
    public function generateLessonPlan(string $topic, string $subject, string $gradeLevel = '', int $duration = 45, string $extraText = ''): array
    {
        $subjectMap = [
            'chinese'   => '语文', 'math'      => '数学', 'english'  => '英语',
            'physics'   => '物理', 'chemistry' => '化学', 'biology'  => '生物',
            'history'   => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;

        $systemPrompt = <<<PROMPT
你是一名资深{$subjectName}教师，精通{$gradeLevel}阶段教学设计。
请根据用户提供的课题信息，生成一份完整教案。
要求：
1. 内容符合{$gradeLevel}学生认知水平
2. 教学步骤清晰、可操作
3. 如用户提供了参考素材，请充分参考其中内容

输出必须是合法 JSON（不要有多余说明），格式如下：
{
  "title": "教案标题",
  "subject": "{$subjectName}",
  "gradeLevel": "{$gradeLevel}",
  "duration": 1,
  "objectives": ["目标1", "目标2", "目标3"],
  "contents": [
    {"title": "环节名称", "description": "活动描述"},
    {"title": "环节名称", "description": "活动描述"}
  ],
  "exercises": ["练习1", "练习2"],
  "homework": ["作业1", "作业2"]
}
PROMPT;

        $userPrompt = "请生成{$subjectName}（{$gradeLevel}）教案：\n课题：{$topic}";

        if (!empty($extraText)) {
            $userPrompt .= "\n\n--- 参考素材 ---\n" . mb_substr($extraText, 0, 2000);
        }

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user',   'content' => $userPrompt],
        ];

        try {
            $response = $this->chat($messages);

            // 提取 JSON
            if (preg_match('/\{.*\}/s', $response, $matches)) {
                $plan = json_decode($matches[0], true);
                if (is_array($plan)) {
                    // 确保格式统一，补全缺少字段
                    return array_merge([
                        'title'      => "{$subjectName}-{$topic} 教案",
                        'subject'    => $subjectName,
                        'gradeLevel' => $gradeLevel,
                        'duration'   => 1,
                        'objectives' => [],
                        'contents'   => [],
                        'exercises'  => [],
                        'homework'   => [],
                        'ai_generated' => true,
                    ], $plan);
                }
            }

            throw new \Exception('无法解析生成的教案');

        } catch (\Exception $e) {
            Yii::error('生成教案失败: ' . $e->getMessage(), __METHOD__);
            throw $e;
        }
    }

    /**
     * 生成解题思路/答案解析
     * 当用户对原解题思路不清晰时，调用此方法获取更详细的解析
     */
    public function generateSolution(array $mistake): string
    {
        $subjectMap = [
            'chinese'   => '语文', 'math'      => '数学', 'english'   => '英语',
            'physics'   => '物理', 'chemistry' => '化学', 'biology'   => '生物',
            'history'   => '历史', 'geography' => '地理', 'politics'  => '政治',
        ];
        $subjectName  = $subjectMap[$mistake['subject'] ?? ''] ?? ($mistake['subject'] ?? '');
        $gradeLevel   = $mistake['grade_level'] ?? '初中';
        $questionText = $mistake['question_content'] ?? '';
        $correctAnswer = $mistake['correct_answer'] ?? '';
        $reason       = $mistake['reason'] ?? '';
        $studentAnswer = $mistake['student_answer'] ?? '';

        $systemPrompt = <<<PROMPT
你是一名资深的{$subjectName}老师，擅长为学生讲解解题思路。
请根据学生做错的题目，提供详细的解题思路和答案解析。
讲解要清晰易懂，适合{$gradeLevel}学生理解。
PROMPT;

        $userPrompt = "请分析以下错题并给出详细的解题思路：

题目信息：
- 科目：{$subjectName}
- 年级：{$gradeLevel}
- 题目：{$questionText}
- 学生答案：{$studentAnswer}
- 正确答案：{$correctAnswer}
- 原解析/错误原因：{$reason}

请提供：
1. 详细的解题步骤
2. 涉及的知识点
3. 解题技巧和注意事项
4. 如何避免类似错误";

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt],
        ];

        try {
            return $this->chat($messages, self::DEFAULT_MODEL, 0.7);

        } catch (\Exception $e) {
            Yii::error('生成解题思路失败: ' . $e->getMessage(), __METHOD__);
            throw $e;
        }
    }

    /**
     * 生成学习报告分析
     * 根据学生的错题数据，生成错误类型总结和改进步伐
     */
    public function generateReportAnalysis(array $mistakesData, array $studentInfo = []): array
    {
        $subjectMap = [
            'chinese'   => '语文', 'math'      => '数学', 'english'   => '英语',
            'physics'   => '物理', 'chemistry' => '化学', 'biology'   => '生物',
            'history'   => '历史', 'geography' => '地理', 'politics'  => '政治',
        ];

        $studentName = $studentInfo['name'] ?? '学生';
        $gradeLevel = $studentInfo['grade_level'] ?? '初中';

        // 构建错题数据摘要
        $mistakesSummary = [];
        foreach ($mistakesData as $m) {
            $subjectName = $subjectMap[$m['subject'] ?? ''] ?? ($m['subject'] ?? '未知');
            $mistakesSummary[] = [
                'subject' => $subjectName,
                'question' => mb_substr($m['question_content'] ?? '', 0, 100),
                'correct_answer' => $m['correct_answer'] ?? '',
                'student_answer' => $m['student_answer'] ?? '',
                'reason' => mb_substr($m['reason'] ?? '', 0, 100),
                'mistake_count' => $m['mistake_count'] ?? 1,
            ];
        }

        $mistakeCount = count($mistakesData);

        $systemPrompt = <<<PROMPT
你是一名教育数据分析专家，擅长分析学生的学习数据并提供改进建议。
请根据学生提交的错题数据，分析错误类型并给出改进方向。
分析要具体、实用，帮助学生和老师了解学习情况。
PROMPT;

        $userPrompt = "请分析以下学生的学习数据：

学生信息：
- 姓名：{$studentName}
- 年级：{$gradeLevel}
- 错题数量：{$mistakeCount} 道

错题详情：
" . json_encode($mistakesSummary, JSON_UNESCAPED_UNICODE) . "

请输出JSON格式的分析结果，格式如下：
{
  \"error_types\": [
    {
      \"type\": \"错误类型名称，如：计算失误、概念混淆等\",
      \"count\": 错误数量,
      \"percentage\": 占比百分比,
      \"examples\": [\"具体例子1\", \"具体例子2\"],
      \"suggestions\": \"针对这类错误的改进建议\"
    }
  ],
  \"weak_subjects\": [
    {
      \"subject\": \"科目名称\",
      \"total_errors\": 错误数量,
      \"main_problems\": \"主要问题描述\",
      \"improvement_priority\": \"高/中/低\"
    }
  ],
  \"summary\": \"整体学习情况总结（100字以内）\",
  \"improvement_suggestions\": [
    \"改进建议1\",
    \"改进建议2\",
    \"改进建议3\"
  ]
}";

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $userPrompt],
        ];

        try {
            $response = $this->chat($messages, self::DEFAULT_MODEL, 0.5);

            // 提取 JSON
            $response = trim($response);
            if (preg_match('/\{.*\}/s', $response, $matches)) {
                $analysis = json_decode($matches[0], true);
                if (is_array($analysis)) {
                    return $analysis;
                }
            }

            throw new \Exception('无法解析生成的报告分析');

        } catch (\Exception $e) {
            Yii::error('生成报告分析失败: ' . $e->getMessage(), __METHOD__);
            throw $e;
        }
    }

    /**
     * 生成学习报告（简版，返回文本）
     * 根据学生的错题统计数据和典型错题，生成学习分析报告
     */
    public function generateStudyReport(string $prompt): string
    {
        $systemPrompt = <<<PROMPT
你是一名资深教育专家，擅长分析学生的学习数据并提供个性化改进建议。
请根据学生提交的学习数据，生成一份结构清晰、内容实用的学习分析报告。
报告应该包括：错误类型分析、薄弱知识点、改进建议和练习推荐。
回复要简洁有条理，使用中文。
PROMPT;

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user', 'content' => $prompt],
        ];

        try {
            return $this->chat($messages, self::DEFAULT_MODEL, 0.6);

        } catch (\Exception $e) {
            Yii::error('生成学习报告失败: ' . $e->getMessage(), __METHOD__);
            throw $e;
        }
    }
}
