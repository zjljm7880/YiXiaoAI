<?php

namespace addons\TutorPro\common\services;

use Yii;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use addons\TutorPro\common\models\Config;

/**
 * 阿里云AI服务集成
 */
class AligenieService
{
    /**
     * API配置
     */
    protected $config = [];

    /**
     * HTTP客户端
     */
    protected $client;

    public function __construct()
    {
        // 优先从数据库读取配置，如果没有则使用环境变量
        $dbConfig = [];
        try {
            $dbConfig = Config::getAllValues();
        } catch (\Exception $e) {
            Yii::warning('无法从数据库读取配置: ' . $e->getMessage());
        }
        
        $this->config = [
            'access_key_id' => $dbConfig['access_key_id'] ?? getenv('TUTOR_ALIYUN_ACCESS_KEY_ID') ?: '',
            'access_key_secret' => $dbConfig['access_key_secret'] ?? getenv('TUTOR_ALIYUN_ACCESS_KEY_SECRET') ?: '',
            'region_id' => $dbConfig['region_id'] ?? getenv('TUTOR_ALIYUN_REGION_ID') ?: 'cn-hangzhou',
            'dashscope_api_key' => $dbConfig['dashscope_api_key'] ?? getenv('TUTOR_DASHSCOPE_API_KEY') ?: '',
        ];

        $this->client = new Client([
            'timeout' => 30,
            'verify' => false
        ]);
    }

    /**
     * 批改作业
     *
     * @param string $imageUrl 图片URL或Base64
     * @param string $subject 科目
     * @param int $gradeLevel 年级
     * @return array
     */
    public function correctHomework($imageUrl, $subject = 'math', $gradeLevel = 7)
    {
        try {
            // 记录图片URL格式
            if (strpos($imageUrl, 'data:') === 0) {
                Yii::info('使用 Base64 图片格式，长度: ' . strlen($imageUrl), __METHOD__);
            } else {
                Yii::info('使用 URL 图片格式: ' . substr($imageUrl, 0, 100), __METHOD__);
            }

            // 优先使用拍照解题API（如果有权限）
            $result = $this->callPhotoCorrectionApi($imageUrl, $subject);

            if ($result) {
                return $result;
            }

            // 降级到通用视觉API
            return $this->callVLCorrection($imageUrl, $subject, $gradeLevel);
        } catch (\Exception $e) {
            Yii::error('批改失败: ' . $e->getMessage(), __METHOD__);
            Yii::error('错误详情: ' . $e->getTraceAsString(), __METHOD__);
            return [
                'is_correct' => false,
                'error' => $e->getMessage(),
                'confidence' => 0
            ];
        }
    }

    /**
     * 调用拍照解题API（如果有权限）
     */
    protected function callPhotoCorrectionApi($imageUrl, $subject)
    {
        // 此API需要申请权限，暂时使用通用VL API
        return null;
    }

    /**
     * 调用视觉语言模型进行批改
     */
    protected function callVLCorrection($imageUrl, $subject, $gradeLevel)
    {
        $prompt = $this->buildCorrectionPrompt($subject, $gradeLevel);

        // 确保图片 URL 格式正确
        $imageData = $imageUrl;
        if (strpos($imageUrl, 'data:') !== 0 && !preg_match('/^https?:\/\//', $imageUrl)) {
            // 如果不是 data: URL 也不是 http URL，尝试添加前缀
            $imageData = 'data:image/jpeg;base64,' . $imageUrl;
        }

        $response = $this->callDashScopeAPI([
            'model' => 'qwen-vl-plus',
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        ['type' => 'text', 'text' => $prompt],
                        ['type' => 'image_url', 'image_url' => ['url' => $imageData]]
                    ]
                ]
            ]
        ]);

        return $this->parseCorrectionResult($response, $subject);
    }

    /**
     * 构建批改Prompt
     */
    protected function buildCorrectionPrompt($subject, $gradeLevel)
    {
        $gradeMap = [
            1 => '一年级', 2 => '二年级', 3 => '三年级', 4 => '四年级',
            5 => '五年级', 6 => '六年级', 7 => '初一', 8 => '初二',
            9 => '初三', 10 => '高一', 11 => '高二', 12 => '高三'
        ];
        $grade = $gradeMap[$gradeLevel] ?? '初中';

        $prompts = [
            'math' => "你是一位专业的数学老师。请批改这张{$grade}数学作业图片。\n" .
                "识别每一道题目，判断学生答案是否正确。\n" .
                "对于错题，给出正确答案和解析。\n" .
                "请以JSON格式返回结果：{\"questions\": [{\"student_answer\": \"...\", \"is_correct\": true/false, \"correct_answer\": \"...\", \"solution\": \"...\", \"knowledge_points\": [\"...\"], \"confidence\": 0.95}]}",
            'chinese' => "你是一位专业的语文老师。请批改这张{$grade}语文作业图片。\n" .
                "识别每一道题目，判断学生答案是否正确。\n" .
                "请以JSON格式返回结果。",
            'english' => "You are a professional English teacher. Please grade this {$grade} English homework.\n" .
                "Return results in JSON format."
        ];

        return $prompts[$subject] ?? $prompts['math'];
    }

    /**
     * 解析批改结果
     */
    protected function parseCorrectionResult($response, $subject)
    {
        try {
            $content = $response['choices'][0]['message']['content'] ?? '';

            // 提取JSON
            if (preg_match('/\{[\s\S]*\}/', $content, $matches)) {
                $data = json_decode($matches[0], true);

                if (isset($data['questions']) && is_array($data['questions'])) {
                    return [
                        'is_correct' => $data['questions'][0]['is_correct'] ?? false,
                        'correct_answer' => $data['questions'][0]['correct_answer'] ?? '',
                        'solution' => $data['questions'][0]['solution'] ?? '',
                        'knowledge_points' => $data['questions'][0]['knowledge_points'] ?? [],
                        'confidence' => $data['questions'][0]['confidence'] ?? 0.8,
                        'student_answer' => $data['questions'][0]['student_answer'] ?? ''
                    ];
                }
            }

            return [
                'is_correct' => false,
                'error' => '无法解析结果',
                'confidence' => 0
            ];
        } catch (\Exception $e) {
            return [
                'is_correct' => false,
                'error' => '解析失败: ' . $e->getMessage(),
                'confidence' => 0
            ];
        }
    }

    /**
     * 调用通义千问API
     */
    protected function callDashScopeAPI($params)
    {
        $apiKey = $this->config['dashscope_api_key'];

        if (empty($apiKey)) {
            throw new \Exception('未配置通义千问API Key');
        }

        Yii::info('调用 DashScope API，API Key 长度: ' . strlen($apiKey), __METHOD__);

        try {
            // AI 生成题目需要较长时间，设置更长超时
            $client = new Client(['timeout' => 120, 'verify' => false]);
            $response = $client->post(
                'https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions',
                [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $apiKey,
                        'Content-Type' => 'application/json'
                    ],
                    'json' => $params
                ]
            );

            $body = $response->getBody()->getContents();
            $result = json_decode($body, true);

            // 检查 API 返回错误
            if (isset($result['error'])) {
                $errorMsg = $result['error']['message'] ?? json_encode($result['error']);
                Yii::error('API 返回错误: ' . $errorMsg, __METHOD__);
                throw new \Exception('API错误: ' . $errorMsg);
            }

            return $result;
        } catch (GuzzleException $e) {
            Yii::error('Guzzle 异常: ' . $e->getMessage(), __METHOD__);
            throw $e;
        }
    }

    /**
     * OCR文字识别
     */
    public function recognizeText($imageUrl)
    {
        $prompt = '请识别图片中的所有文字，保持原有格式，以纯文本返回。';

        $response = $this->callDashScopeAPI([
            'model' => 'qwen-vl-ocr',
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        ['type' => 'text', 'text' => $prompt],
                        ['type' => 'image_url', 'image_url' => ['url' => $imageUrl]]
                    ]
                ]
            ]
        ]);

        return $response['choices'][0]['message']['content'] ?? '';
    }

    /**
     * 生成教案
     */
    public function generateLessonPlan($topic, $subject, $gradeLevel, $duration = 1)
    {
        $prompt = "你是一位专业的{$subject}教师。请为{$gradeLevel}学生设计一份关于「{$topic}」的教案。\n" .
            "课时：{$duration}课时\n" .
            "请包含：教学目标、教学重难点、教学过程（导入、新授、练习、小结）、课堂练习、课后作业。\n" .
            "请以JSON格式返回。";

        $response = $this->callDashScopeAPI([
            'model' => 'qwen-plus',
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $prompt
                ]
            ]
        ]);

        return json_decode($response['choices'][0]['message']['content'] ?? '{}', true);
    }

    /**
     * 智能组卷
     */
    public function generateExam($subject, $gradeLevel, $totalQuestions, $difficulty, $chapter = '')
    {
        $difficultyText = [
            1 => '简单',
            2 => '较易',
            3 => '中等',
            4 => '较难',
            5 => '困难'
        ];

        // 科目名映射：英文 -> 中文
        $subjectMap = [
            'math' => '数学',
            'chinese' => '语文',
            'english' => '英语',
            'physics' => '物理',
            'chemistry' => '化学',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;

        // 每次生成使用不同的随机种子，确保结果不重复
        $seed = time() + rand(1000, 9999);

        // 构建知识点描述
        $knowledgeDesc = !empty($chapter) ? "【核心要求】所有题目必须围绕知识点「{$chapter}」展开，不要生成其他知识点的题目。" : "任意知识点";

        $prompt = <<<PROMPT
你是一位专业的{$subjectName}教师。请为{$gradeLevel}学生生成一套试题。
总题数：{$totalQuestions}道
难度：{$difficultyText[$difficulty]}
{$knowledgeDesc}

【重要规则】
1. 每道选择题必须严格包含4个选项（A/B/C/D），缺一不可
2. 每道选择题的选项格式必须为：
   "options": [
     {"id": "A", "label": "A", "content": "选项A内容"},
     {"id": "B", "label": "B", "content": "选项B内容"},
     {"id": "C", "label": "C", "content": "选项C内容"},
     {"id": "D", "label": "D", "content": "选项D内容"}
   ]
3. 选择题的题干和选项必须是纯文本，不要生成任何需要图片的题目
4. 绝对禁止生成以下类型的题目：
   - "下列哪个图形是..."
   - "看图选择..."
   - "观察下图..."
   - 任何涉及图形、图片、图表的题目
5. 每道题目的题干必须清晰完整，不能只有一个问句而没有选项
6. 所有题目必须是全新的，不要重复生成相同的题目
7. 题目内容要多样化，覆盖不同的知识点和场景
8. 选择题的题干应该是一个完整的问题，例如：
   - "下列哪个选项是正确的？"
   - "以下哪个公式是正确的？"
   - "请问哪个答案是正确的？"
   而不是：
   - "下列哪个是除法？"（没有选项）
   - "下列哪个图形是除法？"（需要图片）

请以严格的JSON格式返回，不要包含任何其他文字：
{
  "questions": [
    {
      "type": "choice",
      "text": "题目内容",
      "options": [
        {"id": "A", "label": "A", "content": "选项A内容"},
        {"id": "B", "label": "B", "content": "选项B内容"},
        {"id": "C", "label": "C", "content": "选项C内容"},
        {"id": "D", "label": "D", "content": "选项D内容"}
      ],
      "answer": "A",
      "difficulty": 3
    },
    {
      "type": "fill",
      "text": "填空题内容",
      "answer": "答案",
      "difficulty": 2
    }
  ]
}
PROMPT;

        try {
            $response = $this->callDashScopeAPI([
                'model' => 'qwen-plus',
                'temperature' => 0.8,
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => $prompt
                    ]
                ]
            ]);

            // 记录原始 API 响应（前500字符）
            $rawResponse = json_encode($response, JSON_UNESCAPED_UNICODE);
            Yii::info('AI 原始响应: ' . substr($rawResponse, 0, 1000), __METHOD__);

            // 检查 API 返回是否有有效的 choices
            if (empty($response['choices']) || empty($response['choices'][0]['message']['content'])) {
                Yii::error('AI 生成题目返回空内容: ' . $rawResponse, __METHOD__);
                return [];
            }

            $content = $response['choices'][0]['message']['content'];
            Yii::info('AI 返回内容长度: ' . mb_strlen($content), __METHOD__);
            
            // 尝试从响应中提取 JSON（AI 可能返回 markdown 代码块）
            if (preg_match('/```(?:json)?\s*\n?\s*({.+})\s*\n?\s*```/s', $content, $matches)) {
                $content = $matches[1];
            }
            
            $result = json_decode($content, true);
            
            // 验证返回的结构
            if (json_last_error() !== JSON_ERROR_NONE) {
                Yii::error('AI 返回的 JSON 解析失败: ' . json_last_error_msg() . ' | 原始内容: ' . substr($content, 0, 500), __METHOD__);
                return [];
            }
            
            // 确保返回 questions 数组
            if (!isset($result['questions']) || !is_array($result['questions'])) {
                Yii::error('AI 返回格式错误，缺少 questions 字段: ' . json_encode($result, JSON_UNESCAPED_UNICODE), __METHOD__);
                return [];
            }
            
            Yii::info('AI 生成题目成功，返回 ' . count($result['questions']) . ' 道题', __METHOD__);
            return $result;
        } catch (\Exception $e) {
            Yii::error('AI 生成题目异常: ' . $e->getMessage() . ' | Trace: ' . $e->getTraceAsString(), __METHOD__);
            return [];
        }
    }

}
