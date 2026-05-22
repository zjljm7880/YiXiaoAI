<?php

namespace addons\TutorPro\common\services;

use Yii;
use yii\base\Exception;

/**
 * 百度千帆大模型服务 - 独立服务类
 *
 * 专门封装千帆大模型 API 的调用，使用原生 curl
 * 参考 BaiduCorrectionService 的架构模式
 *
 * @author 佳明
 */
class QianfanServiceV2
{
    /**
     * 千帆 Chat Completions 接口
     */
    const QIANFAN_API_URL = 'https://qianfan.baidubce.com/v2/chat/completions';

    /**
     * 默认模型
     */
    const DEFAULT_MODEL = 'ernie-4.0-8k-latest';

    /**
     * 超时时间（秒）
     */
    const TIMEOUT = 120;

    /**
     * 配置缓存
     */
    private static $configCache = null;

    /**
     * 检查服务是否已配置
     *
     * @return bool
     */
    public static function isConfigured()
    {
        $config = self::getConfig();
        return !empty($config['api_key']);
    }

    /**
     * 获取千帆配置
     *
     * @return array
     */
    public static function getConfig()
    {
        if (self::$configCache !== null) {
            return self::$configCache;
        }

        // 从数据库读取配置
        // 支持两种配置方式：qianfan_api_key（新）或 qianfan_bearer_token（旧兼容）
        $config = Yii::$app->db->createCommand(
            "SELECT `key`, value FROM {{%addon_tutor_config}} WHERE `key` IN ('qianfan_api_key', 'qianfan_bearer_token', 'qianfan_model')"
        )->queryAll();

        $result = [];
        foreach ($config as $item) {
            $result[$item['key']] = $item['value'];
        }

        self::$configCache = [
            'api_key' => $result['qianfan_api_key'] ?? $result['qianfan_bearer_token'] ?? '',
            'model' => $result['qianfan_model'] ?? self::DEFAULT_MODEL,
        ];

        return self::$configCache;
    }

    /**
     * 清除配置缓存
     */
    public static function clearConfigCache()
    {
        self::$configCache = null;
    }

    /**
     * 发送对话请求
     *
     * @param array $messages 消息列表 [[role => 'user', content => '...'], ...]
     * @param string $model 模型名称
     * @param float $temperature 温度参数
     * @param array $extraParams 额外参数
     * @return string 返回内容
     * @throws Exception
     */
    public static function chat(array $messages, string $model = '', float $temperature = 0.7, array $extraParams = [])
    {
        $config = self::getConfig();
        $apiKey = $config['api_key'];
        $model = $model ?: $config['model'] ?: self::DEFAULT_MODEL;

        if (empty($apiKey)) {
            throw new Exception('千帆 API Key 未配置');
        }

        // 构建请求体
        $payload = array_merge([
            'model' => $model,
            'messages' => $messages,
            'temperature' => $temperature,
            'top_p' => 0.8,
            'penalty_score' => 1.0,
            'stop' => [],
            'use_audio' => false,
            'compression' => false,
        ], $extraParams);

        // 发送请求
        $response = self::httpPost(self::QIANFAN_API_URL, $payload, $apiKey);

        // 解析响应
        $data = json_decode($response, true);

        if (isset($data['error'])) {
            $errMsg = $data['error']['message'] ?? json_encode($data['error']);
            throw new Exception('千帆 API 返回错误: ' . $errMsg);
        }

        $content = $data['choices'][0]['message']['content'] ?? '';
        if ($content === '') {
            throw new Exception('千帆 API 返回内容为空');
        }

        return $content;
    }

    /**
     * 分析错题
     *
     * @param array $mistakes 错题列表
     * @param string $subject 科目
     * @param int $gradeLevel 年级
     * @return array
     */
    public static function analyzeMistakes(array $mistakes, string $subject = 'math', int $gradeLevel = 7)
    {
        if (empty($mistakes)) {
            return ['success' => false, 'analysis' => [], 'message' => '没有错题'];
        }

        $subjectMap = [
            'chinese' => '语文', 'math' => '数学', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;
        $gradeName = $gradeLevel <= 6 ? '小学' : ($gradeLevel <= 9 ? '初中' : '高中');

        // 准备错题信息
        $mistakeInfo = [];
        foreach ($mistakes as $idx => $m) {
            $questionText = $m['question'] ?? $m['question_content'] ?? $m['stem'] ?? '';
            $studentAnswer = $m['student_answer'] ?? $m['answer'] ?? '';
            $correctAnswer = $m['correct_answer'] ?? '';

            $mistakeInfo[] = sprintf(
                "第%d题: %s\n学生答案: %s\n正确答案: %s",
                $idx + 1,
                mb_substr($questionText, 0, 200),
                $studentAnswer ?: '未作答',
                $correctAnswer ?: '未知'
            );
        }

        $systemPrompt = "你是一名专业的{$subjectName}老师，负责分析学生的错题并提供解题思路。";
        $userPrompt = "请分析以下{$gradeName}学生的错题，提供解题思路和建议。\n\n错题列表：\n\n" . implode("\n\n---\n\n", $mistakeInfo) . "\n\n请为每道错题提供解题思路，输出JSON数组格式：[{\"question_num\": 1, \"analysis\": \"解题思路...\"}]";

        try {
            $response = self::chat([
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ], 'ernie-4.0-8k-latest', 0.3);

            // 解析 JSON 响应
            $analysis = [];
            if (preg_match('/\[[\s\S]*\]/', $response, $matches)) {
                $analysis = json_decode($matches[0], true) ?: [];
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
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * 批量生成题目的正确答案
     *
     * @param array $questionStems 题干列表 [{num: 1, stem: "..."}, ...]
     * @param string $subject 科目
     * @param int $gradeLevel 年级
     * @return array [{num: 1, correct_answer: "..."}, ...]
     */
    public static function generateCorrectAnswers(array $questionStems, string $subject = 'math', int $gradeLevel = 7): array
    {
        if (empty($questionStems)) {
            return [];
        }

        $subjectMap = [
            'chinese' => '语文', 'math' => '数学', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;
        $gradeName = $gradeLevel <= 6 ? '小学' : ($gradeLevel <= 9 ? '初中' : '高中');

        $questionList = [];
        foreach ($questionStems as $i => $q) {
            $num = $q['num'] ?? ($i + 1);
            $stem = mb_substr($q['stem'] ?? '', 0, 300);
            $questionList[] = "第{$num}题：{$stem}";
        }

        $systemPrompt = "你是一名专业的{$subjectName}老师。根据题目内容给出正确答案。要求：\n"
            . "1. 只返回答案本身，不要解题过程\n"
            . "2. 计算题只写最终数字结果\n"
            . "3. 如果题目信息不完整无法确定答案，correct_answer 设为空字符串\n"
            . "4. 严格返回 JSON 数组格式";

        $userPrompt = "请为以下{$gradeName}{$subjectName}题目给出正确答案：\n\n"
            . implode("\n\n", $questionList)
            . "\n\n请返回 JSON 数组，格式：[{\"num\": 题号, \"correct_answer\": \"答案\"}]";

        try {
            $response = self::chat([
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ], '', 0.2);

            if (preg_match('/\[[\s\S]*\]/', $response, $matches)) {
                $answers = json_decode($matches[0], true) ?: [];
                return $answers;
            }

            return [];
        } catch (\Exception $e) {
            Yii::warning('千帆答案生成失败: ' . $e->getMessage(), 'tutor');
            return [];
        }
    }

    /**
     * 细化教案的某个片段
     */
    public static function refineSection(string $section, string $original, string $requirement, string $subject = 'math', string $gradeLevel = '初中'): string
    {
        $subjectMap = [
            'chinese' => '语文', 'math' => '数学', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;

        $sectionNames = [
            'objectives' => '教学目标', 'contents' => '教学内容',
            'exercises' => '课堂练习', 'homework' => '课后作业',
        ];
        $sectionName = $sectionNames[$section] ?? '教案内容';

        $systemPrompt = "你是一名资深{$subjectName}教师。教师对教案中「{$sectionName}」部分不满意，希望按其要求进行细化。"
            . "请在保留原有要点的基础上，根据教师的补充要求，使内容更加丰富、具体、可操作。"
            . "直接输出细化后的内容，不要加标题或编号前缀，不要解释你的修改。";

        $userPrompt = "【原始内容】\n{$original}\n\n【教师的细化要求】\n{$requirement}\n\n请根据要求细化以上「{$sectionName}」部分的内容。";

        try {
            return trim(self::chat([
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ], '', 0.5));
        } catch (\Exception $e) {
            Yii::warning('教案细化失败: ' . $e->getMessage(), 'tutor');
            return '';
        }
    }

    /**
     * 将教案内容转换为适合PPT展示的简短要点
     */
    public static function generatePptSlides(array $lessonPlan): array
    {
        $slides = [];
        $title = $lessonPlan['title'] ?? '教案';
        $subject = $lessonPlan['subject'] ?? '';
        $gradeLevel = $lessonPlan['gradeLevel'] ?? ($lessonPlan['grade_level'] ?? '');

        $slides[] = ['title' => $title, 'bullets' => [$subject . ' · ' . $gradeLevel]];

        if (!empty($lessonPlan['objectives'])) {
            $slides[] = ['title' => '教学目标', 'bullets' => $lessonPlan['objectives']];
        }
        foreach ($lessonPlan['contents'] ?? [] as $c) {
            $sTitle = is_array($c) ? ($c['title'] ?? '教学内容') : '教学内容';
            $desc = is_array($c) ? ($c['description'] ?? '') : '';
            $bullets = array_filter(array_map('trim', explode("\n", $desc)));
            if (empty($bullets)) $bullets = [$desc];
            $slides[] = ['title' => $sTitle, 'bullets' => array_slice($bullets, 0, 6)];
        }
        if (!empty($lessonPlan['exercises'])) {
            $slides[] = ['title' => '课堂练习', 'bullets' => $lessonPlan['exercises']];
        }
        if (!empty($lessonPlan['homework'])) {
            $slides[] = ['title' => '课后作业', 'bullets' => $lessonPlan['homework']];
        }

        return $slides;
    }

    /**
     * 生成教案
     *
     * @param string $topic 课题
     * @param string $subject 科目
     * @param string $gradeLevel 年级
     * @param string $extraText 额外文本
     * @return array
     */
    public static function generateLessonPlan(string $topic, string $subject = 'math', string $gradeLevel = '初中', string $extraText = '')
    {
        $subjectMap = [
            'chinese' => '语文', 'math' => '数学', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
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

        try {
            $response = self::chat([
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ], 'ernie-4.0-8k-latest', 0.5);

            // 提取 JSON
            if (preg_match('/\{[\s\S]*\}/', $response, $matches)) {
                $plan = json_decode($matches[0], true);
                if (is_array($plan)) {
                    return array_merge([
                        'title' => "{$subjectName}-{$topic} 教案",
                        'subject' => $subjectName,
                        'gradeLevel' => $gradeLevel,
                        'duration' => 1,
                        'objectives' => [],
                        'contents' => [],
                        'exercises' => [],
                        'homework' => [],
                        'ai_generated' => true,
                    ], $plan);
                }
            }

            throw new Exception('无法解析生成的教案');

        } catch (\Exception $e) {
            throw new Exception('生成教案失败: ' . $e->getMessage());
        }
    }

    /**
     * 发送 HTTP POST 请求（使用原生 curl）
     *
     * @param string $url URL
     * @param array $data 数据
     * @param string $apiKey API Key
     * @return string 响应内容
     * @throws Exception
     */
    private static function httpPost(string $url, array $data, string $apiKey)
    {
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::TIMEOUT);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);

        curl_close($ch);

        if ($error) {
            throw new Exception('cURL 错误: ' . $error);
        }

        if ($httpCode !== 200) {
            // 尝试解析错误信息
            $errData = json_decode($response, true);
            if (isset($errData['error'])) {
                $errMsg = $errData['error']['message'] ?? json_encode($errData['error']);
                throw new Exception('HTTP ' . $httpCode . ': ' . $errMsg);
            }
            throw new Exception('HTTP 错误: ' . $httpCode . ', 响应: ' . substr($response, 0, 500));
        }

        return $response;
    }

    /**
     * 生成题目（用于教师生题功能）
     *
     * @param string $subject 科目
     * @param string $gradeLevel 年级
     * @param int $count 题目数量
     * @param int $difficulty 难度等级 (1-5)
     * @param string $chapter 章节（可选）
     * @return array ['questions' => [...]]
     */
    public static function generateQuestions(string $subject, string $gradeLevel, int $count, int $difficulty, string $chapter = ''): array
    {
        $subjectMap = [
            'chinese' => '语文', 'math' => '数学', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;
        $gradeName = $gradeLevel;

        $systemPrompt = <<<PROMPT
你是一名资深的{$subjectName}教师，专门为学生生成练习题。
请根据用户提供的科目、年级和知识点，生成指定数量的练习题。

重要要求：
1. 每道题必须是选择题（type 为 "choice"），且必须包含 4 个选项（A、B、C、D）
2. 每道题必须包含以下字段：
   - "type": 固定为 "choice"
   - "text": 题干内容（不少于 10 个字）
   - "answer": 正确答案（如 "A"）
   - "analysis": 简要解析（不少于 20 个字）
   - "difficulty": 难度等级 (1-5)
   - "options": 4 个选项的数组，每个选项包含 "id"（A/B/C/D）、"label"（A/B/C/D）、"content"（选项内容）
3. 题目必须与{$gradeLevel}学生的知识水平匹配
4. 所有选项内容必须是具体的文本，不能是"选项A"等占位符
5. 输出必须是合法的 JSON 数组，不要有多余说明

输出格式示例：
[
  {
    "type": "choice",
    "text": "题干内容",
    "answer": "A",
    "analysis": "解析内容",
    "difficulty": 3,
    "options": [
      {"id": "A", "label": "A", "content": "选项内容1"},
      {"id": "B", "label": "B", "content": "选项内容2"},
      {"id": "C", "label": "C", "content": "选项内容3"},
      {"id": "D", "label": "D", "content": "选项内容4"}
    ]
  }
]
PROMPT;

        $chapterInfo = $chapter ? "，知识点：{$chapter}" : '';
        $userPrompt = "请生成{$count}道{$subjectName}（{$gradeName}水平）的选择题，难度等级{$difficulty}。{$chapterInfo}

请直接输出 JSON 数组，不要包含任何其他文字。";

        try {
            $response = self::chat([
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ], 'ernie-4.0-8k-latest', 0.7);

            // 提取 JSON
            $response = trim($response);
            if (preg_match('/\[[\s\S]*\]/', $response, $matches)) {
                $questions = json_decode($matches[0], true);
                if (is_array($questions) && count($questions) > 0) {
                    return ['questions' => $questions];
                }
            }

            throw new Exception('无法解析生成的题目');

        } catch (\Exception $e) {
            Yii::error('千帆生成题目失败: ' . $e->getMessage(), __METHOD__);
            throw $e;
        }
    }

    /**
     * 测试 API 连接
     *
     * @return array
     */
    public static function test()
    {
        try {
            $response = self::chat([
                ['role' => 'user', 'content' => '你好']
            ]);

            return [
                'success' => true,
                'message' => '千帆 API 连接正常',
                'response' => $response,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }
}
