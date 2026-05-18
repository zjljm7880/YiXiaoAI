<?php

namespace addons\TutorPro\common\services;

use Yii;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use addons\TutorPro\common\helpers\ConfigHelper;
use addons\TutorPro\common\models\Config;
use yii\base\Exception;

/**
 * 教师辅助系统 EduTutor API 服务
 * 
 * 支持百度 AI 智能作业批改 API
 *
 * @package addons\TutorPro\common\services
 */
class EduTutorService
{
    /**
     * API 类型：百度 AI
     */
    const API_TYPE_BAIDU = 'baidu';
    
    /**
     * API 类型：阿里云 DashScope
     */
    const API_TYPE_DASHSCOPE = 'dashscope';

    /**
     * 百度 AI API endpoints
     */
    const BAIDU_TOKEN_URL = 'https://aip.baidubce.com/oauth/2.0/token';
    const BAIDU_CREATE_TASK_URL = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct\_edu/create\_task';
    const BAIDU_GET_RESULT_URL = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct\_edu/get\_result';
    const BAIDU_DOC_ANALYSIS_URL = 'https://aip.baidubce.com/rest/2.0/ocr/v1/doc_analysis';
    // 题目切割专用接口
    const BAIDU_PAPER_CUT_URL = 'https://aip.baidubce.com/rest/2.0/ocr/v1/paper_cut_edu';
    // 手写作文识别接口
    const BAIDU_COMPOSITION_CREATE_URL = 'https://aip.baidubce.com/rest/2.0/ocr/v1/handwriting_composition/create_task';
    const BAIDU_COMPOSITION_GET_URL = 'https://aip.baidubce.com/rest/2.0/ocr/v1/handwriting_composition/get_result';
    // 手写文字识别接口（通用）

    /**
     * 阿里云 DashScope endpoints
     */
    const DASHSCOPE_ENDPOINT = 'https://dashscope.aliyuncs.com/compatible-mode/v1';
    const DASHSCOPE_API_CUT_QUESTIONS = '/chat/completions';

    /**
     * Token 缓存
     */
    private static $tokenCache = [];

    /**
     * 获取当前使用的 API 类型
     *
     * @return string
     */
    public static function getApiType()
    {
        // 检查是否配置了百度 API Key
        $apiKey = self::getBaiduApiKey();
        $secretKey = self::getBaiduSecretKey();
        
        if (!empty($apiKey) && !empty($secretKey)) {
            return self::API_TYPE_BAIDU;
        }
        
        // 回退到 DashScope
        $dashscopeKey = self::getDashscopeApiKey();
        if (!empty($dashscopeKey)) {
            return self::API_TYPE_DASHSCOPE;
        }
        
        return '';
    }

    /**
     * 检查是否已配置
     *
     * @return bool
     */
    public static function isConfigured()
    {
        return !empty(self::getApiType());
    }

    /**
     * 获取百度 API Key
     *
     * @return string
     */
    public static function getBaiduApiKey()
    {
        // 1. 环境变量
        $apiKey = getenv('TUTOR_BAIDU_API_KEY') ?: '';
        if (!empty($apiKey)) {
            return $apiKey;
        }

        // 2. 直接查询数据库
        try {
            $db = Yii::$app->db;
            $row = $db->createCommand("SELECT [[value]] FROM {{%addon_tutor_config}} WHERE [[key]] = 'baidu_api_key'")
                ->queryOne();
            if (!empty($row['value'])) {
                return $row['value'];
            }
        } catch (\Exception $e) {}

        // 3. Config Model
        try {
            $apiKey = Config::getValue('baidu_api_key', '');
            if (!empty($apiKey)) {
                return $apiKey;
            }
        } catch (\Exception $e) {}

        // 4. ConfigHelper
        try {
            $apiKey = ConfigHelper::get('baidu_api_key', '');
            if (!empty($apiKey)) {
                return $apiKey;
            }
        } catch (\Exception $e) {}

        return '';
    }

    /**
     * 获取百度 Secret Key
     *
     * @return string
     */
    public static function getBaiduSecretKey()
    {
        // 1. 环境变量
        $secretKey = getenv('TUTOR_BAIDU_SECRET_KEY') ?: '';
        if (!empty($secretKey)) {
            return $secretKey;
        }

        // 2. 直接查询数据库
        try {
            $db = Yii::$app->db;
            $row = $db->createCommand("SELECT [[value]] FROM {{%addon_tutor_config}} WHERE [[key]] = 'baidu_secret_key'")
                ->queryOne();
            if (!empty($row['value'])) {
                return $row['value'];
            }
        } catch (\Exception $e) {}

        // 3. Config Model
        try {
            $secretKey = Config::getValue('baidu_secret_key', '');
            if (!empty($secretKey)) {
                return $secretKey;
            }
        } catch (\Exception $e) {}

        // 4. ConfigHelper
        try {
            $secretKey = ConfigHelper::get('baidu_secret_key', '');
            if (!empty($secretKey)) {
                return $secretKey;
            }
        } catch (\Exception $e) {}

        return '';
    }

    /**
     * 获取阿里云 DashScope API Key
     *
     * @return string
     */
    public static function getDashscopeApiKey()
    {
        // 1. 环境变量
        $apiKey = getenv('TUTOR_DASHSCOPE_API_KEY') ?: '';
        if (!empty($apiKey)) {
            return $apiKey;
        }

        // 2. 直接查询数据库
        try {
            $db = Yii::$app->db;
            $row = $db->createCommand("SELECT [[value]] FROM {{%addon_tutor_config}} WHERE [[key]] = 'dashscope_api_key'")
                ->queryOne();
            if (!empty($row['value'])) {
                return $row['value'];
            }
        } catch (\Exception $e) {}

        // 3. ConfigHelper
        try {
            $apiKey = ConfigHelper::get('dashscope_api_key', '');
            if (!empty($apiKey)) {
                return $apiKey;
            }
        } catch (\Exception $e) {}

        // 4. Config Model
        try {
            $apiKey = Config::getValue('dashscope_api_key', '');
            if (!empty($apiKey)) {
                return $apiKey;
            }
        } catch (\Exception $e) {}

        return '';
    }

    /**
     * 获取百度 Access Token - 使用原生 curl
     *
     * @return string
     * @throws Exception
     */
    public static function getBaiduAccessToken($forceRefresh = false)
    {
        $apiKey = self::getBaiduApiKey();
        $secretKey = self::getBaiduSecretKey();

        if (empty($apiKey) || empty($secretKey)) {
            throw new Exception('百度 API Key 或 Secret Key 未配置');
        }

        // 检查缓存（有效期 30 天）
        $cacheKey = 'baidu_access_token_' . md5($apiKey);
        if (!$forceRefresh && isset(self::$tokenCache[$cacheKey])) {
            $cached = self::$tokenCache[$cacheKey];
            if ($cached['expires_at'] > time()) {
                return $cached['token'];
            }
        }

        // 清除旧缓存
        unset(self::$tokenCache[$cacheKey]);

        // 使用原生 curl 获取 token（与 correct_edu_test.php 一致）
        $tokenUrl = self::BAIDU_TOKEN_URL . '?' . http_build_query([
            'grant_type' => 'client_credentials',
            'client_id' => $apiKey,
            'client_secret' => $secretKey,
        ]);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $tokenUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_0);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            throw new Exception('获取百度 Access Token 失败，HTTP Code: ' . $httpCode . '，Response: ' . $response);
        }

        $result = json_decode($response, true);

        if (isset($result['error'])) {
            throw new Exception('获取百度 Access Token 失败: ' . ($result['error_description'] ?? $result['error']));
        }

        if (empty($result['access_token'])) {
            throw new Exception('获取百度 Access Token 失败: 未返回 token');
        }

        // 缓存 token
        $expiresIn = intval($result['expires_in'] ?? 2592000); // 默认 30 天
        self::$tokenCache[$cacheKey] = [
            'token' => $result['access_token'],
            'expires_at' => time() + $expiresIn - 3600, // 提前 1 小时过期
        ];

        return $result['access_token'];
    }

    /**
     * 清除 Token 缓存
     */
    public static function clearTokenCache()
    {
        self::$tokenCache = [];
    }
    
    /**
     * 从图片 URL 或 data URL 中提取 base64 数据
     *
     * @param string $imageUrl
     * @return string
     */
    /**
     * 提取或转换图片为 base64 格式
     * 支持三种格式：
     * 1. HTTP/HTTPS URL - 自动下载并转换为 base64
     * 2. data:image/...;base64,... - 直接提取 base64 部分
     * 3. 纯 base64 字符串 - 直接返回
     *
     * @param string $image 图片 URL 或 base64 数据
     * @return string base64 编码的图片数据（不带 data:image 前缀）
     * @throws Exception
     */
    private static function extractBase64($image)
    {
        // 情况1：data URL 格式
        if (strpos($image, 'data:') === 0) {
            if (preg_match('/^data:image\/\w+;base64,(.+)$/', $image, $matches)) {
                return $matches[1];
            }
        }
        
        // 情况2：已经是纯 base64（不含特殊字符，不是 URL）
        // 检测是否为 HTTP/HTTPS URL
        if (preg_match('/^https?:\/\//i', $image)) {
            // 是 URL，需要下载并转换
            return self::urlToBase64($image);
        }
        
        // 情况3：已经是纯 base64，直接返回
        return $image;
    }
    
    /**
     * 将 URL 转换为 base64
     *
     * @param string $url 图片 URL
     * @return string base64 编码
     * @throws Exception
     */
    private static function urlToBase64($url)
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => 30,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false,
            ],
        ]);
        
        $imageData = @file_get_contents($url, false, $context);
        
        if ($imageData === false) {
            throw new Exception('无法下载图片: ' . $url);
        }
        
        // 检测图片类型
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->buffer($imageData);
        
        // 转换 mime type 到文件扩展名
        $extMap = [
            'image/jpeg' => 'jpeg',
            'image/jpg' => 'jpeg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/bmp' => 'bmp',
        ];
        
        $ext = $extMap[$mimeType] ?? 'jpeg';
        
        return base64_encode($imageData);
    }

    /**
     * 试卷切题 - 将试卷图片切分为单个题目
     * 
     * 使用 paper_cut_edu 接口进行题目切割，返回完整的题目结构信息
     *
     * @param string $imageUrl 图片URL（base64 或 data URL）
     * @param bool $struct 是否返回结构化信息
     * @param bool $extractImages 是否返回子题图片
     * @return array
     * @throws Exception
     */
    public static function cutQuestions($imageUrl, $struct = true, $extractImages = true)
    {
        $apiType = self::getApiType();

        if ($apiType === self::API_TYPE_BAIDU) {
            // 优先使用题目切割专用接口 paper_cut_edu
            try {
                return self::cutQuestionsPaperCut($imageUrl, $struct, $extractImages);
            } catch (\Exception $e) {
                Yii::warning('题目切割 API (paper_cut_edu) 失败: ' . $e->getMessage(), 'tutor');
                // 回退到文档版面分析 API
                try {
                    return self::cutQuestionsDocAnalysis($imageUrl, $struct);
                } catch (\Exception $e2) {
                    Yii::warning('文档分析 API 也失败: ' . $e2->getMessage(), 'tutor');
                    // 最后回退到批改 API
                    return self::cutQuestionsBaidu($imageUrl, $struct, $extractImages);
                }
            }
        } elseif ($apiType === self::API_TYPE_DASHSCOPE) {
            return self::cutQuestionsDashscope($imageUrl, $struct, $extractImages);
        }

        throw new Exception('EduTutor服务未配置，请先在设置中配置 API Key');
    }
    
    /**
     * 百度 AI 题目切割专用接口 (paper_cut_edu)
     * 
     * 支持对图片/PDF格式文档内的题目自动切分与结构化识别
     * 可按题输出题干、选项、答案等信息
     *
     * @param string $imageUrl
     * @param bool $struct
     * @param bool $extractImages
     * @return array
     * @throws Exception
     */
    private static function cutQuestionsPaperCut($imageUrl, $struct = true, $extractImages = true)
    {
        $accessToken = self::getBaiduAccessToken();

        // 提取 base64 数据
        $base64Data = self::extractBase64($imageUrl);

        $client = new Client([
            'timeout' => 30,
            'verify' => false,
        ]);

        try {
            // paper_cut_edu 接口使用 x-www-form-urlencoded 格式
            $response = $client->post(self::BAIDU_PAPER_CUT_URL . '?access_token=' . $accessToken, [
                'form_params' => [
                    'image' => $base64Data,
                    'language_type' => 'CHN_ENG',      // 中英文
                    'detect_direction' => 'true',       // 检测图像朝向
                    'words_type' => 'handprint_mix',   // 手写印刷混排
                    'splice_text' => 'true',           // 拼接题目元素每行的文本信息
                    'enhance' => 'false',              // 不开启图像矫正与增强
                ],
                'timeout' => 120,  // 上传图片可能需要更长时间
            ]);

            $body = $response->getBody()->getContents();
            $result = json_decode($body, true);

            if (isset($result['error_code']) && $result['error_code'] !== 0 && $result['error_code'] !== '0') {
                throw new Exception('题目切割 API 错误: ' . ($result['error_msg'] ?? json_encode($result)));
            }

            return self::parsePaperCutResult($result, $struct, $extractImages);

        } catch (GuzzleException $e) {
            throw new Exception('题目切割请求失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 解析 paper_cut_edu 接口返回结果
     *
     * @param array $result
     * @param bool $struct
     * @param bool $extractImages
     * @return array
     */
    private static function parsePaperCutResult($result, $struct = true, $extractImages = true)
    {
        // 记录原始返回用于调试
        Yii::info('paper_cut_edu 原始返回: ' . json_encode(array_keys($result), JSON_UNESCAPED_UNICODE), 'tutor');
        
        $questions = [];
        $qusResults = $result['qus_result'] ?? [];
        
        // 如果没有题目，检查是否有其他字段
        if (empty($qusResults)) {
            Yii::warning('paper_cut_edu 未返回 qus_result，所有返回字段: ' . json_encode(array_keys($result), JSON_UNESCAPED_UNICODE), 'tutor');
        }
        
        // 题目类型映射
        $typeMap = [
            0 => '选择题',
            1 => '判断题',
            2 => '填空题',
            3 => '问答题',
            4 => '其他',
        ];

        foreach ($qusResults as $index => $item) {
            // 题目类型
            $qusType = $item['qus_type'] ?? 4;
            $typeName = $typeMap[$qusType] ?? '其他';
            
            // 题目置信度
            $probability = $item['qus_probability'] ?? 0;
            
            // 题目位置
            $location = $item['qus_location'] ?? [];
            $locationPoints = $location['points'] ?? [];
            $locX = $locationPoints[0]['x'] ?? 0;
            $locY = $locationPoints[0]['y'] ?? 0;
            
            // ========== 从 qus_element 提取完整信息 ==========
            $elemDetails = $item['qus_element'] ?? [];
            $stemParts = [];       // 题干文本（按阅读顺序）
            $answerParts = [];     // 答案文本（手写）
            $optionParts = [];     // 选项文本
            $score = 0;            // 分值
            $structured = [];      // 结构化数据
            
            foreach ($elemDetails as $elem) {
                $elemType = $elem['elem_type'] ?? 0;
                $elemTypeNames = [0 => '题干', 1 => '子题', 2 => '答案', 3 => '选项', 4 => '配图', 5 => '参考答案'];
                $elemTypeName = $elemTypeNames[$elemType] ?? '其他';
                
                // 提取文本行
                $words = [];
                $wordInfos = $elem['elem_word'] ?? [];
                $elemText = '';
                foreach ($wordInfos as $wordInfo) {
                    $word = $wordInfo['word'] ?? '';
                    $wordType = $wordInfo['word_type'] ?? 'print';
                    $words[] = [
                        'text' => $word,
                        'type' => $wordType,
                        'location' => $wordInfo['word_location'] ?? [],
                    ];
                    $elemText .= $word;
                }
                
                // 按类型收集文本
                if ($elemType == 0 || $elemType == 1) {
                    // 题干或子题：提取完整文本
                    foreach ($words as $w) {
                        $stemParts[] = $w['text'];
                    }
                    
                    // 从题干中提取分值（匹配 "(X分)" 或 "X分" 格式）
                    if (preg_match('/\(?(\d+)\s*分\)?/', $elemText, $matches)) {
                        $score = intval($matches[1]);
                    }
                } elseif ($elemType == 2) {
                    // 学生手写答案
                    foreach ($words as $w) {
                        $answerParts[] = $w['text'];
                    }
                } elseif ($elemType == 3) {
                    // 选项
                    foreach ($words as $w) {
                        $optionParts[] = $w['text'];
                    }
                }
                
                // 保存元素详情（可选）
                if ($struct) {
                    $structured[] = [
                        'type' => $elemTypeName,
                        'type_code' => $elemType,
                        'probability' => $elem['elem_probability'] ?? 0,
                        'location' => $elem['elem_location'] ?? [],
                        'words' => $words,
                        'full_text' => $elemText,
                    ];
                }
            }
            
            // 构建完整题干（按阅读顺序拼接）
            $stemText = implode('', $stemParts);
            $answerText = implode('', $answerParts);
            $optionText = implode(' ', $optionParts);
            
            // 构建题目内容
            $content = $stemText;
            
            // 提取子题（如果包含 (1)、(2) 等格式）
            $subQuestions = [];
            if (preg_match_all('/\(([^)]+)\)\s*([^(]*(?:\([^)]*\)[^)]*)*)/u', $stemText, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $subQuestions[] = [
                        'label' => '(' . $match[1] . ')',
                        'text' => trim($match[2]),
                    ];
                }
            }
            
            // 题目元素详情（可选）
            $elements = $struct ? $structured : [];
            
            // 组装题目
            $question = [
                'num' => $index + 1,
                'type' => $typeName,
                'type_code' => $qusType,
                'probability' => round($probability, 2),
                'content' => $content,
                'stem' => $stemText,
                'sub_question' => implode(' ', array_column($subQuestions, 'text')),
                'sub_questions' => $subQuestions,
                'options' => $optionText,
                'options_array' => [], // 可后续解析 A/B/C/D 选项
                'answer' => $answerText,           // 学生手写答案
                'reference_answer' => '',         // 参考答案（需从 elem_type=5 获取）
                'location' => $location,
                'location_x' => $locX,
                'location_y' => $locY,
                'location_points' => $locationPoints,
                'score' => $score,                 // 分值
                'elements' => $elements,
            ];
            
            // 包含子题图片
            if ($extractImages) {
                $question['crop_url'] = '';
            }
            
            $questions[] = $question;
        }
        
        // 试卷图片信息
        $figures = $result['qus_figure'] ?? [];
        $figureCount = count($figures);
        
        return [
            'success' => true,
            'api_type' => 'paper_cut_edu',  // 标记使用的 API 类型
            'questions' => $questions,
            'summary' => [
                'total' => count($questions),
                'choice' => 0,
                'true_false' => 0,
                'fill_blank' => 0,
                'essay' => 0,
                'other' => 0,
                'figure_count' => $figureCount,
            ],
            'raw_response' => $result,
        ];
    }

    /**
     * 百度 AI 文档版面分析 API 试卷切题
     *
     * @param string $imageUrl
     * @param bool $struct
     * @return array
     * @throws Exception
     */
    private static function cutQuestionsDocAnalysis($imageUrl, $struct = true)
    {
        $accessToken = self::getBaiduAccessToken();

        // 提取 base64 数据（支持 HTTP URL、data URL、纯 base64）
        $base64Data = self::extractBase64($imageUrl);

        $client = new Client([
            'timeout' => 30,
            'verify' => false,
        ]);

        try {
            // 文档版面分析 API - 使用 form_params（x-www-form-urlencoded）
            $response = $client->post(self::BAIDU_DOC_ANALYSIS_URL . '?access_token=' . $accessToken, [
                'form_params' => [
                    'image' => $base64Data,
                    'language_type' => 'CHN_ENG',  // 中英文
                    'result_type' => 'big',        // 返回行识别结果
                    'layout_analysis' => 'true',   // 分析文档版面
                    'words_type' => 'handprint_mix',  // 手写印刷混排
                ],
                'timeout' => 120,  // 上传图片可能需要更长时间
            ]);

            $body = $response->getBody()->getContents();
            $result = json_decode($body, true);

            if (isset($result['error_code']) && $result['error_code'] !== 0 && $result['error_code'] !== '0') {
                throw new Exception('文档分析 API 错误: ' . ($result['error_msg'] ?? json_encode($result)));
            }

            return self::parseDocAnalysisResult($result, $struct);

        } catch (GuzzleException $e) {
            throw new Exception('文档分析请求失败: ' . $e->getMessage());
        }
    }

    /**
     * 解析文档版面分析结果
     *
     * @param array $result
     * @param bool $struct
     * @return array
     */
    private static function parseDocAnalysisResult($result, $struct = true)
    {
        // 记录原始返回用于调试
        Yii::info('doc_analysis 原始返回字段: ' . json_encode(array_keys($result), JSON_UNESCAPED_UNICODE), 'tutor');
        
        $questions = [];
        // doc_analysis API 返回的是 words_result，不是 results
        $results = $result['words_result'] ?? $result['results'] ?? [];
        
        if (empty($results)) {
            Yii::warning('doc_analysis 未返回识别结果，所有返回字段: ' . json_encode(array_keys($result), JSON_UNESCAPED_UNICODE), 'tutor');
        }
        
        $formulaResults = $result['formula_result'] ?? [];

        // 按位置排序（按 top 坐标）
        usort($results, function($a, $b) {
            $topA = $a['words']['words_location']['top'] ?? 0;
            $topB = $b['words']['words_location']['top'] ?? 0;
            return $topA - $topB;
        });

        $currentQuestion = null;
        $questionNumber = 0;

        foreach ($results as $item) {
            $word = $item['words']['word'] ?? '';
            $location = $item['words']['words_location'] ?? [];
            $wordsType = $item['words_type'] ?? 'print'; // handwriting / print

            // 跳过空内容
            if (empty(trim($word))) {
                continue;
            }

            // 检测是否是题目序号（如 "1."、"2."、"一、"、"（1）" 等）
            $isNumber = false;
            if (preg_match('/^[\d]+[\.、．]?$/', trim($word)) || 
                preg_match('/^[（\(][\d]+[\）\)]$/', trim($word)) ||
                preg_match('/^[一二三四五六七八九十]+[\.、．]?$/', trim($word))) {
                $isNumber = true;
            }

            // 检测是否是印刷体标题
            if ($wordsType === 'print' && (strpos($word, '题') !== false || strpos($word, '分') !== false)) {
                $isNumber = true;
            }

            if ($isNumber && trim($word) !== '') {
                // 开始新题目
                $questionNumber++;
                $currentQuestion = [
                    'num' => $questionNumber,
                    'type' => '未知',
                    'content' => '',
                    'answer' => '',
                    'is_handwriting' => ($wordsType === 'handwriting'),
                    'location' => $location,
                    'lines' => [],
                ];
                $questions[] = &$currentQuestion;
            } elseif ($currentQuestion !== null) {
                // 添加到当前题目
                $currentQuestion['lines'][] = [
                    'text' => $word,
                    'type' => $wordsType,
                    'location' => $location,
                ];
                $currentQuestion['content'] .= $word;
            } else {
                // 没有题号，作为第一个题目的内容
                $questionNumber++;
                $currentQuestion = [
                    'num' => $questionNumber,
                    'type' => '未知',
                    'content' => $word,
                    'answer' => '',
                    'is_handwriting' => ($wordsType === 'handwriting'),
                    'location' => $location,
                    'lines' => [
                        [
                            'text' => $word,
                            'type' => $wordsType,
                            'location' => $location,
                        ]
                    ],
                ];
                $questions[] = &$currentQuestion;
            }
        }

        // 处理公式
        $formulas = [];
        foreach ($formulaResults as $formula) {
            $formulas[] = [
                'content' => $formula['form_words'] ?? '',
                'location' => $formula['form_location'] ?? [],
            ];
        }

        return [
            'success' => true,
            'questions' => $questions,
            'formulas' => $formulas,
            'summary' => [
                'total' => count($questions),
                'formula_count' => count($formulas),
            ],
            'raw_response' => $result,
        ];
    }

    /**
     * 百度 AI 试卷切题 - 使用原生 curl
     *
     * @param string $imageUrl
     * @param bool $struct
     * @param bool $extractImages
     * @return array
     * @throws Exception
     */
    private static function cutQuestionsBaidu($imageUrl, $struct = true, $extractImages = true)
    {
        $accessToken = self::getBaiduAccessToken();

        // 提取 base64 数据（支持 HTTP URL、data URL、纯 base64）
        $base64Data = self::extractBase64($imageUrl);

        // ========================================
        // 1. 提交切题请求 (create_task with only_split=true)
        // ========================================
        $createUrl = self::BAIDU_CREATE_TASK_URL . '?access_token=' . $accessToken;
        $postData = json_encode([
            'image' => $base64Data,
            'only_split' => true,
        ]);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $createUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_0);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            throw new Exception('百度 API 请求失败，HTTP Code: ' . $httpCode);
        }

        $result = json_decode($response, true);

        // 检查错误
        if (isset($result['error_code']) && $result['error_code'] !== 0 && $result['error_code'] !== '0') {
            throw new Exception('百度 API 错误: ' . ($result['error_msg'] ?? json_encode($result)));
        }

        // 同步返回时直接解析
        if (isset($result['imageResults'])) {
            return self::parseBaiduResult($result, $struct);
        }

        // 获取 task_id
        if (!isset($result['result']['task_id'])) {
            throw new Exception('百度 API 返回异常: ' . json_encode($result));
        }

        $taskId = $result['result']['task_id'];
        Yii::info("切题任务已创建，task_id: {$taskId}，开始轮询...", 'tutor');

        // ========================================
        // 2. 轮询获取结果 (get_result)
        // ========================================
        $getUrl = self::BAIDU_GET_RESULT_URL . '?access_token=' . $accessToken;
        $getPostData = json_encode(['task_id' => $taskId]);

        $maxPolls = 30;
        $pollInterval = 2;

        for ($i = 1; $i <= $maxPolls; $i++) {
            sleep($pollInterval);

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $getUrl);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_0);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $getPostData);

            $pollResponse = curl_exec($ch);
            $pollHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $pollResult = json_decode($pollResponse, true);

            $errCode = $pollResult['error_code'] ?? 'N/A';
            $errMsg = $pollResult['error_msg'] ?? '';
            $isFinished = $pollResult['isAllFinished'] ?? false;

            // 完成判断 1: isAllFinished=true
            if ($isFinished) {
                Yii::info("切题完成，isAllFinished=true，解析结果...", 'tutor');
                return self::parseBaiduResult($pollResult, $struct);
            }

            // 完成判断 2: error_code=0 且有 imageResults
            if (($errCode == 0 || $errCode === '0') && !empty($pollResult['imageResults'])) {
                Yii::info("切题完成（imageResults已返回），解析结果...", 'tutor');
                return self::parseBaiduResult($pollResult, $struct);
            }

            // Pending 状态继续等待
            if ($errCode == 1 && $errMsg === 'Pending') {
                if ($i % 5 === 0) {
                    Yii::info("轮询中... 第{$i}次，task_id={$taskId}，Pending", 'tutor');
                }
                continue;
            }

            // 其他错误
            if ($errCode != 1 && strval($errCode) != 'Pending' && $errCode !== 'Pending') {
                throw new Exception('获取切题结果失败: ' . ($errMsg ?: json_encode($pollResult)));
            }
        }

        throw new Exception('获取切题结果超时（已等待' . ($maxPolls * $pollInterval) . '秒）');
    }

    /**
     * 在原图上绘制批改标记（对号/叉号）
     *
     * @param string $imagePath 原始图片路径
     * @param array $questions 题目列表（含坐标和正确与否信息）
     * @param int $score 得分
     * @param int $correct 正确题数
     * @param int $wrong 错误题数
     * @return string 批改后图片的URL
     */
    public static function drawCorrectionMark($imagePath, $questions, $score, $correct, $wrong)
    {
        Yii::info("开始生成批改图片: {$imagePath}, 题目数: " . count($questions), 'tutor');
        
        // 获取图片
        $imagePath = str_replace('\\', '/', $imagePath);
        if (!file_exists($imagePath)) {
            Yii::warning("原图不存在: {$imagePath}", 'tutor');
            return '';
        }
        
        // 调试：打印前3个题目的数据结构
        $debugQuestions = array_slice($questions, 0, 3);
        Yii::info("题目数据结构: " . json_encode($debugQuestions, JSON_UNESCAPED_UNICODE), 'tutor');

        // 创建 GD 图像资源
        $imageInfo = getimagesize($imagePath);
        $imageType = $imageInfo[2];

        switch ($imageType) {
            case IMAGETYPE_JPEG:
                $image = imagecreatefromjpeg($imagePath);
                break;
            case IMAGETYPE_PNG:
                $image = imagecreatefrompng($imagePath);
                break;
            case IMAGETYPE_GIF:
                $image = imagecreatefromgif($imagePath);
                break;
            default:
                Yii::warning("不支持的图片格式: {$imageType}", 'tutor');
                return '';
        }

        if (!$image) {
            Yii::warning("无法创建图像资源", 'tutor');
            return '';
        }

        $width = imagesx($image);
        $height = imagesy($image);

        // 设置抗锯齿
        imagesavealpha($image, true);
        imagealphablending($image, true);

        // 在每道题目的 handwritingArea 中心绘制对号/叉号
        foreach ($questions as $q) {
            $location = $q['location'] ?? [];
            $isCorrect = $q['is_correct'] ?? null;

            if ($isCorrect === null || empty($location)) {
                continue;
            }

            $left = $location['left'] ?? 0;
            $top = $location['top'] ?? 0;
            $w = $location['width'] ?? 50;
            $h = $location['height'] ?? 30;

            // 中心点
            $cx = $left + $w / 2;
            $cy = $top + $h / 2;

            // 对号/叉号大小 - 固定 70 像素（放大一倍）
            $markSize = 70;
            $lineWidth = 6;

            if ($isCorrect === true) {
                // 绿色对号
                $color = imagecolorallocate($image, 24, 160, 88);
                imagesetthickness($image, (int)$lineWidth);

                // 绘制对勾
                $x1 = $cx - $markSize * 0.5;
                $y1 = $cy;
                $x2 = $cx - $markSize * 0.15;
                $y2 = $cy + $markSize * 0.35;
                $x3 = $cx + $markSize * 0.5;
                $y3 = $cy - $markSize * 0.35;

                imageline($image, (int)$x1, (int)$y1, (int)$x2, (int)$y2, $color);
                imageline($image, (int)$x2, (int)$y2, (int)$x3, (int)$y3, $color);
            } else {
                // 红色叉号
                $color = imagecolorallocate($image, 255, 77, 79);
                imagesetthickness($image, (int)$lineWidth);

                $x1 = $cx - $markSize * 0.4;
                $y1 = $cy - $markSize * 0.4;
                $x2 = $cx + $markSize * 0.4;
                $y2 = $cy + $markSize * 0.4;
                $x3 = $cx + $markSize * 0.4;
                $y3 = $cy - $markSize * 0.4;
                $x4 = $cx - $markSize * 0.4;
                $y4 = $cy + $markSize * 0.4;

                // 两条斜线
                imageline($image, (int)$x1, (int)$y1, (int)$x2, (int)$y2, $color);
                imageline($image, (int)$x3, (int)$y3, (int)$x4, (int)$y4, $color);
            }
        }

        // 在右上角绘制分数卡片（放大版）
        $cardWidth = 180;
        $cardHeight = 100;
        $cardX = $width - $cardWidth - 30;
        $cardY = 30;
        $fontSize = 24;  // TTF 字体大小
        $fontPath = 'C:/Windows/Fonts/msyh.ttc'; // 微软雅黑

        // 紫色背景
        $bgColor = imagecolorallocate($image, 102, 126, 234);
        $textColor = imagecolorallocate($image, 255, 255, 255);
        $scoreColor = imagecolorallocate($image, 255, 220, 100); // 金色分数

        // 圆角矩形背景
        imagefilledrectangle($image, $cardX, $cardY, $cardX + $cardWidth, $cardY + $cardHeight, $bgColor);

        // 使用 TTF 字体绘制（如果可用）
        if (file_exists($fontPath) && function_exists('imagettftext')) {
            // 标题 "得分"
            imagettftext($image, 18, 0, $cardX + 15, $cardY + 35, $textColor, $fontPath, '得分');

            // 分数（大的金色数字）
            imagettftext($image, 36, 0, $cardX + 15, $cardY + 85, $scoreColor, $fontPath, "{$score}分");

            // 正确/错误统计
            imagettftext($image, 16, 0, $cardX + 130, $cardY + 85, $textColor, $fontPath, "✓{$correct} ✗{$wrong}");
        } else {
            // 降级使用内置字体（放大版）
            $fontSize = 5;
            $scoreText = $score . '分';
            imagestring($image, $fontSize, $cardX + 30, $cardY + 20, $scoreText, $textColor);
            $statText = "{$correct}对{$wrong}错";
            imagestring($image, $fontSize, $cardX + 20, $cardY + 50, $statText, $textColor);
        }

        // 保存批改图片 - 保存到原始图片同一目录
        $originalDir = dirname($imagePath);
        $filename = 'corrected_' . time() . '_' . basename($imagePath);
        $savePath = $originalDir . '/' . $filename;

        // 检查目录是否可写
        if (!is_writable($originalDir)) {
            Yii::warning("目录不可写: {$originalDir}", 'tutor');
            imagedestroy($image);
            return '';  // 返回空字符串表示生成失败
        }

        // 保存图片并检查返回值
        $saveSuccess = false;
        switch ($imageType) {
            case IMAGETYPE_JPEG:
                $saveSuccess = imagejpeg($image, $savePath, 90);
                break;
            case IMAGETYPE_PNG:
                $saveSuccess = imagepng($image, $savePath);
                break;
            default:
                $saveSuccess = imagejpeg($image, $savePath, 90);
        }

        imagedestroy($image);

        // 验证文件是否保存成功
        if (!$saveSuccess || !file_exists($savePath)) {
            Yii::error("批改图片保存失败: {$savePath}", 'tutor');
            return '';  // 返回空字符串
        }

        Yii::info("批改图片已保存: {$savePath}", 'tutor');

        // 返回可访问的 URL 路径（基于 uploads 目录）
        $uploadsDir = 'uploads';
        $webPath = '/' . $uploadsDir . '/' . basename($savePath);
        return $webPath;
    }

    /**
     * 解析百度批改结果
     *
     * @param array $result
     * @param bool $struct
     * @param string $imagePath 原始图片路径（用于绘制批改标记）
     * @return array
     */
    private static function parseBaiduResult($result, $struct = true, $imagePath = '')
    {
        $questions = [];
        $imageResults = $result['imageResults'] ?? [];

        foreach ($imageResults as $imageResult) {
            $subject = self::getSubjectName($imageResult['paperSubject'] ?? '');
            $items = $imageResult['result'] ?? [];

            foreach ($items as $item) {
                // 获取题目类型
                $typeCode = $item['type'] ?? 0;
                $typeName = self::getQuestionTypeName($typeCode);

                // 获取批改结果（可能是字符串或数字，统一转换为整型比较）
                $correctResult = isset($item['correctResult']) ? intval($item['correctResult']) : 0;
                // 0: 未批, 1: 正确, 2: 错误, 3: 未作答
                $isCorrect = ($correctResult === 1);
                $isFinish = $item['isFinish'] ?? false;

                // 提取题目信息
                $questionContent = $item['question'] ?? '';

                // 获取大题位置信息
                $questionArea = $item['questionArea'] ?? $item['location'] ?? [];
                $itemLocation = $item['location'] ?? [];

                // 处理作答区（展开 slots 为独立小题）
                $slots = $item['slot'] ?? [];
                
                // 如果有 slots，展开为独立小题
                if (!empty($slots)) {
                    foreach ($slots as $slotIndex => $slot) {
                        // 统一转换为整型比较
                        $slotResult = isset($slot['correctResult']) ? intval($slot['correctResult']) : 0;
                        $slotIsCorrect = ($slotResult === 1);
                        $slotReason = $slot['reason'] ?? '';
                        
                        // 解题思路 - 直接使用完整的 reason 字段
                        $formattedReason = $slotReason;
                        
                        // 优先使用 slot 中直接的 studentAnswer 和 correctAnswer 字段
                        $slotStudentAnswer = $slot['studentAnswer'] ?? $slot['student_answer'] ?? '';
                        $slotCorrectAnswer = $slot['correctAnswer'] ?? $slot['correct_answer'] ?? '';
                        
                        // 如果直接字段为空，尝试从 reason 中提取
                        if (empty($slotStudentAnswer)) {
                            // 匹配 "用户作答为XX" 或 "用户作答为XX，与"
                            if (preg_match('/用户作答为([^，。；;、]+)/u', $slotReason, $matches)) {
                                $slotStudentAnswer = trim($matches[1]);
                            }
                            // 匹配 "用户填写XX"（填空题学生填写）
                            elseif (preg_match('/用户填写([^，。；;，。是]+)/u', $slotReason, $matches)) {
                                $slotStudentAnswer = trim($matches[1]);
                            }
                            // 匹配 "用户选A"（选择题学生选择）
                            elseif (preg_match('/用户选([A-Za-z])/u', $slotReason, $matches)) {
                                $slotStudentAnswer = trim($matches[1]);
                            }
                            // 匹配 "用户填XX"（填空题学生填写）
                            elseif (preg_match('/用户填([^，。；;，。是]+)/u', $slotReason, $matches)) {
                                $slotStudentAnswer = trim($matches[1]);
                            }
                            // 匹配 "作答为XX"（没有"用户"前缀）
                            elseif (preg_match('/作答为([^，。；;，。是]+)/u', $slotReason, $matches)) {
                                $slotStudentAnswer = trim($matches[1]);
                            }
                            // 匹配 "用户作答XX"（没有"为"字）
                            elseif (preg_match('/用户作答([^，。；;，]+)/u', $slotReason, $matches)) {
                                $slotStudentAnswer = trim($matches[1]);
                            }
                            // 匹配 "作答XX"（没有"为"字和"用户"前缀）
                            elseif (preg_match('/作答([^，。；;，]+)/u', $slotReason, $matches)) {
                                $slotStudentAnswer = trim($matches[1]);
                            }
                            // 匹配 "作答填写XX" 格式
                            elseif (preg_match('/作答填写([^，。；;，。是]+)/u', $slotReason, $matches)) {
                                $slotStudentAnswer = trim($matches[1]);
                            }
                            // 匹配 "商为XX" 格式（数学题）
                            elseif (preg_match('/商为(\d+)/u', $slotReason, $matches)) {
                                $slotStudentAnswer = trim($matches[1]);
                            }
                            // 匹配 "被除数为XX" 格式
                            elseif (preg_match('/被除数为(\d+)/u', $slotReason, $matches)) {
                                $slotStudentAnswer = trim($matches[1]);
                            }
                            // 匹配 "除数为XX" 格式
                            elseif (preg_match('/除数为(\d+)/u', $slotReason, $matches)) {
                                $slotStudentAnswer = trim($matches[1]);
                            }
                        }

                        // 清理学生答案：去掉前缀如"是"、"疑似为"等
                        $slotStudentAnswer = preg_replace('/^(是|疑似为|疑似|填写|写的|写成)\s*/u', '', $slotStudentAnswer);
                        $slotStudentAnswer = trim($slotStudentAnswer);

                        // 正确答案：匹配 "正确结果为XX" 或 "正确答案为XX"
                        if (empty($slotCorrectAnswer)) {
                            // 匹配 "正确结果为5盒" 格式
                            if (preg_match('/正确结果为([^，。；;、]+)/u', $slotReason, $matches)) {
                                $slotCorrectAnswer = trim($matches[1]);
                            }
                            // 匹配 "正确答案为XX"
                            elseif (preg_match('/正确答案为([^，。；;、]+)/u', $slotReason, $matches)) {
                                $slotCorrectAnswer = trim($matches[1]);
                            }
                            // 匹配 "正确答案应为A"（选择题正确答案）
                            elseif (preg_match('/正确答案应为([A-Za-z])/u', $slotReason, $matches)) {
                                $slotCorrectAnswer = trim($matches[1]);
                            }
                            // 匹配 "用户选B与正确答案A不符" - 从对比中提取正确答案
                            elseif (preg_match('/正确答案([A-Za-z])(?:不符|$)/u', $slotReason, $matches)) {
                                $slotCorrectAnswer = trim($matches[1]);
                            }
                            // 匹配 "商应为XX" 格式
                            elseif (preg_match('/商应为(\d+)/u', $slotReason, $matches)) {
                                $slotCorrectAnswer = trim($matches[1]);
                            }
                            // 匹配 "结果为XX" 格式
                            elseif (preg_match('/(?:正确)?结果为(\d+)/u', $slotReason, $matches)) {
                                $slotCorrectAnswer = trim($matches[1]);
                            }
                        }
                        
                        // 获取小题位置信息 - 优先使用 handwritingArea（学生作答区域）
                        $handwritingArea = $slot['handwritingArea'] ?? [];
                        
                        // 转换坐标格式：从百度格式转换为前端需要的格式
                        // 百度格式：{left_x, left_y, right_x, right_y}
                        // 前端格式：{left, top, width, height}
                        $location = [];
                        if (!empty($handwritingArea)) {
                            $leftX = $handwritingArea['left_x'] ?? 0;
                            $leftY = $handwritingArea['left_y'] ?? 0;
                            $rightX = $handwritingArea['right_x'] ?? 0;
                            $rightY = $handwritingArea['right_y'] ?? 0;
                            $location = [
                                'left' => $leftX,
                                'top' => $leftY,
                                'width' => $rightX - $leftX,
                                'height' => $rightY - $leftY,
                            ];
                        }
                        
                        // 如果没有 handwritingArea，使用大题 questionArea
                        if (empty($location)) {
                            $location = $questionArea;
                        }
                        
                        $questions[] = [
                            'num' => count($questions) + 1,
                            'parent_num' => count($questions) + 1, // 所属大题序号
                            'sub_num' => $slotIndex + 1, // 小题序号
                            'type' => $typeName,
                            'type_code' => $typeCode,
                            'subject' => $subject,
                            'question_id' => $slot['questionId'] ?? ($item['questionId'] ?? '') . '_' . $slotIndex,
                            'content' => $slot['question'] ?? '', // 小题内容
                            'student_answer' => $slotStudentAnswer,
                            'correct_result' => $slotResult,
                            'is_correct' => $slotIsCorrect,
                            'is_finish' => $slot['isFinish'] ?? $isFinish,
                            'correct_answer' => $slotCorrectAnswer,
                            'reason' => $formattedReason,
                            'crop_url' => $slot['cropUrl'] ?? $item['cropUrl'] ?? '',
                            'question_area' => $questionArea,
                            'location' => $location, // handwritingArea 坐标（已转换）
                            'slot' => $slot, // 保存原始 slot 数据供综合分析使用
                            'loc_x' => $leftX, // 原始 handwritingArea left_x
                            'loc_y' => $leftY, // 原始 handwritingArea left_y
                        ];
                    }
                } else {
                    // 如果没有 slots，将整个 item 作为一道题
                    // 从 reason 中提取答案
                    $allReasons = [];
                    $allCorrectAnswers = [];
                    $allStudentAnswers = [];
                    
                    if (!empty($item['reason'])) {
                        $formattedReason = $item['reason'];
                        if (preg_match('/^(.+?)[，,]用户作答为/i', $item['reason'], $matches)) {
                            $formattedReason = $matches[1];
                        } elseif (preg_match('/^(.+?)[，。]/', $item['reason'], $matches)) {
                            $formattedReason = $matches[1];
                        }
                        $allReasons[] = $formattedReason;
                        
                        // 更健壮的正则
                        if (preg_match('/正确(?:答案|结果)[^\\w]?([\\w\\u4e00-\\u9fa5]+)/', $item['reason'], $matches)) {
                            $allCorrectAnswers[] = $matches[1];
                        }
                        
                        if (preg_match('/用户作答为[^\\w]?([\\w\\u4e00-\\u9fa5]+)/', $item['reason'], $matches)) {
                            $allStudentAnswers[] = $matches[1];
                        }
                    }
                    
                    $reason = implode('；', $allReasons);
                    $correctAnswer = implode(', ', $allCorrectAnswers);
                    $studentAnswer = implode(', ', $allStudentAnswers);
                    
                    $questions[] = [
                        'num' => count($questions) + 1,
                        'parent_num' => count($questions) + 1,
                        'sub_num' => 1,
                        'type' => $typeName,
                        'type_code' => $typeCode,
                        'subject' => $subject,
                        'question_id' => $item['questionId'] ?? '',
                        'content' => $questionContent,
                        'student_answer' => $studentAnswer,
                        'correct_result' => $correctResult,
                        'is_correct' => $isCorrect,
                        'is_finish' => $isFinish,
                        'correct_answer' => $correctAnswer,
                        'reason' => $reason,
                        'crop_url' => $item['cropUrl'] ?? '',
                        'question_area' => $questionArea,
                        'location' => $itemLocation ?: $questionArea,
                    ];
                }
            }
        }

        // 计算统计
        $correct = 0;
        $wrong = 0;
        $unanswered = 0;
        $uncorrected = 0;

        foreach ($questions as $q) {
            $resultCode = $q['correct_result'] ?? 0;
            if ($resultCode === 1) {
                $correct++;
            } elseif ($resultCode === 2) {
                $wrong++;
            } elseif ($resultCode === 3) {
                $unanswered++;
            } else {
                $uncorrected++;
            }
        }

        $total = count($questions);
        $score = ($correct + $unanswered) > 0 ? round(($correct + $unanswered) / max($total, 1) * 100) : 0;

        // 调试日志：输出前3个题目的提取结果
        if ($total > 0) {
            $debugQuestions = array_slice($questions, 0, 3);
            Yii::info("百度批改数据提取结果: " . json_encode([
                'total' => $total,
                'debug' => array_map(function($q) {
                    return [
                        'num' => $q['num'],
                        'student_answer' => $q['student_answer'],
                        'correct_answer' => $q['correct_answer'],
                        'reason' => mb_substr($q['reason'] ?? '', 0, 50),
                        'is_correct' => $q['is_correct'],
                    ];
                }, $debugQuestions)
            ], JSON_UNESCAPED_UNICODE), 'tutor');
        }

        return [
            'success' => true,
            'api_type' => 'correct_edu',  // 标记使用的 API 类型
            'questions' => $questions,
            'summary' => [
                'total' => $total,
                'correct' => $correct,
                'wrong' => $wrong,
                'unanswered' => $unanswered,
                'uncorrected' => $uncorrected,
                'score' => $score,
            ],
            'raw_response' => $result,
        ];
    }

    /**
     * 获取学科名称
     *
     * @param string $code
     * @return string
     */
    private static function getSubjectName($code)
    {
        $subjects = [
            'chinese' => '语文',
            'math' => '数学',
            'english' => '英语',
            'physics' => '物理',
            'chemistry' => '化学',
            'biology' => '生物',
            'history' => '历史',
            'geography' => '地理',
            'politics' => '政治',
        ];

        return $subjects[$code] ?? $code;
    }

    /**
     * 获取题目类型名称
     *
     * @param int $type
     * @return string
     */
    private static function getQuestionTypeName($type)
    {
        $types = [
            0 => '未知',
            1 => '选择题',
            2 => '填空题',
            3 => '判断题',
            4 => '解答题',
            5 => '完形填空',
            6 => '阅读理解',
            7 => '作文',
        ];

        return $types[$type] ?? '未知';
    }

    /**
     * 阿里云 DashScope 试卷切题
     *
     * @param string $imageUrl
     * @param bool $struct
     * @param bool $extractImages
     * @return array
     * @throws Exception
     */
    private static function cutQuestionsDashscope($imageUrl, $struct = true, $extractImages = true)
    {
        $apiKey = self::getDashscopeApiKey();

        // 构建消息内容
        $content = [];
        
        // 如果是 base64 数据，转换为 data URL
        if (preg_match('/^[A-Za-z0-9+\/=]+$/', $imageUrl) || strpos($imageUrl, 'data:image') === 0) {
            if (strpos($imageUrl, 'data:') !== 0) {
                $imageUrl = 'data:image/jpeg;base64,' . $imageUrl;
            }
        }
        
        $content[] = ['type' => 'image_url', 'image_url' => ['url' => $imageUrl]];
        $content[] = ['type' => 'text', 'text' => '请识别这张试卷图片中的所有题目，返回每个题目的题号、题型、题目内容和正确答案。用JSON格式返回，格式如下：{"questions": [{"num": 1, "type": "选择题/填空题/解答题", "content": "题目内容", "answer": "正确答案"}]}'];

        $params = [
            'model' => 'qwen-vl-plus',
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $content
                ]
            ],
            'temperature' => 0.1
        ];

        // 使用 Guzzle 发送请求
        $client = new Client([
            'timeout' => 60,
            'verify' => false,
        ]);

        try {
            $response = $client->post(self::DASHSCOPE_ENDPOINT . self::DASHSCOPE_API_CUT_QUESTIONS, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json'
                ],
                'json' => $params
            ]);

            $body = $response->getBody()->getContents();
            $result = json_decode($body, true);

            if (isset($result['error'])) {
                throw new Exception('API错误: ' . ($result['error']['message'] ?? json_encode($result['error'])));
            }

            // 解析返回结果
            $content = $result['choices'][0]['message']['content'] ?? '';
            
            // 提取JSON
            $questions = [];
            if (preg_match('/\{[\s\S]*\}/', $content, $matches)) {
                $data = json_decode($matches[0], true);
                $questions = $data['questions'] ?? [];
            }

            return [
                'success' => true,
                'questions' => $questions,
                'raw_response' => $result
            ];
        } catch (GuzzleException $e) {
            throw new Exception('请求失败: ' . $e->getMessage());
        }
    }

    /**
     * 批改作业 - 使用视觉模型识别并批改
     *
     * @param string $imageUrl 图片URL或base64
     * @param string $subject 学科
     * @param int $gradeLevel 年级
     * @return array
     * @throws Exception
     */
    public static function correctHomework($imageUrl, $subject = 'math', $gradeLevel = 7)
    {
        $apiType = self::getApiType();

        if ($apiType === self::API_TYPE_BAIDU) {
            return self::correctHomeworkBaidu($imageUrl, $subject, $gradeLevel);
        } elseif ($apiType === self::API_TYPE_DASHSCOPE) {
            return self::correctHomeworkDashscope($imageUrl, $subject, $gradeLevel);
        }

        throw new Exception('EduTutor服务未配置，请先在设置中配置 API Key');
    }

    /**
     * 百度 AI 批改作业 - 使用原生 curl（参考 correct_edu_test.php）
     *
     * @param string $imageUrl
     * @param string $subject
     * @param int $gradeLevel
     * @return array
     * @throws Exception
     */
    private static function correctHomeworkBaidu($imageUrl, $subject = 'math', $gradeLevel = 7)
    {
        $accessToken = self::getBaiduAccessToken();

        // 提取 base64 数据（支持 HTTP URL、data URL、纯 base64）
        $base64Data = self::extractBase64($imageUrl);

        // ========================================
        // 1. 提交批改请求 (create_task)
        // ========================================
        $createUrl = self::BAIDU_CREATE_TASK_URL . '?access_token=' . $accessToken;

        $postData = json_encode([
            'image' => $base64Data,
            'only_split' => false,
        ]);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $createUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_0);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            throw new Exception('百度 API 请求失败，HTTP Code: ' . $httpCode . '，Response: ' . $response);
        }

        $result = json_decode($response, true);

        // 检查错误
        if (isset($result['error_code']) && $result['error_code'] !== 0 && $result['error_code'] !== '0') {
            $errorMsg = $result['error_msg'] ?? json_encode($result);
            if ($result['error_code'] == 216630) {
                throw new Exception('Access Token 无权访问此接口，请确认已开通智能作业批改服务');
            }
            throw new Exception('百度 API 错误: ' . $errorMsg);
        }

        // 如果直接返回了结果（同步模式）
        if (isset($result['imageResults'])) {
            return self::parseBaiduResult($result, true);
        }

        // 获取 task_id
        if (!isset($result['result']['task_id'])) {
            throw new Exception('百度 API 返回异常: ' . json_encode($result));
        }

        $taskId = $result['result']['task_id'];
        Yii::info("百度批改任务已创建，task_id: {$taskId}，开始轮询结果...", 'tutor');

        // ========================================
        // 2. 轮询获取结果 (get_result)
        // ========================================
        $getUrl = self::BAIDU_GET_RESULT_URL . '?access_token=' . $accessToken;
        $getPostData = json_encode(['task_id' => $taskId]);

        $maxPolls = 30;
        $pollInterval = 2;

        for ($i = 1; $i <= $maxPolls; $i++) {
            sleep($pollInterval);

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $getUrl);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_0);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $getPostData);

            $pollResponse = curl_exec($ch);
            $pollHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $pollResult = json_decode($pollResponse, true);

            $errCode = $pollResult['error_code'] ?? 'N/A';
            $errMsg = $pollResult['error_msg'] ?? '';
            $isFinished = $pollResult['isAllFinished'] ?? false;

            // 完成判断
            if ($isFinished) {
                Yii::info("批改完成，isAllFinished=true，解析结果...", 'tutor');
                return self::parseBaiduResult($pollResult, true);
            }

            // Pending 状态继续等待
            if ($errCode == 1 && $errMsg === 'Pending') {
                if ($i % 5 === 0) {
                    Yii::info("轮询中... 第{$i}次，task_id={$taskId}，Pending", 'tutor');
                }
                continue;
            }

            // error_code=0 且有 imageResults 也算完成
            if (($errCode == 0 || $errCode === '0') && !empty($pollResult['imageResults'])) {
                Yii::info("批改完成（imageResults已返回），解析结果...", 'tutor');
                return self::parseBaiduResult($pollResult, true);
            }

            // 其他错误
            if ($errCode != 1 && strval($errCode) != 'Pending' && $errCode !== 'Pending') {
                throw new Exception('获取批改结果失败: ' . ($errMsg ?: json_encode($pollResult)));
            }
        }

        throw new Exception('获取批改结果超时（已等待' . ($maxPolls * $pollInterval) . '秒）');
    }

    /**
     * 阿里云 DashScope 批改作业
     *
     * @param string $imageUrl
     * @param string $subject
     * @param int $gradeLevel
     * @return array
     * @throws Exception
     */
    private static function correctHomeworkDashscope($imageUrl, $subject = 'math', $gradeLevel = 7)
    {
        $apiKey = self::getDashscopeApiKey();

        // 转换图片格式
        if (preg_match('/^[A-Za-z0-9+\/=]+$/', $imageUrl) || strpos($imageUrl, 'data:image') === 0) {
            if (strpos($imageUrl, 'data:') !== 0) {
                $imageUrl = 'data:image/jpeg;base64,' . $imageUrl;
            }
        }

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
                "请以JSON格式返回结果：{\"questions\": [{\"num\": 1, \"student_answer\": \"学生答案\", \"is_correct\": true/false, \"correct_answer\": \"正确答案\", \"solution\": \"解题思路\"}]}",
            'chinese' => "你是一位专业的语文老师。请批改这张{$grade}语文作业图片。",
            'english' => "You are a professional English teacher. Please grade this {$grade} English homework."
        ];
        $prompt = $prompts[$subject] ?? $prompts['math'];

        $content = [
            ['type' => 'image_url', 'image_url' => ['url' => $imageUrl]],
            ['type' => 'text', 'text' => $prompt]
        ];

        $params = [
            'model' => 'qwen-vl-plus',
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $content
                ]
            ],
            'temperature' => 0.1
        ];

        $client = new Client([
            'timeout' => 60,
            'verify' => false,
        ]);

        try {
            $response = $client->post(self::DASHSCOPE_ENDPOINT . self::DASHSCOPE_API_CUT_QUESTIONS, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json'
                ],
                'json' => $params
            ]);

            $body = $response->getBody()->getContents();
            $result = json_decode($body, true);

            if (isset($result['error'])) {
                throw new Exception('API错误: ' . ($result['error']['message'] ?? json_encode($result['error'])));
            }

            // 解析返回结果
            $content = $result['choices'][0]['message']['content'] ?? '';
            
            $questions = [];
            if (preg_match('/\{[\s\S]*\}/', $content, $matches)) {
                $data = json_decode($matches[0], true);
                $questions = $data['questions'] ?? [];
            }

            // 计算统计
            $correct = 0;
            $wrong = 0;
            foreach ($questions as $q) {
                if ($q['is_correct'] ?? false) {
                    $correct++;
                } else {
                    $wrong++;
                }
            }

            return [
                'success' => true,
                'summary' => [
                    'total' => count($questions),
                    'correct' => $correct,
                    'wrong' => $wrong,
                    'score' => $correct > 0 ? round($correct / count($questions) * 100) : 0
                ],
                'questions' => $questions,
                'raw_response' => $result
            ];
        } catch (GuzzleException $e) {
            throw new Exception('请求失败: ' . $e->getMessage());
        }
    }

    /**
     * 解题辅导 - 获取题目解答
     *
     * @param string|array $content 内容
     * @param int $grade 年级
     * @param string $subject 学科
     * @return array
     * @throws Exception
     */
    public static function answer($content, $grade = 8, $subject = '数学')
    {
        // 暂时使用 DashScope 进行解答
        $apiKey = self::getDashscopeApiKey();

        if (empty($apiKey)) {
            throw new Exception('解题辅导需要配置 DashScope API Key');
        }

        // 构建消息内容
        $messageContent = [];
        if (is_string($content)) {
            $messageContent[] = ['type' => 'text', 'text' => $content];
        } elseif (is_array($content)) {
            foreach ($content as $item) {
                if (isset($item['image'])) {
                    $img = $item['image'];
                    if (preg_match('/^[A-Za-z0-9+\/=]+$/', $img) || strpos($img, 'data:image') === 0) {
                        if (strpos($img, 'data:') !== 0) {
                            $img = 'data:image/jpeg;base64,' . $img;
                        }
                    }
                    $messageContent[] = ['type' => 'image_url', 'image_url' => ['url' => $img]];
                }
                if (isset($item['text'])) {
                    $messageContent[] = ['type' => 'text', 'text' => $item['text']];
                }
            }
        }

        $params = [
            'model' => 'qwen-vl-plus',
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $messageContent
                ]
            ]
        ];

        $client = new Client([
            'timeout' => 120,
            'verify' => false,
        ]);

        try {
            $response = $client->post(self::DASHSCOPE_ENDPOINT . self::DASHSCOPE_API_CUT_QUESTIONS, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json'
                ],
                'json' => $params
            ]);

            $body = $response->getBody()->getContents();
            $result = json_decode($body, true);

            if (isset($result['error'])) {
                throw new Exception('API错误: ' . ($result['error']['message'] ?? json_encode($result['error'])));
            }

            return [
                'success' => true,
                'answer' => $result['choices'][0]['message']['content'] ?? '',
                'raw' => $result
            ];
        } catch (GuzzleException $e) {
            throw new Exception('请求失败: ' . $e->getMessage());
        }
    }

    /**
     * Complete Homework Analysis - Comprehensive analysis using three APIs
     *
     * Flow:
     * 1. paper_cut_edu - Get question structure (stem, options, answer, reference answer)
     * 2. doc_analysis_edu - Get original text (distinguish handwriting/print)
     * 3. correct_edu - Get grading results (correct/wrong/unanswered)
     * 4. Comprehensive analysis: integrate data from three APIs
     *
     * @param string $imageUrl Image URL or base64
     * @param string $subject Subject
     * @param int $gradeLevel Grade level
     * @param string $imagePath Original image path
     * @return array
     * @throws Exception
     */
    public static function analyzeHomework($imageUrl, $subject = 'math', $gradeLevel = 7, $imagePath = '')
    {
        $apiType = self::getApiType();

        if ($apiType !== self::API_TYPE_BAIDU) {
            throw new Exception('Complete homework analysis only supports Baidu AI API');
        }

        $paperCutResult = null;
        $docAnalysisResult = null;
        $correctResult = null;
        $qianfanResult = null;

        // ============================================================
        // 1. 试卷切题 API (paper_cut_edu) - 获取题目结构
        // ============================================================
        $paperCutRawResponse = null;
        try {
            // 使用 cutQuestions 方法代替不存在的 paperCutAnalyze
            $paperCutResult = self::cutQuestions($imageUrl, true, false);
            $questionCount = count($paperCutResult['questions'] ?? []);
            Yii::info("Paper cut completed, {$questionCount} questions recognized", 'tutor');
        } catch (\Exception $e) {
            Yii::warning('Paper cut failed: ' . $e->getMessage(), 'tutor');
            // 即使失败也要保存原始响应数据（用于调试）
            $paperCutRawResponse = ['error' => true, 'message' => $e->getMessage()];
            $paperCutResult = ['success' => false, 'questions' => [], 'all_elements' => [], 'raw_result' => $paperCutRawResponse];
        }

        // ============================================================
        // 2. 文档分析 API (doc_analysis_edu) - 识别印刷体题干
        // 使用 cutQuestions 返回的 all_elements 作为文档分析结果
        // ============================================================
        $docAnalysisRawResponse = null;
        try {
            // cutQuestions 返回的 all_elements 包含印刷体和手写体文本
            $docAnalysisResult = [
                'success' => true,
                'all_lines' => $paperCutResult['all_elements'] ?? [],
                'print_lines' => [],  // 从 all_elements 中过滤
                'handwriting_lines' => [], // 从 all_elements 中过滤
                'raw_result' => $paperCutResult['raw_result'] ?? null,
            ];
            Yii::info("Document analysis completed (using cutQuestions data)", 'tutor');
        } catch (\Exception $e) {
            Yii::warning('Document analysis failed: ' . $e->getMessage(), 'tutor');
            // 即使失败也要保存原始响应数据（用于调试）
            $docAnalysisRawResponse = ['error' => true, 'message' => $e->getMessage()];
            $docAnalysisResult = ['success' => false, 'all_lines' => [], 'print_lines' => [], 'handwriting_lines' => [], 'raw_result' => $docAnalysisRawResponse];
        }

        // ============================================================
        // 3. 智能作业批改 API (correct_edu) - 获取学生答案和对错判断
        // ============================================================
        $correctRawResponse = null;
        try {
            $correctResult = self::correctHomeworkBaidu($imageUrl, $subject, $gradeLevel);
            $correctCount = count($correctResult['questions'] ?? []);
            Yii::info("Grading completed, {$correctCount} questions (correct_edu API)", 'tutor');
        } catch (\Exception $e) {
            Yii::warning('Grading failed: ' . $e->getMessage(), 'tutor');
            // 即使失败也要保存原始响应数据（用于调试）
            $correctRawResponse = ['error' => true, 'message' => $e->getMessage()];
            $correctResult = ['success' => false, 'questions' => [], 'raw_result' => $correctRawResponse];
        }

        // ============================================================
        // 4. 千帆大模型 API - 补充解题思路和分析
        // ============================================================
        try {
            // 先进行综合分析得到题目基本信息
            $tempMerged = self::comprehensiveAnalyze($paperCutResult, $docAnalysisResult, $correctResult);
            if (!empty($tempMerged)) {
                $qianfanResult = self::generateQianfanAnalysis($tempMerged, $subject, $gradeLevel);
                Yii::info("Qianfan analysis completed", 'tutor');
            }
        } catch (\Exception $e) {
            Yii::warning('Qianfan analysis failed: ' . $e->getMessage(), 'tutor');
            $qianfanResult = ['success' => false, 'analysis' => []];
        }

        // ============================================================
        // 5. 综合分析：融合四个数据源
        // ============================================================
        $mergedQuestions = self::comprehensiveAnalyze(
            $paperCutResult,
            $docAnalysisResult,
            $correctResult,
            $qianfanResult
        );

        // 6. 填充解题思路（从千帆分析结果中获取）
        foreach ($mergedQuestions as $index => &$q) {
            // 如果没有解题思路，生成默认的
            if (empty($q['reason'])) {
                $resultCode = $q['correct_result'] ?? 0;
                if ($resultCode === 1) {
                    $q['reason'] = 'Correct';
                } elseif ($resultCode === 2) {
                    $q['reason'] = 'Wrong';
                } elseif ($resultCode === 3) {
                    $q['reason'] = 'Unanswered';
                } else {
                    $q['reason'] = 'Not graded';
                }
            }
            
            // 如果有千帆分析结果，补充解题思路
            if (!empty($qianfanResult['analysis'][$index]['analysis'])) {
                $q['ai_analysis'] = $qianfanResult['analysis'][$index]['analysis'];
            }
        }
        unset($q);

        // 7. 计算统计
        $correct = 0;
        $wrong = 0;
        $unanswered = 0;
        $uncorrected = 0;
        $totalScore = 0;
        $earnedScore = 0;

        foreach ($mergedQuestions as $q) {
            $resultCode = $q['correct_result'] ?? 0;
            $questionScore = intval($q['score'] ?? 0);
            
            $totalScore += $questionScore;
            
            if ($resultCode === 1) {
                $correct++;
                $earnedScore += $questionScore;
            } elseif ($resultCode === 2) {
                $wrong++;
            } elseif ($resultCode === 3) {
                $unanswered++;
            } else {
                $uncorrected++;
            }
        }

        $total = count($mergedQuestions);
        $score = ($correct + $unanswered) > 0 && $total > 0
            ? round(($correct + $unanswered) / $total * 100)
            : 0;

        // 8. 生成批改图片（使用 correct_edu 的 handwritingArea 坐标）
        $correctedImageUrl = '';
        if (!empty($imagePath) && file_exists($imagePath) && !empty($mergedQuestions)) {
            try {
                $correctedImageUrl = self::drawCorrectionMark($imagePath, $mergedQuestions, $score, $correct, $wrong);
                Yii::info("Correction image generated: {$correctedImageUrl}", 'tutor');
            } catch (\Exception $e) {
                Yii::warning("Failed to generate correction image: " . $e->getMessage(), 'tutor');
            }
        }

        // 检查核心 API 是否成功
        $paperCutSuccess = $paperCutResult['success'] ?? false;
        $docAnalysisSuccess = $docAnalysisResult['success'] ?? false;
        $correctSuccess = $correctResult['success'] ?? false;
        
        // 如果所有核心 API 都失败，返回失败状态
        $allFailed = !$paperCutSuccess && !$docAnalysisSuccess && !$correctSuccess;
        
        return [
            'success' => !$allFailed,  // 只有至少有一个核心 API 成功时才返回 true
            'paper_cut_success' => $paperCutSuccess,
            'doc_analysis_success' => $docAnalysisSuccess,
            'correct_success' => $correctSuccess,
            'qianfan_success' => $qianfanResult['success'] ?? false,
            'all_api_failed' => $allFailed,  // 标记所有 API 都失败
            'corrected_image_url' => $correctedImageUrl,
            'questions' => $mergedQuestions,
            'paper_cut' => [
                'all_elements' => $paperCutResult['all_elements'] ?? [],
                'structure' => $paperCutResult['structure'] ?? [],
            ],
            'doc_analysis' => [
                'all_lines' => $docAnalysisResult['all_lines'] ?? [],
                'print_lines' => $docAnalysisResult['print_lines'] ?? [],
                'handwriting_lines' => $docAnalysisResult['handwriting_lines'] ?? [],
            ],
            'correct_result' => $correctResult,
            'qianfan_result' => $qianfanResult,
            'summary' => [
                'total' => $total,
                'total_score' => $totalScore,
                'earned_score' => $earnedScore,
                'correct' => $correct,
                'wrong' => $wrong,
                'unanswered' => $unanswered,
                'uncorrected' => $uncorrected,
                'score' => $score,
                'cut_api' => 'paper_cut_edu',
                'doc_api' => 'doc_analysis_edu',
                'correct_api' => $correctResult['api_type'] ?? 'none',
                'qianfan_api' => $qianfanResult['success'] ? 'qianfan_v2' : 'none',
            ],
            // 原始API返回数据
            'raw_paper_cut' => $paperCutResult['raw_result'] ?? null,
            'raw_doc_analysis' => $docAnalysisResult['raw_result'] ?? null,
            'raw_correct' => $correctResult['raw_result'] ?? null,
            'raw_qianfan' => $qianfanResult['raw_response'] ?? null,
        ];
    }
    
    /**
     * 使用千帆大模型分析题目，补充解题思路
     * 
     * @param array $questions 合并后的题目列表
     * @param string $subject 科目
     * @param int $gradeLevel 年级
     * @return array 千帆分析结果
     */
    private static function generateQianfanAnalysis($questions, $subject, $gradeLevel)
    {
        if (empty($questions)) {
            return ['success' => false, 'analysis' => []];
        }
        
        try {
            $qianfan = new QianfanService();
            
            $subjectMap = [
                'chinese' => '语文', 'math' => '数学', 'english' => '英语',
                'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            ];
            $subjectName = $subjectMap[$subject] ?? $subject;
            
            // 准备题目信息
            $questionInfo = [];
            foreach ($questions as $idx => $q) {
                $questionInfo[] = sprintf(
                    "题目%d: %s\n学生答案: %s\n正确答案: %s\n对错: %s",
                    $idx + 1,
                    mb_substr($q['stem'] ?? $q['content'] ?? '', 0, 100),
                    $q['student_answer'] ?? '无',
                    $q['correct_answer'] ?? '未知',
                    ($q['is_correct'] ?? false) ? '正确' : '错误'
                );
            }
            
            $systemPrompt = <<<PROMPT
你是一名专业的{$subjectName}老师，负责分析学生的作业情况。
请根据学生的答题情况，为答错的题目提供解题思路和分析。
PROMPT;
            
            $userPrompt = "学生答题情况（共" . count($questions) . "题）：\n\n" . implode("\n\n", $questionInfo) . "\n\n请为答错的题目提供解题思路，格式为JSON数组：\n[{\"question_num\": 1, \"analysis\": \"解题思路...\"}, ...]";
            
            $response = $qianfan->chat([
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ], 'ernie-4.0-8k-latest', 0.3);
            
            // 解析JSON响应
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
            Yii::warning('千帆大模型分析失败: ' . $e->getMessage(), 'tutor');
            return ['success' => false, 'analysis' => [], 'error' => $e->getMessage()];
        }
    }

    /**
     * 试卷切题分析 - 使用 paper_cut_edu 接口
     * 
     * 识别试卷结构，提取：
     * - 题干 (stem_text)
     * - 选项 (option_text)
     * - 答案 (answer_text)
     * - 参考答案 (interpretation_text)
     * - 题目类型（选择题/判断题/填空题/问答题）
     *
     * @param string $imageUrl 图片URL或base64
     * @return array
     * @throws Exception
     */
    public static function paperCutAnalyze($imageUrl)
    {
        $accessToken = self::getBaiduAccessToken();

        // 提取 base64 数据（支持 HTTP URL、data URL、纯 base64）
        $base64Data = self::extractBase64($imageUrl);

        $client = new Client([
            'timeout' => 30,
            'verify' => false,
        ]);

        try {
            // paper_cut_edu 接口 - 使用 x-www-form-urlencoded 格式
            $response = $client->post(self::BAIDU_PAPER_CUT_URL . '?access_token=' . $accessToken, [
                'form_params' => [
                    'image' => $base64Data,
                    'language_type' => 'CHN_ENG',      // 中英文
                    'detect_direction' => 'true',       // 检测图像朝向
                    'words_type' => 'handprint_mix',   // 手写印刷混排
                    'splice_text' => 'true',           // 拼接题目元素每行的文本信息
                    'enhance' => 'false',              // 不开启图像矫正与增强
                ],
                'timeout' => 120,
            ]);

            $body = $response->getBody()->getContents();
            $result = json_decode($body, true);

            if (isset($result['error_code']) && $result['error_code'] !== 0 && $result['error_code'] !== '0') {
                throw new Exception('试卷切题 API 错误: ' . ($result['error_msg'] ?? json_encode($result)));
            }

            return self::parsePaperCutForAnalyze($result);

        } catch (GuzzleException $e) {
            throw new Exception('试卷切题请求失败: ' . $e->getMessage());
        }
    }

    /**
     * 解析 paper_cut_edu 结果，用于分析模式
     * 
     * 提取完整的题目结构和元素信息
     *
     * @param array $result
     * @return array
     */
    public static function parsePaperCutForAnalyze($result)
    {
        $questions = [];
        $allElements = [];
        $structure = [];

        $qusResults = $result['qus_result'] ?? [];
        
        // 题目类型映射
        $typeMap = [
            0 => '选择题',
            1 => '判断题',
            2 => '填空题',
            3 => '问答题',
            4 => '其他',
        ];
        
        // 元素类型映射
        $elemTypeNames = [
            0 => '题干',
            1 => '子题',
            2 => '答案',
            3 => '选项',
            4 => '配图',
            5 => '参考答案',
        ];

        foreach ($qusResults as $index => $item) {
            // 题目类型
            $qusType = $item['qus_type'] ?? 4;
            $typeName = $typeMap[$qusType] ?? '其他';
            
            // 题目置信度
            $probability = $item['qus_probability'] ?? 0;
            
            // 提取元素文本信息（使用 splice_text=true 拼接后的结果）
            $elemText = $item['elem_text'] ?? [];
            $stemText = $elemText['stem_text'] ?? '';           // 题干
            $subqusText = $elemText['subqus_text'] ?? '';        // 子题
            $answerText = $elemText['answer_text'] ?? '';        // 学生答案
            $optionText = $elemText['option_text'] ?? '';        // 选项
            $interpretationText = $elemText['interpretation_text'] ?? ''; // 参考答案
            
            // 题目位置（从 qus_location.points[0] 提取 x, y 坐标，用于排序）
            $location = $item['qus_location'] ?? [];
            $locationX = 0;
            $locationY = 0;
            if (!empty($location) && isset($location['points']) && isset($location['points'][0])) {
                $firstPoint = $location['points'][0];
                $locationX = $firstPoint['x'] ?? 0;
                $locationY = $firstPoint['y'] ?? 0;
            }
            // 保存简化后的位置信息（用于排序）
            $locationForSort = [
                'x' => $locationX,
                'y' => $locationY,
                'points' => $location['points'] ?? [],
            ];
            
            // 构建完整题目内容
            $content = $stemText;
            if (!empty($subqusText)) {
                $content .= "\n" . $subqusText;
            }

            // 收集所有元素详情（用于后续关联）
            $elements = [];
            $elemDetails = $item['qus_element'] ?? [];
            foreach ($elemDetails as $elem) {
                $elemType = $elem['elem_type'] ?? 0;
                $elemTypeName = $elemTypeNames[$elemType] ?? '其他';
                
                // 提取文本行
                $words = [];
                $wordInfos = $elem['elem_word'] ?? [];
                foreach ($wordInfos as $wordInfo) {
                    $wordText = $wordInfo['word'] ?? '';
                    $wordType = $wordInfo['word_type'] ?? 'print'; // handwriting / print
                    
                    $words[] = [
                        'text' => $wordText,
                        'type' => $wordType,  // handwriting(手写) / print(印刷)
                        'location' => $wordInfo['word_location'] ?? [],
                    ];
                    
                    // 收集所有元素行
                    $allElements[] = [
                        'question_num' => $index + 1,
                        'elem_type' => $elemType,
                        'elem_type_name' => $elemTypeName,
                        'text' => $wordText,
                        'word_type' => $wordType,
                        'location' => $wordInfo['word_location'] ?? [],
                    ];
                }
                
                $elements[] = [
                    'type' => $elemTypeName,
                    'type_code' => $elemType,
                    'probability' => $elem['elem_probability'] ?? 0,
                    'location' => $elem['elem_location'] ?? [],
                    'words' => $words,
                    'combined_text' => implode('', array_column($words, 'text')),
                ];
            }

            // 按元素类型分类存储，便于前端展示
            $structuredElements = [
                'stem' => '',      // 题干
                'options' => [],   // 选项列表
                'answer' => '',     // 学生答案
                'reference' => '',  // 参考答案
                'sub_questions' => [], // 子题
            ];
            
            foreach ($elements as $elem) {
                switch ($elem['type_code']) {
                    case 0: // 题干
                        $structuredElements['stem'] = $elem['combined_text'];
                        break;
                    case 1: // 子题
                        $structuredElements['sub_questions'][] = $elem['combined_text'];
                        break;
                    case 2: // 答案
                        $structuredElements['answer'] = $elem['combined_text'];
                        break;
                    case 3: // 选项
                        $structuredElements['options'][] = $elem['combined_text'];
                        break;
                    case 5: // 参考答案
                        $structuredElements['reference'] = $elem['combined_text'];
                        break;
                }
            }

            // 题目元素详情
            $questionElements = [
                'num' => $index + 1,
                'type' => $typeName,
                'type_code' => $qusType,
                'probability' => round($probability, 2),
                'content' => $content,
                'stem' => $stemText,
                'options' => $optionText,
                'options_array' => $structuredElements['options'],
                'student_answer' => $answerText,      // 学生作答（手写体）
                'reference_answer' => $interpretationText, // 参考答案（印刷体）
                'location' => $locationForSort,      // 使用包含 x, y 的位置信息
                'elements' => $elements,
                'structured' => $structuredElements,
            ];
            
            $questions[] = $questionElements;
            $structure[] = [
                'num' => $index + 1,
                'type' => $typeName,
                'stem_preview' => mb_substr($stemText, 0, 50) . (mb_strlen($stemText) > 50 ? '...' : ''),
                'options_preview' => !empty($structuredElements['options']) ? implode(' | ', $structuredElements['options']) : '',
                'has_reference' => !empty($interpretationText),
            ];
        }
        
        // 试卷图片信息
        $figures = $result['qus_figure'] ?? [];
        $figureCount = count($figures);
        
        return [
            'success' => true,
            'api_type' => 'paper_cut_edu',
            'questions' => $questions,
            'all_elements' => $allElements,
            'structure' => $structure,
            'summary' => [
                'total' => count($questions),
                'choice' => 0,
                'true_false' => 0,
                'fill_blank' => 0,
                'essay' => 0,
                'other' => count($questions),
                'figure_count' => $figureCount,
            ],
            'raw_result' => $result,  // 原始API响应，供 DataFusionService 保存
        ];
    }

    /**
     * 合并 paper_cut_edu 切题结果和 correct_edu 批改结果
     * 
     * @param array $cutQuestions 切题结果
     * @param array $correctQuestions 批改结果
     * @return array 合并后的题目列表
     */
    private static function mergePaperCutWithCorrection($cutQuestions, $correctQuestions)
    {
        $merged = [];
        
        // 建立位置索引，用于关联
        // 策略：按顺序匹配，同时考虑位置重叠
        
        foreach ($cutQuestions as $cutQ) {
            $cutNum = $cutQ['num'];
            $cutLocation = $cutQ['location'] ?? [];
            // location 现在包含 x 和 y 坐标（修复后）
            $cutTop = $cutLocation['y'] ?? $cutLocation['top'] ?? 0;
            $cutLeft = $cutLocation['x'] ?? $cutLocation['left'] ?? 0;
            
            // 查找最匹配的批改题目
            $bestMatch = null;
            $bestDistance = PHP_INT_MAX;
            
            foreach ($correctQuestions as $correctQ) {
                $correctLocation = $correctQ['location'] ?? [];
                $correctTop = $correctLocation['y'] ?? $correctLocation['top'] ?? 0;
                $correctLeft = $correctLocation['x'] ?? $correctLocation['left'] ?? 0;
                
                // 计算位置距离（简化版：只用 top 坐标）
                $distance = abs($cutTop - $correctTop);
                
                // 同一道题的位置应该很接近（容差 100 像素）
                if ($distance < 100 && $distance < $bestDistance) {
                    $bestDistance = $distance;
                    $bestMatch = $correctQ;
                }
            }
            
            // 构建合并后的题目
            $mergedQ = [
                'num' => $cutNum,
                'type' => $cutQ['type'] ?? '未知',
                'type_code' => $cutQ['type_code'] ?? 0,
                'probability' => $cutQ['probability'] ?? 0,
                
                // 切题结构
                'stem' => $cutQ['stem'] ?? '',
                'options' => $cutQ['options'] ?? '',
                'options_array' => $cutQ['options_array'] ?? [],
                'structured' => $cutQ['structured'] ?? [],
                
                // 参考答案（来自 paper_cut_edu 的 interpretation_text）
                'reference_answer' => $cutQ['reference_answer'] ?? '',
                
                // 批改结果
                'correct_result' => $bestMatch['correct_result'] ?? 0,
                'is_correct' => $bestMatch['is_correct'] ?? null,
                'reason' => $bestMatch['reason'] ?? '',
                
                // 学生答案（优先使用批改结果的，补充切题的）
                'student_answer' => $bestMatch['student_answer'] ?? $cutQ['student_answer'] ?? '',
                
                // 如果批改结果没有正确答案，尝试使用 paper_cut_edu 的参考答案
                'correct_answer' => $bestMatch['correct_answer'] ?? $cutQ['reference_answer'] ?? '',
                
                // 元素详情
                'elements' => $cutQ['elements'] ?? [],
                
                // 位置信息（优先使用批改结果的 handwritingArea）
                'location' => $bestMatch['location'] ?? $cutLocation,
                'crop_url' => $bestMatch['crop_url'] ?? '',
                
                // 来源标记
                'from_paper_cut' => true,
                'from_correct' => ($bestMatch !== null),
            ];
            
            $merged[] = $mergedQ;
        }
        
        // 如果切题数量少于批改数量，补充未匹配的批改题目
        if (count($correctQuestions) > count($cutQuestions)) {
            $cutNums = array_column($cutQuestions, 'num');
            foreach ($correctQuestions as $correctQ) {
                // 检查是否已匹配
                $matched = false;
                foreach ($merged as $m) {
                    if (($m['crop_url'] ?? '') === ($correctQ['crop_url'] ?? '')) {
                        $matched = true;
                        break;
                    }
                }
                
                if (!$matched) {
                    // 这道批改题目没有对应的切题结果
                    $merged[] = [
                        'num' => count($merged) + 1,
                        'type' => $correctQ['type'] ?? '未知',
                        'type_code' => $correctQ['type_code'] ?? 0,
                        'probability' => 0,
                        'stem' => $correctQ['content'] ?? '',
                        'options' => '',
                        'options_array' => [],
                        'structured' => [],
                        'reference_answer' => '',
                        'correct_result' => $correctQ['correct_result'] ?? 0,
                        'is_correct' => $correctQ['is_correct'] ?? null,
                        'reason' => $correctQ['reason'] ?? '',
                        'student_answer' => $correctQ['student_answer'] ?? '',
                        'correct_answer' => $correctQ['correct_answer'] ?? '',
                        'elements' => [],
                        'location' => $correctQ['location'] ?? [],
                        'crop_url' => $correctQ['crop_url'] ?? '',
                        'from_paper_cut' => false,
                        'from_correct' => true,
                    ];
                }
            }
        }
        
        return $merged;
    }

    /**
     * 以批改结果为主，合并切题结果
     * 
     * 优先使用 correctQuestions（批改结果），因为它包含完整的批改信息
     * 如果有切题结果，尝试补充题目内容信息
     *
     * @param array $correctQuestions 批改结果
     * @param array $cutQuestions 切题结果
     * @return array 合并后的题目列表
     */
    private static function mergeCorrectWithPaperCut($correctQuestions, $cutQuestions)
    {
        // 构建切题结果的位置索引，用于匹配题干
        $cutIndex = self::buildCutQuestionIndex($cutQuestions);
        
        $merged = [];
        
        foreach ($correctQuestions as $idx => $q) {
            // 尝试从切题结果中获取题干
            $stem = $q['content'] ?? '';
            $correctAnswer = $q['correct_answer'] ?? '';
            
            // 使用位置信息匹配切题结果
            $location = $q['location'] ?? [];
            if (!empty($location) && !empty($cutIndex)) {
                $left = $location['left'] ?? 0;
                $top = $location['top'] ?? 0;
                
                // 查找最接近的切题结果
                $bestMatch = null;
                $bestDist = PHP_INT_MAX;
                foreach ($cutIndex as $cutQ) {
                    $cutLoc = $cutQ['location'] ?? [];
                    $cutLeft = $cutLoc['left'] ?? 0;
                    $cutTop = $cutLoc['top'] ?? 0;
                    
                    // 计算距离（水平和垂直距离）
                    $dist = abs($left - $cutLeft) + abs($top - $cutTop) * 2; // 垂直距离权重更大
                    
                    if ($dist < $bestDist) {
                        $bestDist = $dist;
                        $bestMatch = $cutQ;
                    }
                }
                
                // 如果找到匹配且距离在可接受范围内
                if ($bestMatch && $bestDist < 500) {
                    if (!empty($bestMatch['stem']) && empty($stem)) {
                        $stem = $bestMatch['stem'];
                    }
                    if (!empty($bestMatch['correct_answer']) && empty($correctAnswer)) {
                        $correctAnswer = $bestMatch['correct_answer'];
                    }
                }
            }
            
            // 尝试从 reason 中提取正确答案（如果仍然为空）
            if (empty($correctAnswer) && !empty($q['reason'])) {
                $reason = $q['reason'];
                
                // 匹配 "正确答案为XX" 或 "正确结果为XX"（排除"一致"、"不符"等结尾词）
                if (preg_match('/正确(?:答案|结果)(?:为|:|:：|\s*)([^\s，。；;]+?)(?:，|。|$)/u', $reason, $matches)) {
                    $extracted = trim($matches[1]);
                    // 排除 "一致"、"不符" 等无效答案
                    if (!in_array($extracted, ['一致', '不符', '错误', '正确'])) {
                        $correctAnswer = $extracted;
                    }
                }
                // 匹配 "应为([A-Z])" 格式（选择题）
                elseif (preg_match('/应为([A-Z])/u', $reason, $matches)) {
                    $correctAnswer = trim($matches[1]);
                }
            }
            
            $merged[] = [
                'num' => $idx + 1,
                'type' => $q['type'] ?? '未知',
                'type_code' => $q['type_code'] ?? 0,
                'content' => $stem ?: ($q['content'] ?? ''),
                'stem' => $stem ?: ($q['content'] ?? ''),
                
                // 批改核心信息
                'correct_result' => $q['correct_result'] ?? 0,
                'is_correct' => $q['is_correct'] ?? null,
                'reason' => $q['reason'] ?? '',
                'student_answer' => $q['student_answer'] ?? '',
                'correct_answer' => $correctAnswer,
                
                // 位置信息
                'location' => $q['location'] ?? [],
                'crop_url' => $q['crop_url'] ?? '',
                
                // 来源标记
                'from_paper_cut' => !empty($stem),
                'from_correct' => true,
            ];
        }
        
        return $merged;
    }
    
    /**
     * 构建切题结果索引，方便快速匹配
     * 
     * @param array $cutQuestions
     * @return array
     */
    private static function buildCutQuestionIndex($cutQuestions)
    {
        $index = [];
        
        foreach ($cutQuestions as $q) {
            // 提取题干
            $stem = $q['content'] ?? $q['stem'] ?? '';
            if (empty($stem)) {
                // 尝试从 elem_text 中获取
                $elemText = $q['elem_text'] ?? [];
                $stem = $elemText['stem_text'] ?? '';
            }
            
            // 提取正确答案
            $correctAnswer = '';
            if (!empty($q['answer_text'])) {
                $correctAnswer = $q['answer_text'];
            } elseif (!empty($q['elem_text']['answer_text'])) {
                $correctAnswer = $q['elem_text']['answer_text'];
            }
            
            // 解析位置信息
            $location = $q['location'] ?? [];
            $location = self::normalizeLocation($location);
            
            $index[] = [
                'location' => $location,
                'stem' => $stem,
                'correct_answer' => $correctAnswer,
            ];
        }
        
        return $index;
    }
    
    /**
     * 标准化位置信息
     * 
     * 百度 API 返回的位置格式可能是：
     * - {"left":240,"top":756,"width":1296,"height":112} (正确格式)
     * - {"points":[{"x":240,"y":756},...]} (points格式)
     * 
     * @param array $location
     * @return array
     */
    private static function normalizeLocation($location)
    {
        // 如果是标准格式，直接返回
        if (isset($location['left']) && isset($location['top'])) {
            return $location;
        }
        
        // 如果是 points 格式，转换为标准格式
        if (isset($location['points']) && is_array($location['points'])) {
            $points = $location['points'];
            if (count($points) >= 2) {
                $left = $points[0]['x'] ?? 0;
                $top = $points[0]['y'] ?? 0;
                $right = $points[2]['x'] ?? $points[1]['x'] ?? $left;
                $bottom = $points[2]['y'] ?? $points[1]['y'] ?? $top;
                
                return [
                    'left' => $left,
                    'top' => $top,
                    'width' => max(0, $right - $left),
                    'height' => max(0, $bottom - $top),
                ];
            }
        }
        
        return $location;
    }

    /**
     * 从 doc_analysis 结果构建简单题目列表
     * 
     * 当批改接口失败时，使用文档分析结果构建题目列表
     *
     * @param array $docResult
     * @return array
     */
    private static function buildQuestionsFromDocAnalysis($docResult)
    {
        $questions = [];
        $allLines = $docResult['all_lines'] ?? [];
        $handwritingLines = $docResult['handwriting_lines'] ?? [];
        $printLines = $docResult['print_lines'] ?? [];

        // 按位置分组：同一垂直区域的印刷体和手写体组成一道题
        $questionGroups = [];
        $currentGroup = null;
        $lastTop = 0;

        foreach ($allLines as $line) {
            $top = $line['top'];

            // 新的垂直区域（间距超过50像素）
            if ($lastTop > 0 && abs($top - $lastTop) > 50) {
                $currentGroup = null;
            }

            if ($currentGroup === null) {
                $currentGroup = [
                    'print_texts' => [],
                    'handwriting_texts' => [],
                    'locations' => [],
                ];
                $questionGroups[] = &$currentGroup;
            }

            $currentGroup['locations'][] = $line['location'] ?? [];
            if ($line['is_handwriting']) {
                $currentGroup['handwriting_texts'][] = $line['text'];
            } else {
                $currentGroup['print_texts'][] = $line['text'];
            }

            $lastTop = $top;
        }

        // 构建题目列表
        foreach ($questionGroups as $index => $group) {
            if (empty($group['print_texts']) && empty($group['handwriting_texts'])) {
                continue;
            }

            $location = $group['locations'][0] ?? [];
            $questionText = implode(' ', $group['print_texts']);
            $studentAnswer = implode(' ', $group['handwriting_texts']);

            // 尝试从印刷体中识别题号
            $num = $index + 1;
            foreach ($group['print_texts'] as $text) {
                if (preg_match('/^[\d]+[\.、．]?$/', trim($text))) {
                    $num = intval(trim($text));
                    break;
                }
            }

            $questions[] = [
                'num' => $num,
                'type' => '未知',
                'content' => $questionText,
                'student_answer' => $studentAnswer,
                'correct_answer' => '',  // 批改接口失败时无法获取正确答案
                'is_correct' => null,    // 未批改
                'reason' => '仅文档分析，未批改',
                'location' => $location,
                'doc_analysis_only' => true,
            ];
        }

        return $questions;
    }

    /**
     * 测试连接
     *
     * @return array
     */
    public static function testConnection()
    {
        $apiType = self::getApiType();

        if ($apiType === self::API_TYPE_BAIDU) {
            try {
                $token = self::getBaiduAccessToken();
                return [
                    'success' => true,
                    'message' => '百度 API 连接成功',
                    'api_type' => $apiType,
                    'token' => substr($token, 0, 20) . '...',
                ];
            } catch (\Exception $e) {
                return [
                    'success' => false,
                    'message' => '百度 API 连接失败: ' . $e->getMessage(),
                    'api_type' => $apiType,
                ];
            }
        } elseif ($apiType === self::API_TYPE_DASHSCOPE) {
            return [
                'success' => true,
                'message' => 'DashScope API 已配置',
                'api_type' => $apiType,
            ];
        }

        return [
            'success' => false,
            'message' => '未配置任何 API',
            'api_type' => '',
        ];
    }

    /**
     * 试卷分析与识别（doc_analysis）
     * 
     * 识别文档版面，区分手写体和印刷体，获取原始题目、学生作答和标准答案
     * 
     * @param string $imageUrl 图片URL（base64 或 data URL）
     * @return array
     * @throws Exception
     */
    public static function docAnalysis($imageUrl, $options = [])
    {
        $accessToken = self::getBaiduAccessToken();

        // 提取 base64 数据（支持 HTTP URL、data URL、纯 base64）
        $base64Data = self::extractBase64($imageUrl);

        $client = new Client([
            'timeout' => 60,
            'verify' => false,
        ]);

        // 请求参数（按官方文档）
        $params = [
            'image' => $base64Data,
            'language_type' => $options['language_type'] ?? 'CHN_ENG',           // 中英文
            'result_type' => $options['result_type'] ?? 'big',                    // 返回行结果
            'layout_analysis' => $options['layout_analysis'] ?? 'true',            // 分析文档版面
            'words_type' => $options['words_type'] ?? 'handprint_mix',           // 手写印刷混排
            'line_probability' => $options['line_probability'] ?? 'true',         // 返回行置信度
            'disp_line_poly' => $options['disp_line_poly'] ?? 'true',             // 返回每行的四角点坐标
            'recg_formula' => $options['recg_formula'] ?? 'true',                // 【新增】检测并识别公式
        ];

        try {
            // doc_analysis 接口 - 使用 x-www-form-urlencoded 格式
            $response = $client->post(self::BAIDU_DOC_ANALYSIS_URL . '?access_token=' . $accessToken, [
                'form_params' => $params,
                'timeout' => 120,  // 上传图片可能需要更长时间
            ]);

            $body = $response->getBody()->getContents();
            $result = json_decode($body, true);

            if (isset($result['error_code']) && $result['error_code'] !== 0 && $result['error_code'] !== '0') {
                throw new Exception('文档分析 API 错误: ' . ($result['error_msg'] ?? json_encode($result)));
            }

            // 返回完整解析结果（包含原始数据和解析后的数据）
            return self::parseDocAnalysisText($result);

        } catch (GuzzleException $e) {
            throw new Exception('文档分析请求失败: ' . $e->getMessage());
        }
    }

    /**
     * 解析文档版面分析结果，提取手写体和印刷体文本
     * 
     * 返回结构化数据（按官方文档格式）：
     * - print_lines: 印刷体文本行（题目、标准答案）
     * - handwriting_lines: 手写体文本行（学生作答）
     * - all_lines: 按位置排序的所有文本行
     * - layouts: 版面分析结果（表格、图、文本、标题）
     * - formula_result: 公式识别结果
     * - words_result: 融合文字和公式的识别结果
     *
     * @param array $result
     * @return array
     */
    public static function parseDocAnalysisText($result)
    {
        // 记录原始返回用于调试
        Yii::info('doc_analysis 解析开始，返回字段: ' . json_encode(array_keys($result), JSON_UNESCAPED_UNICODE), 'tutor');
        
        $allLines = [];
        $printLines = [];
        $handwritingLines = [];
        
        // ========== 1. 解析文本行 (results) ==========
        $results = $result['results'] ?? [];
        
        if (empty($results)) {
            Yii::warning('doc_analysis 未返回识别结果，所有返回字段: ' . json_encode(array_keys($result), JSON_UNESCAPED_UNICODE), 'tutor');
        }
        
        // 按位置排序（先按 top 坐标，再按 left 坐标）
        usort($results, function($a, $b) {
            $topA = $a['words']['words_location']['top'] ?? 0;
            $topB = $b['words']['words_location']['top'] ?? 0;
            $leftA = $a['words']['words_location']['left'] ?? 0;
            $leftB = $b['words']['words_location']['left'] ?? 0;
            
            if (abs($topA - $topB) < 30) { // 同一行内按 left 排序
                return $leftA - $leftB;
            }
            return $topA - $topB;
        });

        foreach ($results as $item) {
            $word = $item['words']['word'] ?? '';
            $location = $item['words']['words_location'] ?? [];
            $wordsType = $item['words_type'] ?? 'print'; // handwriting / print
            
            // 跳过空内容
            if (empty(trim($word))) {
                continue;
            }

            // 获取置信度
            $probability = null;
            if (isset($item['words']['line_probability'])) {
                $probability = $item['words']['line_probability']['average'] ?? null;
            }

            $lineData = [
                'text' => $word,
                'type' => $wordsType,  // 'print' 或 'handwriting'
                'is_print' => ($wordsType === 'print'),
                'is_handwriting' => ($wordsType === 'handwriting'),
                'location' => $location,
                'probability' => $probability,
                'top' => $location['top'] ?? 0,
                'left' => $location['left'] ?? 0,
                'width' => $location['width'] ?? 0,
                'height' => $location['height'] ?? 0,
            ];

            $allLines[] = $lineData;

            if ($wordsType === 'handwriting') {
                $handwritingLines[] = $lineData;
            } else {
                $printLines[] = $lineData;
            }
        }

        // ========== 2. 解析版面分析 (layouts) ==========
        $layouts = [];
        foreach (($result['layouts'] ?? []) as $layout) {
            $layouts[] = [
                'layout' => $layout['layout'] ?? '',           // table/figure/text/title/contents
                'layout_location' => $layout['layout_location'] ?? [],
                'layout_idx' => $layout['layout_idx'] ?? [],
            ];
        }

        // ========== 3. 解析公式结果 (formula_result) ==========
        $formulaResult = [];
        foreach (($result['formula_result'] ?? []) as $formula) {
            $formulaResult[] = [
                'form_location' => $formula['form_location'] ?? [],
                'form_words' => $formula['form_words'] ?? '',  // LaTeX 格式公式
            ];
        }

        // ========== 4. 解析融合结果 (words_result) ==========
        $wordsResult = [];
        foreach (($result['words_result'] ?? []) as $wr) {
            $wordsResult[] = [
                'location' => $wr['location'] ?? [],
                'words' => $wr['words'] ?? '',  // 包含公式的文本
            ];
        }

        // ========== 5. 解析分栏信息 (sections) ==========
        $sections = [];
        foreach (($result['sections'] ?? []) as $section) {
            $sections[] = [
                'attribute' => $section['attribute'] ?? '',  // section/header/footer/number/footnote
                'attri_location' => $section['attri_location'] ?? [],
                'sec_idx' => $section['sec_idx'] ?? '',
            ];
        }

        // ========== 统计信息 ==========
        $stats = [
            'results_num' => $result['results_num'] ?? count($results),
            'total_lines' => count($allLines),
            'print_lines' => count($printLines),
            'handwriting_lines' => count($handwritingLines),
            'layouts_num' => $result['layouts_num'] ?? count($layouts),
            'formula_num' => count($formulaResult),
            'words_result_num' => count($wordsResult),
            'sec_rows' => $result['sec_rows'] ?? 0,
            'sec_cols' => $result['sec_cols'] ?? 0,
        ];

        Yii::info("doc_analysis 解析完成: 印刷体 {$stats['print_lines']} 行, 手写体 {$stats['handwriting_lines']} 行, 公式 {$stats['formula_num']} 个", 'tutor');

        return [
            'success' => true,
            
            // 基础统计
            'stats' => $stats,
            
            // 文本行（按类型分类）
            'all_lines' => $allLines,                     // 所有文本行（按位置排序）
            'print_lines' => $printLines,                 // 印刷体行（题目、答案）
            'handwriting_lines' => $handwritingLines,     // 手写体行（学生作答）
            
            // 版面分析（官方文档格式）
            'layouts_num' => $stats['layouts_num'],
            'layouts' => $layouts,                        // 表格、图、文本、标题
            
            // 公式识别（官方文档格式）
            'formula_result_num' => $stats['formula_num'],
            'formula_result' => $formulaResult,           // LaTeX 格式公式
            
            // 融合结果（官方文档格式）
            'words_result_num' => $stats['words_result_num'],
            'words_result' => $wordsResult,               // 文字+公式融合
            
            // 分栏信息
            'sections_num' => count($sections),
            'sections' => $sections,
            'sec_rows' => $stats['sec_rows'],
            'sec_cols' => $stats['sec_cols'],
            
            // 其他元信息
            'img_direction' => $result['img_direction'] ?? 0,
            
            // 原始响应（用于调试）
            'raw_result' => $result,  // 原始API响应，供 DataFusionService 保存
        ];
    }

    /**
     * 根据批改结果中的位置信息，关联 doc_analysis 的原始文本
     * 
     * @param array $docResult doc_analysis 解析结果
     * @param array $questions 批改结果中的题目列表
     * @return array 合并后的题目列表
     */
    public static function mergeDocAnalysisWithQuestions($docResult, $questions)
    {
        $allLines = $docResult['all_lines'] ?? [];
        
        if (empty($allLines) || empty($questions)) {
            return $questions;
        }

        foreach ($questions as &$question) {
            $location = $question['location'] ?? [];
            $qLeft = $location['left'] ?? 0;
            $qTop = $location['top'] ?? 0;
            $qWidth = $location['width'] ?? 100;
            $qHeight = $location['height'] ?? 50;

            // 找同一行的手写体文本（学生作答）和印刷体文本（标准答案）
            $relatedHandwriting = [];
            $relatedPrint = [];

            foreach ($allLines as $line) {
                $lineTop = $line['top'];
                $lineLeft = $line['left'];
                $lineRight = $lineLeft + ($line['width'] ?? 0);
                $lineBottom = $lineTop + ($line['height'] ?? 20);

                // 检查是否在同一水平区域（Y轴重叠）
                $qBottom = $qTop + $qHeight;
                $yOverlap = !($lineBottom < $qTop || $lineTop > $qBottom);

                // 检查是否在同一垂直区域附近（允许一些偏移）
                $yNear = abs($lineTop - $qTop) < 100;

                if ($yOverlap && $yNear) {
                    // 检查 X 轴位置关系
                    // 题目右侧通常是学生作答区域（手写体）
                    // 题目下方或答案区域是印刷体（标准答案）
                    if ($line['is_handwriting']) {
                        // 手写体在题目右侧，可能是学生答案
                        if ($lineLeft > $qLeft) {
                            $relatedHandwriting[] = $line['text'];
                        }
                    } else {
                        // 印刷体，可能是标准答案
                        // 通常在作答区域下方或旁边
                        $relatedPrint[] = $line['text'];
                    }
                }
            }

            // 合并文本到题目
            if (!empty($relatedHandwriting)) {
                $question['doc_student_answer'] = implode(' ', $relatedHandwriting);
                // 如果没有从 reason 中提取到学生答案，使用 doc_analysis 的
                if (empty($question['student_answer'])) {
                    $question['student_answer'] = $question['doc_student_answer'];
                }
            }

            if (!empty($relatedPrint)) {
                $question['doc_print_text'] = implode(' ', $relatedPrint);
                // 尝试提取标准答案关键词
                foreach ($relatedPrint as $text) {
                    if (preg_match('/^[\dABCD]$/', trim($text)) || 
                        preg_match('/^[（\(][ABCD][）\)]$/', trim($text)) ||
                        mb_strlen(trim($text)) <= 10) {
                        // 可能是答案选项
                        if (empty($question['doc_correct_answer_candidate'])) {
                            $question['doc_correct_answer_candidate'] = trim($text);
                        }
                    }
                }
            }
        }
        unset($question);

        return $questions;
    }

    /**
     * 手写作文识别 - 使用百度 handwriting_composition API
     *
     * 这是异步接口，需要先提交任务，然后轮询获取结果
     *
     * @param string $imageUrl 图片URL或base64
     * @param string $granularity 识别粒度：line/word/none
     * @return array
     * @throws Exception
     */
    public static function recognizeComposition($imageUrl, $granularity = 'none')
    {
        $accessToken = self::getBaiduAccessToken();

        // 提取 base64 数据（支持 HTTP URL、data URL、纯 base64）
        $base64Data = self::extractBase64($imageUrl);

        $client = new Client([
            'timeout' => 30,
            'verify' => false,
        ]);

        try {
            // 1. 提交作文识别任务
            $response = $client->post(self::BAIDU_COMPOSITION_CREATE_URL . '?access_token=' . $accessToken, [
                'json' => [
                    'image' => $base64Data,
                    'recognize_granularity' => $granularity,
                ],
                'timeout' => 30,
            ]);

            $body = $response->getBody()->getContents();
            $result = json_decode($body, true);

            if (isset($result['error_code']) && $result['error_code'] !== 0 && $result['error_code'] !== '0') {
                throw new Exception('作文识别提交失败: ' . ($result['error_msg'] ?? json_encode($result)));
            }

            $taskId = $result['result']['task_id'] ?? '';
            Yii::info("作文识别任务已提交，task_id: {$taskId}", 'tutor');

            // 2. 轮询获取结果（建议5-10秒）
            $maxWait = 60; // 最多等待60秒
            $interval = 3;  // 每3秒轮询一次
            $elapsed = 0;

            while ($elapsed < $maxWait) {
                sleep($interval);
                $elapsed += $interval;

                try {
                    $getResult = self::getCompositionResult($accessToken, $taskId);
                    
                    if ($getResult['status'] === 'Success') {
                        Yii::info("作文识别成功，耗时 {$elapsed} 秒", 'tutor');
                        return $getResult;
                    } elseif ($getResult['status'] === 'failed') {
                        throw new Exception('作文识别失败: ' . ($getResult['error_msg'] ?? '未知错误'));
                    }
                    // pending 或 processing，继续等待
                    Yii::info("作文识别中... 状态: {$getResult['status']}", 'tutor');
                    
                } catch (\Exception $e) {
                    Yii::warning("获取作文识别结果异常: " . $e->getMessage(), 'tutor');
                    if ($elapsed >= $maxWait) {
                        throw $e;
                    }
                }
            }

            throw new Exception('作文识别超时（已等待60秒）');

        } catch (GuzzleException $e) {
            throw new Exception('作文识别请求失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取作文识别结果
     *
     * @param string $accessToken
     * @param string $taskId
     * @return array
     * @throws Exception
     */
    private static function getCompositionResult($accessToken, $taskId)
    {
        $client = new Client([
            'timeout' => 30,
            'verify' => false,
        ]);

        try {
            $response = $client->post(self::BAIDU_COMPOSITION_GET_URL . '?access_token=' . $accessToken, [
                'json' => [
                    'task_id' => $taskId,
                ],
                'timeout' => 30,
            ]);

            $body = $response->getBody()->getContents();
            $result = json_decode($body, true);

            if (isset($result['error_code']) && $result['error_code'] !== 0 && $result['error_code'] !== '0') {
                throw new Exception('获取作文识别结果失败: ' . ($result['error_msg'] ?? json_encode($result)));
            }

            $apiResult = $result['result'] ?? [];
            $status = $apiResult['status'] ?? 'unknown';

            // 如果识别成功，解析结果
            if ($status === 'Success') {
                return self::parseCompositionResult($apiResult);
            }

            // 返回状态信息
            return [
                'success' => ($status === 'Success'),
                'status' => $status,
                'task_id' => $taskId,
                'error_msg' => $apiResult['error_msg'] ?? null,
                'created_time' => $apiResult['created_time'] ?? null,
                'started_time' => $apiResult['started_time'] ?? null,
                'finished_time' => $apiResult['finished_time'] ?? null,
                'duration' => $apiResult['duration'] ?? null,
                'raw_response' => $result,
            ];

        } catch (GuzzleException $e) {
            throw new Exception('获取作文识别结果请求失败: ' . $e->getMessage());
        }
    }

    /**
     * 解析作文识别结果
     *
     * @param array $apiResult
     * @return array
     */
    private static function parseCompositionResult($apiResult)
    {
        $content = $apiResult['result'] ?? [];
        
        // 获取作文标题
        $title = '';
        $titleData = $content['title'] ?? [];
        if (is_array($titleData)) {
            $title = $titleData['text'] ?? '';
        } elseif (isset($titleData)) {
            $title = (string)$titleData;
        }

        // 获取作文正文
        $paragraphs = [];
        $fullText = '';
        $lines = $content['content']['lines'] ?? [];
        $paragraphsData = $content['content']['paragraphs'] ?? [];

        // 方法1：从段落数据提取
        if (!empty($paragraphsData)) {
            foreach ($paragraphsData as $para) {
                $paraText = $para['text'] ?? '';
                if (!empty($paraText)) {
                    $paragraphs[] = $paraText;
                    $fullText .= $paraText . "\n\n";
                }
            }
        }

        // 方法2：从行数据提取（如果没有段落）
        if (empty($paragraphs) && !empty($lines)) {
            $currentParagraph = [];
            $lastParaId = null;

            foreach ($lines as $line) {
                $lineText = $line['text'] ?? '';
                $paraId = $line['paragraphId'] ?? null;

                // 新段落开始
                if ($paraId !== $lastParaId && !empty($currentParagraph)) {
                    $paragraph = implode('', $currentParagraph);
                    if (!empty(trim($paragraph))) {
                        $paragraphs[] = trim($paragraph);
                        $fullText .= trim($paragraph) . "\n\n";
                    }
                    $currentParagraph = [];
                }

                $currentParagraph[] = $lineText;
                $lastParaId = $paraId;
            }

            // 添加最后一段
            if (!empty($currentParagraph)) {
                $paragraph = implode('', $currentParagraph);
                if (!empty(trim($paragraph))) {
                    $paragraphs[] = trim($paragraph);
                    $fullText .= trim($paragraph);
                }
            }
        }

        // 方法3：从 essayOverall 获取（兜底方案）
        if (empty($paragraphs)) {
            $essayOverall = $content['essayOverall'] ?? [];
            $fullText = $essayOverall['contentText'] ?? '';
            if (!empty($fullText)) {
                // 按换行符分割成段落
                $paragraphs = array_filter(array_map('trim', explode("\n", $fullText)));
            }
        }

        // 计算字数
        $wordCount = mb_strlen(preg_replace('/\s+/', '', $fullText));

        // 提取句子（如果需要）
        $sentences = [];
        foreach ($paragraphsData as $para) {
            $paraSentences = $para['sentences'] ?? [];
            foreach ($paraSentences as $sentence) {
                $sentences[] = [
                    'id' => $sentence['sentenceId'] ?? '',
                    'text' => $sentence['text'] ?? '',
                ];
            }
        }

        return [
            'success' => true,
            'status' => 'Success',
            'api_type' => 'handwriting_composition',
            'title' => $title,
            'content' => $fullText,
            'paragraphs' => array_values($paragraphs),
            'sentences' => $sentences,
            'word_count' => $wordCount,
            'lines' => count($lines),
            'paragraph_count' => count($paragraphs),
            'raw_response' => $apiResult,
        ];
    }
    /**
     * 综合分析三个API的数据
     *
     * 数据来源优先级：
       }
    
    /**
     * 综合分析三个API的数据
     * 
     * 数据来源策略（三源互证）：
     * 1. 切题结果(paper_cut_edu) - 题干、选项、学生手写答案、参考答案、分值
     * 2. 批改结果(correct_edu) - 批改状态、解题思路、位置信息
     * 3. 文档分析(doc_analysis_edu) - 原文文本（备用）
     * 
     * 坐标匹配策略：
     * - 批改结果的每个slot有 handwritingArea 坐标
     * - 切题的每个elem有 elem_location 坐标
     * - 通过坐标距离匹配（阈值150像素）
     *
     * 答案提取策略：
     * - 学生答案：优先从切题的 elem_type=2 提取（elem_word，过滤批改符号）
     * - 正确答案：从批改的 slot.reason 提取（通过正则匹配）
     *
     * @param array $paperCutResult 切题结果
     * @param array $docAnalysisResult 文档分析结果
     * @param array $correctResult 批改结果
     * @return array
     */

    /**
     * 合并 doc_analysis 中同一行的碎片文本
     *
     * doc_analysis API 返回的数据是碎片化的，同一行文本可能被拆成多个片段：
     * 例如："1.12 ÷4=3,被除数是(),除数是(" 和 "),商是(" 和 ")。读作("
     * 应该合并成一行完整的印刷体文本
     *
     * @param array $docLines doc_analysis 的 all_lines
     * @return array 合并后的行列表
     */
    public static function mergeDocLinesPublic($docLines)
    {
        return self::mergeDocLines($docLines);
    }

    /**
     * 合并 doc_analysis 中同一行的碎片文本（内部方法）
     *
     * @param array $docLines doc_analysis 的 all_lines
     * @return array 合并后的行列表
     */
    private static function mergeDocLines($docLines)
    {
        if (empty($docLines)) {
            return [];
        }

        // 按 top 坐标排序（同一行的碎片 top 值相近）
        usort($docLines, function($a, $b) {
            $topA = $a['top'] ?? 0;
            $topB = $b['top'] ?? 0;
            if (abs($topA - $topB) < 20) { // top 差值小于 20 像素认为是同一行
                return ($a['left'] ?? 0) - ($b['left'] ?? 0);
            }
            return $topA - $topB;
        });

        $mergedLines = [];
        $currentLine = null;

        foreach ($docLines as $line) {
            $top = $line['top'] ?? 0;
            $left = $line['left'] ?? 0;
            $text = $line['text'] ?? '';
            $type = $line['type'] ?? 'print';
            $isPrint = ($type === 'print');

            if ($currentLine === null) {
                // 第一行，初始化
                $currentLine = [
                    'text' => $text,
                    'top' => $top,
                    'left' => $left,
                    'right' => $left + ($line['width'] ?? 100),
                    'bottom' => $top + ($line['height'] ?? 30),
                    'width' => $line['width'] ?? 100,
                    'height' => $line['height'] ?? 30,
                    'type' => $type,
                    'is_print' => $isPrint,
                    'is_handwriting' => !$isPrint,
                    'fragments' => [$text],
                    'fragment_count' => 1,
                ];
            } else {
                // 检查是否与当前行是同一行（top 值相近）
                $topDiff = abs($top - $currentLine['top']);
                $isSameLine = $topDiff < 20;

                // 检查类型是否一致（都是印刷体或都是手写体）
                $sameType = ($isPrint === ($currentLine['is_print'] ?? false));

                // 检查是否在同一行且类型一致
                if ($isSameLine && $sameType) {
                    // 合并到当前行
                    $currentLine['text'] .= $text;
                    $currentLine['right'] = max($currentLine['right'], $left + ($line['width'] ?? 100));
                    $currentLine['bottom'] = max($currentLine['bottom'], $top + ($line['height'] ?? 30));
                    $currentLine['width'] = $currentLine['right'] - $currentLine['left'];
                    $currentLine['height'] = $currentLine['bottom'] - $currentLine['top'];
                    $currentLine['fragments'][] = $text;
                    $currentLine['fragment_count']++;
                } else {
                    // 保存当前行，开始新行
                    $mergedLines[] = $currentLine;
                    $currentLine = [
                        'text' => $text,
                        'top' => $top,
                        'left' => $left,
                        'right' => $left + ($line['width'] ?? 100),
                        'bottom' => $top + ($line['height'] ?? 30),
                        'width' => $line['width'] ?? 100,
                        'height' => $line['height'] ?? 30,
                        'type' => $type,
                        'is_print' => $isPrint,
                        'is_handwriting' => !$isPrint,
                        'fragments' => [$text],
                        'fragment_count' => 1,
                    ];
                }
            }
        }

        // 保存最后一行
        if ($currentLine !== null) {
            $mergedLines[] = $currentLine;
        }

        return $mergedLines;
    }

    private static function comprehensiveAnalyze($paperCutResult, $docAnalysisResult, $correctResult, $qianfanResult = null)
    {
        $mergedQuestions = [];
        $cutQuestions = $paperCutResult['questions'] ?? [];
        $correctQuestions = $correctResult['questions'] ?? [];
        $docLines = $docAnalysisResult['all_lines'] ?? [];
        $qianfanAnalysis = $qianfanResult['analysis'] ?? [];

        // ========== 步骤1：合并 doc_analysis 中同一行的碎片文本 ==========
        // doc_analysis 返回的数据是碎片化的，同一行可能被拆成多个片段
        // 我们需要将同一行（top值相近）的碎片合并成完整的题目文本
        $mergedDocLines = self::mergeDocLines($docLines);

        // ========== 核心策略：每个批改slot独立生成一道题 ==========
        // 批改API的每个slot都有独立的handwritingArea坐标
        // 我们为每个slot生成独立的题目和批改痕迹

        $slotIndex = 0;
        foreach ($correctQuestions as $qIdx => $q) {
            // 获取slot的坐标信息
            $slotX = $q['loc_x'] ?? 0;
            $slotY = $q['loc_y'] ?? 0;
            $slotLocation = $q['location'] ?? [];
            $slotData = $q['slot'] ?? [];

            // 如果没有loc_x/loc_y，尝试从location获取
            if (empty($slotX) || empty($slotY)) {
                $slotX = $slotLocation['left'] ?? 0;
                $slotY = $slotLocation['top'] ?? 0;
            }

            // 如果仍然没有坐标，跳过
            if (empty($slotX) && empty($slotY)) {
                continue;
            }

            $slotIndex++;
            $reason = $q['reason'] ?? '';

            // ========== 匹配题目文本 ==========
            $matchedStem = '';
            $bestDist = PHP_INT_MAX;
            $bestCutQ = null;
            $bestCutElem = null;

            // 策略0：优先从批改 slot 的 question 字段获取题目
            if (empty($matchedStem) && !empty($slotData) && isset($slotData[0]['question'])) {
                $slotQuestion = $slotData[0]['question'] ?? '';
                if (!empty($slotQuestion) && mb_strlen($slotQuestion) > 2) {
                    $matchedStem = $slotQuestion;
                } elseif ($slotIndex <= 5) {
                    // DEBUG: 输出前5个slot的question字段
                    Yii::info("Slot $slotIndex question: " . json_encode($slotQuestion) . " (len=" . mb_strlen($slotQuestion) . ")", 'tutor');
                }
            }

            // 策略1：使用合并后的 doc_analysis 行来匹配
            // 找到 slot 上方的印刷体文本行作为题干
            if (empty($matchedStem)) {
                $candidateLines = []; // 收集候选行

                foreach ($mergedDocLines as $mergedLine) {
                    if (!($mergedLine['is_print'] ?? false)) {
                        continue; // 只看印刷体
                    }

                    $lineTop = $mergedLine['top'] ?? 0;
                    $lineLeft = $mergedLine['left'] ?? 0;
                    $lineRight = $lineLeft + ($mergedLine['width'] ?? 100);
                    $lineBottom = $lineTop + ($mergedLine['height'] ?? 30);

                    // 题目应该在答案上方（行底部不超过 slotY）
                    if ($lineBottom > $slotY + 50) {
                        continue;
                    }

                    // Y方向距离
                    $yDist = $slotY - $lineBottom;
                    if ($yDist < 0 || $yDist > 300) {
                        continue;
                    }

                    // 获取文本
                    $text = $mergedLine['text'] ?? '';
                    $textLen = mb_strlen($text);

                    // 评估文本质量
                    $hasCalc = preg_match('/[\d×x÷\-\+\*\(\)=]/u', $text); // 包含算式
                    $hasNumber = preg_match('/\d/', $text); // 包含数字
                    $isTooShort = $textLen < 5; // 太短可能是碎片
                    $isSectionTitle = preg_match('/^[一二三四五六七八九十]+[、\.]/', $text); // 章节标题

                    // 计算得分（越高越好）
                    $score = 0;
                    if ($hasCalc) $score += 100; // 有算式加100分
                    if ($hasNumber && !$isTooShort) $score += 50; // 有数字且不是太短
                    if (!$isSectionTitle) $score += 30; // 不是章节标题
                    if ($textLen >= 10) $score += 20; // 文本长度适中
                    $score -= $yDist; // Y距离越大分数越低

                    if ($score > 0) {
                        $candidateLines[] = [
                            'text' => $text,
                            'score' => $score,
                            'yDist' => $yDist,
                            'line' => $mergedLine,
                        ];
                    }
                }

                // 选择得分最高的候选行
                if (!empty($candidateLines)) {
                    usort($candidateLines, function($a, $b) {
                        return $b['score'] - $a['score'];
                    });
                    $best = $candidateLines[0];
                    $matchedStem = $best['text'];
                    
                    // 检查是否匹配到章节标题（纯章节标题而非具体题目）
                    // 章节标题特征：以"一二三四五六七八九十"开头，后面跟着"、思考、填空"等词
                    if (preg_match('/^[一二三四五六七八九十]+[、\.].*[(（]?\d+分?[）)]?$/u', $matchedStem)) {
                        // 这看起来是章节标题而非具体题目，清空并尝试其他策略
                        $matchedStem = '';
                    }
                }
            }

            // 策略2（切题结果）：从切题结果找最近的答案区域，获取完整题干
            if (empty($matchedStem)) {
                foreach ($cutQuestions as $cutQ) {
                    $elements = $cutQ['elements'] ?? [];
                    foreach ($elements as $elem) {
                        if (($elem['type_code'] ?? 0) !== 2) {
                            continue; // 只看答案区域
                        }

                        $elemLoc = $elem['location'] ?? [];
                        $elemPoints = $elemLoc['points'] ?? [];
                        $elemX = $elemPoints[0]['x'] ?? 0;
                        $elemY = $elemPoints[0]['y'] ?? 0;

                        if (empty($elemX) || empty($elemY)) {
                            continue;
                        }

                        // 计算曼哈顿距离
                        $dist = abs($slotX - $elemX) + abs($slotY - $elemY);

                        if ($dist < $bestDist && $dist < 150) { // 阈值150像素
                            $bestDist = $dist;
                            $bestCutQ = $cutQ;
                            $bestCutElem = $elem;

                            // 获取该答案区域所属题目的完整题干
                            $stemParts = [];
                            foreach ($elements as $e2) {
                                if (in_array($e2['type_code'] ?? 0, [0, 1])) {
                                    $stemParts[] = $e2['combined_text'] ?? '';
                                }
                            }
                            $matchedStem = implode(' ', array_filter($stemParts));

                            // 如果题干为空，使用content字段
                            if (empty($matchedStem)) {
                                $matchedStem = $cutQ['content'] ?? $cutQ['stem'] ?? '';
                            }
                        }
                    }
                }
                // 过滤占位符文本：包含"是()"、"为()"、"读作("等填空题占位符的不是有效题干
                if (!empty($matchedStem)) {
                    $hasPlaceholder = preg_match('/([是为][\s]*[（(]|[（(][\s\S]*[）)]|读作[（(])/u', $matchedStem);
                    if ($hasPlaceholder) {
                        $matchedStem = '';
                    }
                }
            }
            
            // 策略2：从doc_analysis找同一行上方的印刷体文字作为题目
            if (empty($matchedStem) && !empty($docLines)) {
                $candidateStem = '';
                foreach ($docLines as $line) {
                    if (($line['is_print'] ?? false) !== true) {
                        continue;
                    }
                    
                    $lineX = $line['left'] ?? 0;
                    $lineY = $line['top'] ?? 0;
                    
                    if (empty($lineX) || empty($lineY)) {
                        continue;
                    }
                    
                    // 题目应该在答案上方（Y坐标小于slot的Y坐标）
                    $yDiff = $slotY - $lineY;
                    if ($yDiff < 0 || $yDiff > 200) { // 答案不能在题目下方超过200像素
                        continue;
                    }
                    
                    $xDist = abs($slotX - $lineX);
                    if ($xDist > 150) { // X坐标差距不能太大
                        continue;
                    }
                    
                    $text = $line['text'] ?? '';
                    // 跳过太短的文本（可能是符号）
                    if (mb_strlen($text) < 3) {
                        continue;
                    }
                    // 过滤占位符文本：只包含括号和标点的文本不是有效题干
                    if (preg_match('/^[\s()（）\[\]【】、，。；;,\.\-\+\*\/\d]*$/u', $text)) {
                        continue;
                    }
                    // 过滤填空题占位符文本：包含"是()"、"为()"、"读作("等
                    if (preg_match('/([是为][\s]*[（(]|[（(][\s\S]*[）)]|读作[（(])/u', $text)) {
                        continue;
                    }
                    
                    // 优先使用同一行或稍高位置的文字
                    $dist = abs($slotX - $lineX) + abs($slotY - $lineY);
                    if ($dist < $bestDist) {
                        $bestDist = $dist;
                        $matchedStem = $text;
                    }
                }
            }
            
            // 策略3：从reason中提取算式作为题目
            if (empty($matchedStem) && !empty($reason)) {
                // 提取完整算式模式
                $calcPatterns = [
                    // 匹配完整算式：12÷4=3 或 12×4=48 等（优先）
                    '/(\d+[÷×x\*]\d+(?:[=\-]\d+)?)/iu',
                    // 匹配"在除法算式12÷4=3中"格式，提取到"中"之前
                    '/除法算式(\d+[÷×x\*]\d+(?:[=\-]\d+)?)中/u',
                    // 匹配"除法算式12÷4=3中"格式
                    '/除法算式(\d+[÷×x\*]\d+(?:[=\-]\d+)?)中/u',
                    // 匹配"12÷4=3中"格式
                    '/(\d+[÷×x\*]\d+(?:[=\-]\d+)?)中/u',
                    // 匹配其他算式格式
                    '/(\d+\s*[÷×]\s*\d+\s*[=\-]\s*\d+)/iu',
                ];
                foreach ($calcPatterns as $pattern) {
                    if (preg_match($pattern, $reason, $matches)) {
                        $extracted = $matches[1];
                        // 清理提取的算式
                        $extracted = preg_replace('/\s+/', '', $extracted);
                        if (!empty($extracted) && preg_match('/\d/', $extracted)) {
                            $matchedStem = $extracted;
                            break;
                        }
                    }
                }
            }
            
            // ========== 提取学生答案和正确答案 ==========
            $slotStudentAnswer = $q['student_answer'] ?? '';
            $slotCorrectAnswer = $q['correct_answer'] ?? '';
            $correctResultCode = $q['correct_result'] ?? 0;
            
            // 从reason提取学生答案
            if (empty($slotStudentAnswer) && !empty($reason)) {
                $patterns = [
                    '/作答为([^，。；;，。是\d]+)/u',
                    '/用户作答为([^，。；;，。是\d]+)/u',
                    '/用户填写([^，。；;，。是\d]+)/u',
                    '/用户选([A-Za-z\d])/u',
                    '/商为(\d+)/u',
                    '/被除数为(\d+)/u',
                    '/除数为(\d+)/u',
                    '/结果为(\d+)/u',
                ];
                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $reason, $matches)) {
                        $slotStudentAnswer = trim($matches[1]);
                        break;
                    }
                }
            }
            
            // 从reason提取正确答案
            if (empty($slotCorrectAnswer) && !empty($reason)) {
                $patterns = [
                    '/正确(?:答案|结果)(?:为|:|：|\s*)([^\s，。；;，。]+?)(?:，|。|$)/u',
                    '/正确结果为(\d+)/u',
                    '/商应为(\d+)/u',
                    '/结果应为(\d+)/u',
                ];
                foreach ($patterns as $pattern) {
                    if (preg_match($pattern, $reason, $matches)) {
                        $extracted = trim($matches[1]);
                        if (!in_array($extracted, ['一致', '不符', '错误', '正确'])) {
                            $slotCorrectAnswer = $extracted;
                            break;
                        }
                    }
                }
            }
            
            // ========== 生成批改标记 ==========
            $correctionMark = '';
            if ($correctResultCode === 1) {
                $correctionMark = '√';
            } elseif ($correctResultCode === 2) {
                $correctionMark = '×';
            } elseif ($correctResultCode === 3) {
                $correctionMark = '○';
            }
            
            // ========== 构建用于绘制批改痕迹的位置 ==========
            // 使用slot的handwritingArea位置
            $drawLocation = [
                'left' => $slotX,
                'top' => $slotY,
                'width' => 80,  // 增大宽度以覆盖整个答案区域
                'height' => 60, // 增大高度
            ];
            
            // 如果有完整的location数据
            if (!empty($slotLocation) && isset($slotLocation['width']) && isset($slotLocation['height'])) {
                $drawLocation = $slotLocation;
            }
            
            // ========== 生成题目记录 ==========
            $mergedQuestions[] = [
                'num' => $slotIndex,
                'type' => empty($matchedStem) ? '计算题' : '填空题',
                'type_code' => 2, // 填空题
                'score' => 0,
                
                // 题干
                'stem' => $matchedStem,
                'content' => $matchedStem,
                
                // 批改结果
                'correct_result' => $correctResultCode,
                'is_correct' => $correctResultCode === 1 ? true : ($correctResultCode === 2 ? false : null),
                'reason' => $reason,
                'correction_mark' => $correctionMark,
                
                // 答案
                'student_answer' => $slotStudentAnswer,
                'correct_answer' => $slotCorrectAnswer,
                
                // 选项
                'options' => '',
                'options_array' => [],
                
                // 子题
                'sub_questions' => [],
                
                // 位置信息（用于绘制批改痕迹）
                'location' => $drawLocation,
                'location_points' => [],
                'location_x' => $slotX,
                'location_y' => $slotY,
                
                // 来源标记
                'from_paper_cut' => $bestCutQ !== null,
                'from_correct' => true,
                'matched_correct' => true,
                'match_distance' => $bestDist,
            ];
        }
        
        // ========== 最终排序：按Y坐标从上到下，X坐标从左到右 ==========
        usort($mergedQuestions, function($a, $b) {
            $yDiff = abs(($a['location_y'] ?? 0) - ($b['location_y'] ?? 0));
            if ($yDiff > 50) { // Y坐标差异大于50像素，认为是不同行
                return ($a['location_y'] ?? 0) - ($b['location_y'] ?? 0);
            }
            // 同一行，按X坐标排序
            return ($a['location_x'] ?? 0) - ($b['location_x'] ?? 0);
        });
        
        // 重新编号
        foreach ($mergedQuestions as $i => &$q) {
            $q['num'] = $i + 1;
        }
        
        return $mergedQuestions;
    }
    
    /**
     * 从文档分析结果中匹配题干
     * 
     * @param string $reason 批改结果中的reason文本
     * @param array $docLines 文档分析的所有行
     * @return string
     */
    private static function findStemFromDocLines($reason, $docLines)
    {
        // 提取reason中的关键词来匹配
        $patterns = [
            '/(?:本题|题干)(?:要求|为|:|：)([^，。；\n]+)/u',
            '/(?:计算|求|证明)([^，。；\n]+)/u',
        ];
        
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $reason, $matches)) {
                $keyword = trim($matches[1]);
                if (strlen($keyword) >= 3) {
                    // 在文档行中搜索相似内容
                    foreach ($docLines as $line) {
                        $text = is_array($line) ? ($line['text'] ?? '') : $line;
                        if (strpos($text, $keyword) !== false) {
                            return $text;
                        }
                    }
                }
            }
        }
        
        return '';
    }

    /**
     * 构建 doc_analysis 结果的位置索引
     *
     * @param array $docAnalysisResult
     * @return array
     */
    private static function buildDocAnalysisIndex($docAnalysisResult)
    {
        $index = [];
        $allLines = $docAnalysisResult['all_lines'] ?? [];
        
        foreach ($allLines as $line) {
            $location = $line['location'] ?? [];
            $top = $location['top'] ?? 0;
            $left = $location['left'] ?? 0;
            
            $index[] = [
                'text' => $line['text'] ?? '',
                'type' => $line['type'] ?? 'print',
                'is_print' => ($line['type'] ?? 'print') === 'print',
                'is_handwriting' => ($line['type'] ?? 'print') === 'handwriting',
                'location' => $location,
                'top' => $top,
                'left' => $left,
            ];
        }
        
        return $index;
    }
    
    /**
     * 根据位置查找匹配的批改题目
     *
     * @param array $location 位置信息（来自切题）
     * @param array $correctQuestions 批改题目列表
     * @return array|null
     */
    private static function findMatchingCorrectQuestion($location, $correctQuestions)
    {
        // 从切题位置提取坐标
        $points = $location['points'] ?? [];
        $left = $location['x'] ?? 0;
        $top = $location['y'] ?? 0;
        
        // 如果没有直接的 x/y，使用 points[0]
        if (empty($left) && !empty($points) && isset($points[0]['x'])) {
            $left = $points[0]['x'];
            $top = $points[0]['y'];
        }
        
        $bestMatch = null;
        $bestDist = PHP_INT_MAX;
        
        foreach ($correctQuestions as $q) {
            $qLocation = $q['location'] ?? [];
            $qPoints = $qLocation['points'] ?? [];
            
            // 从批改题目位置提取坐标
            $qLeft = $qLocation['left'] ?? 0;
            $qTop = $qLocation['top'] ?? 0;
            
            // 如果没有直接的 left/top，使用 points[0]
            if (empty($qLeft) && !empty($qPoints) && isset($qPoints[0]['x'])) {
                $qLeft = $qPoints[0]['x'];
                $qTop = $qPoints[0]['y'];
            }
            
            // 计算距离（优先 y 方向的距离）
            $dist = abs($left - $qLeft) + abs($top - $qTop) * 2;
            
            // 如果距离在可接受范围内
            if ($dist < $bestDist && $dist < 500) {
                $bestDist = $dist;
                $bestMatch = $q;
            }
        }
        
        return $bestMatch;
    }
    
    /**
     * 根据位置查找匹配的切题题目
     *
     * @param array $location 位置信息
     * @param array $cutQuestions 切题题目列表
     * @return array|null
     */
    private static function findMatchingCutQuestion($location, $cutQuestions)
    {
        $left = $location['left'] ?? 0;
        $top = $location['top'] ?? 0;
        
        $bestMatch = null;
        $bestDist = PHP_INT_MAX;
        
        foreach ($cutQuestions as $cutQ) {
            $cutLoc = $cutQ['location'] ?? [];
            // 支持 x/y 和 left/top 两种格式
            $cutLeft = $cutLoc['x'] ?? $cutLoc['left'] ?? 0;
            $cutTop = $cutLoc['y'] ?? $cutLoc['top'] ?? 0;
            
            // 计算距离
            $dist = abs($left - $cutLeft) + abs($top - $cutTop) * 2;
            
            if ($dist < $bestDist && $dist < 500) {
                $bestDist = $dist;
                $bestMatch = $cutQ;
            }
        }
        
        return $bestMatch;
    }
    
    /**
     * 根据位置查找匹配的文档分析行
     *
     * @param array $location 位置信息
     * @param array $docIndex 文档分析索引
     * @return array|null
     */
    private static function findMatchingDocLine($location, $docIndex)
    {
        $left = $location['left'] ?? 0;
        $top = $location['top'] ?? 0;
        
        $bestMatch = null;
        $bestDist = PHP_INT_MAX;
        
        foreach ($docIndex as $line) {
            $lineLeft = $line['left'] ?? 0;
            $lineTop = $line['top'] ?? 0;
            
            // 计算距离
            $dist = abs($left - $lineLeft) + abs($top - $lineTop) * 2;
            
            if ($dist < $bestDist && $dist < 200) {
                $bestDist = $dist;
                $bestMatch = $line;
            }
        }
        
        return $bestMatch;
    }

    // ============================================================
    // 千帆大模型接口（公共方法，供控制器调用）
    // ============================================================

    /**
     * 使用千帆大模型分析错题（公共接口）
     * 
     * @param array $mistakes 错题列表
     * @param string $subject 科目
     * @param int $gradeLevel 年级
     * @return array
     */
    public static function qianfanAnalysis(array $mistakes, string $subject, int $gradeLevel = 7): array
    {
        if (empty($mistakes)) {
            return ['success' => false, 'analysis' => [], 'message' => '没有错题'];
        }

        try {
            $qianfan = new QianfanService();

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
                $reason = $m['reason'] ?? '';

                $mistakeInfo[] = sprintf(
                    "第%d题: %s\n学生答案: %s\n正确答案: %s\n错误原因: %s",
                    $idx + 1,
                    mb_substr($questionText, 0, 200),
                    $studentAnswer ?: '未作答',
                    $correctAnswer ?: '未知',
                    $reason ?: '未提供'
                );
            }

            $systemPrompt = "你是一名专业的{$subjectName}老师，负责分析学生的错题并提供解题思路。";
            $userPrompt = "请分析以下{$gradeName}学生的错题，提供解题思路和建议。\n\n错题列表：\n\n" . implode("\n\n---\n\n", $mistakeInfo) . "\n\n请为每道错题提供解题思路，输出JSON数组格式：[{\"question_num\": 1, \"analysis\": \"解题思路...\"}]";

            $response = $qianfan->chat([
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ], 'ernie-4.0-8k-latest', 0.3);

            // 解析JSON响应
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
            Yii::error('千帆分析失败: ' . $e->getMessage(), __METHOD__);
            return [
                'success' => false,
                'analysis' => [],
                'error' => $e->getMessage(),
            ];
        }
    }

}
