<?php

namespace addons\TutorPro\common\services;

use Yii;
use yii\base\Component;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/**
 * PaddleOCR-VL 文档解析服务
 * 
 * 百度AI开放平台文档解析（PaddleOCR-VL）异步接口封装
 * 
 * API文档:
 * - 提交请求: POST https://aip.baidubce.com/rest/2.0/brain/online/v2/paddle-vl-parser/task
 * - 获取结果: POST https://aip.baidubce.com/rest/2.0/brain/online/v2/paddle-vl-parser/task/query
 * 
 * @author TutorPro
 */
class PaddleVLService extends Component
{
    // API 接口地址
    const API_CREATE_TASK_URL = 'https://aip.baidubce.com/rest/2.0/brain/online/v2/paddle-vl-parser/task';
    const API_QUERY_TASK_URL = 'https://aip.baidubce.com/rest/2.0/brain/online/v2/paddle-vl-parser/task/query';
    
    // Token 获取地址
    const TOKEN_URL = 'https://aip.baidubce.com/oauth/2.0/token';
    
    // 轮询配置
    const MAX_POLL_ATTEMPTS = 60;  // 最多轮询60次
    const POLL_INTERVAL = 3;       // 每次轮询间隔3秒
    
    // Layout 类型常量
    const LAYOUT_TEXT = 'text';
    const LAYOUT_TITLE = 'title';
    const LAYOUT_TABLE = 'table';
    const LAYOUT_IMAGE = 'image';
    const LAYOUT_FORMULA = 'formula';
    const LAYOUT_TABLE_CELL = 'table_cell';
    
    /**
     * HTTP 客户端
     * @var Client
     */
    protected $httpClient;
    
    /**
     * 缓存的 Access Token
     * @var string|null
     */
    protected $accessToken = null;
    
    /**
     * Token 缓存过期时间
     * @var int|null
     */
    protected $tokenExpiresAt = null;
    
    /**
     * 错误信息
     * @var string
     */
    public $lastError = '';
    
    /**
     * 错误码
     * @var int
     */
    public $lastErrorCode = 0;
    
    /**
     * 构造函数
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->httpClient = new Client([
            'timeout' => 60,
            'connect_timeout' => 30,
            'verify' => false,  // 禁用 SSL 证书验证
        ]);
    }
    
    /**
     * 检查服务是否已配置
     * 
     * @return bool
     */
    public function isConfigured()
    {
        $config = $this->getConfig();
        return !empty($config['api_key']) && !empty($config['secret_key']);
    }
    
    /**
     * 获取服务配置
     * 
     * @return array
     */
    protected function getConfig()
    {
        static $config = null;
        
        if ($config === null) {
            // 从数据库读取配置
            // 注意：表字段是 `key` 不是 `name`
            try {
                $rows = Yii::$app->db->createCommand(
                    "SELECT `key`, value FROM {{%addon_tutor_config}} WHERE `key` IN ('baidu_api_key', 'baidu_secret_key')"
                )->queryAll();
                
                foreach ($rows as $item) {
                    if ($item['key'] === 'baidu_api_key') {
                        $config['api_key'] = $item['value'];
                    } elseif ($item['key'] === 'baidu_secret_key') {
                        $config['secret_key'] = $item['value'];
                    }
                }
            } catch (\Exception $e) {
                Yii::warning('读取百度API配置失败: ' . $e->getMessage(), 'tutor');
            }
        }
        
        return $config ?? [];
    }
    
    /**
     * 获取 Access Token
     * 使用现有的 BaiduCorrectionService 的 Token 缓存
     * 
     * @return string|null
     */
    public function getAccessToken()
    {
        // 优先使用 BaiduCorrectionService 的 Token 缓存
        if (class_exists('\addons\TutorPro\common\services\BaiduCorrectionService')) {
            try {
                // 直接调用静态方法获取 Token（不需要检查 isConfigured，因为它要求 app_id）
                $config = BaiduCorrectionService::getBaiduConfig();
                if (!empty($config['api_key']) && !empty($config['secret_key'])) {
                    return BaiduCorrectionService::getAccessToken();
                }
            } catch (\Exception $e) {
                Yii::warning('获取百度Token失败: ' . $e->getMessage(), 'tutor');
            }
        }
        
        // 如果没有，尝试直接获取
        return $this->fetchAccessToken();
    }
    
    /**
     * 直接获取 Access Token
     * 
     * @return string|null
     */
    protected function fetchAccessToken()
    {
        // 检查缓存
        $cacheKey = 'baidu_paddle_vl_token';
        $cache = Yii::$app->cache;
        $cached = $cache->get($cacheKey);
        
        if ($cached && isset($cached['token']) && $cached['expires_at'] > time()) {
            return $cached['token'];
        }
        
        $config = $this->getConfig();
        if (empty($config['api_key']) || empty($config['secret_key'])) {
            $this->lastError = '百度API配置不完整';
            return null;
        }
        
        try {
            $response = $this->httpClient->post(self::TOKEN_URL, [
                'form_params' => [
                    'grant_type' => 'client_credentials',
                    'client_id' => $config['api_key'],
                    'client_secret' => $config['secret_key'],
                ],
            ]);
            
            $data = json_decode($response->getBody()->getContents(), true);
            
            if (isset($data['access_token'])) {
                $token = $data['access_token'];
                $expiresIn = $data['expires_in'] ?? 2592000; // 默认30天
                
                // 缓存 Token（提前5分钟过期）
                $cache->set($cacheKey, [
                    'token' => $token,
                    'expires_at' => time() + $expiresIn - 300,
                ], $expiresIn - 300);
                
                return $token;
            } else {
                $this->lastError = $data['error_description'] ?? '获取Token失败';
                $this->lastErrorCode = $data['error'] ?? 0;
                return null;
            }
        } catch (GuzzleException $e) {
            $this->lastError = '获取Token异常: ' . $e->getMessage();
            return null;
        }
    }
    
    /**
     * 清除 Token 缓存
     * 
     * @return bool
     */
    public function clearTokenCache()
    {
        $cacheKey = 'baidu_paddle_vl_token';
        $cache = Yii::$app->cache;
        
        // 同时清除 BaiduCorrectionService 的缓存
        if (class_exists('\addons\TutorPro\common\services\BaiduCorrectionService')) {
            try {
                $baiduService = new BaiduCorrectionService();
                $baiduService->clearTokenCache();
            } catch (\Exception $e) {
                // 忽略
            }
        }
        
        return $cache->delete($cacheKey);
    }
    
    /**
     * 提交文档解析任务
     * 
     * 支持两种方式（file_data 优先）：
     * 1. 本地文件路径 → 自动转为 base64
     * 2. HTTP URL → 使用 file_url 参数（需关闭 URL 防盗链）
     * 
     * @param string $imagePathOrUrl 图片路径或 HTTP URL
     * @param bool $analyzeChart 是否解析图表
     * @param string|null $fileName 自定义文件名（可选，默认从路径提取）
     * @return array ['success' => bool, 'task_id' => string, 'error' => string]
     */
    public function createTask($imagePathOrUrl, $analyzeChart = false, $fileName = null)
    {
        $accessToken = $this->getAccessToken();
        if (!$accessToken) {
            return [
                'success' => false,
                'error' => $this->lastError ?: '无法获取Access Token',
            ];
        }
        
        // 判断是 HTTP URL 还是本地文件
        $isUrl = preg_match('/^https?:\/\//i', $imagePathOrUrl);
        
        // 构建请求参数
        $params = [];
        
        if ($isUrl) {
            // 使用 file_url 方式（API 文档要求关闭 URL 防盗链）
            $params['file_url'] = $imagePathOrUrl;
            $params['file_name'] = $fileName ?? basename(parse_url($imagePathOrUrl, PHP_URL_PATH)) ?: 'document.jpg';
        } else {
            // 使用 file_data 方式（优先）
            if (!file_exists($imagePathOrUrl)) {
                return [
                    'success' => false,
                    'error' => '文件不存在: ' . $imagePathOrUrl,
                ];
            }
            
            $fileData = base64_encode(file_get_contents($imagePathOrUrl));
            $params['file_data'] = $fileData;
            $params['file_name'] = $fileName ?? basename($imagePathOrUrl);
        }
        
        if ($analyzeChart) {
            $params['analysis_chart'] = 'true';
        }
        
        try {
            $url = self::API_CREATE_TASK_URL . '?access_token=' . $accessToken;
            
            $response = $this->httpClient->post($url, [
                'headers' => [
                    'Content-Type' => 'application/x-www-form-urlencoded',
                ],
                'form_params' => $params,
            ]);
            
            $result = json_decode($response->getBody()->getContents(), true);
            
            // 记录原始响应
            Yii::info('PaddleOCR-VL 创建任务响应: ' . json_encode($result, JSON_UNESCAPED_UNICODE), 'tutor');
            
            if (isset($result['error_code']) && $result['error_code'] !== 0) {
                $this->lastError = $result['error_msg'] ?? '未知错误';
                $this->lastErrorCode = $result['error_code'];
                
                return [
                    'success' => false,
                    'error' => $this->lastError,
                    'error_code' => $this->lastErrorCode,
                ];
            }
            
            if (isset($result['result']['task_id'])) {
                return [
                    'success' => true,
                    'task_id' => $result['result']['task_id'],
                    'log_id' => $result['log_id'] ?? '',
                ];
            }
            
            $this->lastError = '响应格式异常';
            return [
                'success' => false,
                'error' => $this->lastError,
            ];
            
        } catch (GuzzleException $e) {
            $this->lastError = '请求异常: ' . $e->getMessage();
            Yii::error('PaddleOCR-VL 创建任务异常: ' . $e->getMessage(), 'tutor');
            
            return [
                'success' => false,
                'error' => $this->lastError,
            ];
        }
    }
    
    /**
     * 查询任务结果
     * 
     * @param string $taskId 任务ID
     * @return array
     */
    public function queryTask($taskId)
    {
        $accessToken = $this->getAccessToken();
        if (!$accessToken) {
            return [
                'success' => false,
                'error' => $this->lastError ?: '无法获取Access Token',
            ];
        }
        
        try {
            $url = self::API_QUERY_TASK_URL . '?access_token=' . $accessToken;
            
            $response = $this->httpClient->post($url, [
                'headers' => [
                    'Content-Type' => 'application/x-www-form-urlencoded',
                ],
                'form_params' => [
                    'task_id' => $taskId,
                ],
            ]);
            
            $result = json_decode($response->getBody()->getContents(), true);
            
            if (isset($result['error_code']) && $result['error_code'] !== 0) {
                $this->lastError = $result['error_msg'] ?? '未知错误';
                $this->lastErrorCode = $result['error_code'];
                
                return [
                    'success' => false,
                    'error' => $this->lastError,
                    'error_code' => $this->lastErrorCode,
                ];
            }
            
            $data = $result['result'] ?? [];
            
            return [
                'success' => true,
                'task_id' => $data['task_id'] ?? $taskId,
                'status' => $data['status'] ?? 'unknown',
                'task_error' => $data['task_error'] ?? null,
                'markdown_url' => $data['markdown_url'] ?? null,
                'parse_result_url' => $data['parse_result_url'] ?? null,
                'log_id' => $result['log_id'] ?? '',
            ];
            
        } catch (GuzzleException $e) {
            $this->lastError = '查询异常: ' . $e->getMessage();
            Yii::error('PaddleOCR-VL 查询任务异常: ' . $e->getMessage(), 'tutor');
            
            return [
                'success' => false,
                'error' => $this->lastError,
            ];
        }
    }
    
    /**
     * 提交并等待结果（同步调用）
     * 
     * @param string $imagePathOrUrl 图片路径或 HTTP URL
     * @param bool $analyzeChart 是否解析图表
     * @param int $maxAttempts 最大轮询次数
     * @param int $interval 轮询间隔（秒）
     * @param string|null $fileName 自定义文件名
     * @return array
     */
    public function parse($imagePathOrUrl, $analyzeChart = false, $maxAttempts = null, $interval = null, $fileName = null)
    {
        $maxAttempts = $maxAttempts ?? self::MAX_POLL_ATTEMPTS;
        $interval = $interval ?? self::POLL_INTERVAL;
        
        // 1. 提交任务
        $createResult = $this->createTask($imagePathOrUrl, $analyzeChart, $fileName);
        
        if (!$createResult['success']) {
            return [
                'success' => false,
                'error' => $createResult['error'],
                'stage' => 'create_task',
            ];
        }
        
        $taskId = $createResult['task_id'];
        Yii::info("PaddleOCR-VL 任务已提交: $taskId", 'tutor');
        
        // 2. 轮询等待结果
        for ($i = 0; $i < $maxAttempts; $i++) {
            sleep($interval);
            
            $queryResult = $this->queryTask($taskId);
            
            if (!$queryResult['success']) {
                // 查询失败继续尝试
                Yii::warning("PaddleOCR-VL 查询失败（尝试 {$i}/{$maxAttempts}）: " . $queryResult['error'], 'tutor');
                continue;
            }
            
            $status = $queryResult['status'];
            
            if ($status === 'success') {
                // 成功获取结果
                return [
                    'success' => true,
                    'task_id' => $taskId,
                    'status' => $status,
                    'markdown_url' => $queryResult['markdown_url'],
                    'parse_result_url' => $queryResult['parse_result_url'],
                ];
            }
            
            if ($status === 'failed') {
                return [
                    'success' => false,
                    'error' => $queryResult['task_error'] ?? '任务处理失败',
                    'stage' => 'processing',
                    'task_id' => $taskId,
                ];
            }
            
            // pending 或 processing，继续等待
            Yii::info("PaddleOCR-VL 任务进行中（尝试 {$i}/{$maxAttempts}）: $status", 'tutor');
        }
        
        return [
            'success' => false,
            'error' => '等待超时',
            'stage' => 'poll_timeout',
            'task_id' => $taskId,
        ];
    }
    
    /**
     * 从 URL 下载并解析结果
     * 
     * @param string $url JSON 结果文件的 URL
     * @return array
     */
    public function downloadAndParse($url)
    {
        if (empty($url)) {
            return [
                'success' => false,
                'error' => 'URL为空',
            ];
        }
        
        try {
            $response = $this->httpClient->get($url, [
                'timeout' => 120,
            ]);
            
            $content = $response->getBody()->getContents();
            $data = json_decode($content, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                return [
                    'success' => false,
                    'error' => 'JSON解析失败: ' . json_last_error_msg(),
                ];
            }
            
            return [
                'success' => true,
                'data' => $data,
            ];
            
        } catch (GuzzleException $e) {
            return [
                'success' => false,
                'error' => '下载失败: ' . $e->getMessage(),
            ];
        }
    }
    
    /**
     * 解析 PaddleOCR-VL 返回的文档结构
     * 
     * @param array $data parse_result_url 返回的 JSON 数据
     * @return array
     */
    public function parseDocumentStructure($data)
    {
        $result = [
            'success' => true,
            'file_name' => $data['file_name'] ?? '',
            'file_id' => $data['file_id'] ?? '',
            'pages' => [],
            'summary' => [
                'total_pages' => 0,
                'total_text_blocks' => 0,
                'total_tables' => 0,
                'total_images' => 0,
                'total_formulas' => 0,
            ],
        ];
        
        $pages = $data['pages'] ?? [];
        $result['summary']['total_pages'] = count($pages);
        
        foreach ($pages as $page) {
            $pageData = [
                'page_id' => $page['page_id'] ?? '',
                'page_num' => $page['page_num'] ?? 0,
                'text' => $page['text'] ?? '',
                'meta' => $page['meta'] ?? [],
                'layouts' => [],
                'tables' => [],
                'images' => [],
            ];
            
            // 统计各类型元素
            $textBlocks = 0;
            $tables = 0;
            $images = 0;
            $formulas = 0;
            
            // 解析 layouts
            $layouts = $page['layouts'] ?? [];
            foreach ($layouts as $layout) {
                $type = $layout['type'] ?? 'unknown';
                $layoutItem = [
                    'layout_id' => $layout['layout_id'] ?? '',
                    'type' => $type,
                    'text' => $layout['text'] ?? '',
                    'position' => $layout['position'] ?? [],
                ];
                
                $pageData['layouts'][] = $layoutItem;
                
                // 统计
                switch ($type) {
                    case 'text':
                    case 'title':
                        $textBlocks++;
                        break;
                    case 'table':
                        $tables++;
                        break;
                    case 'image':
                        $images++;
                        break;
                    case 'formula':
                    case 'display_formula':
                    case 'inline_formula':
                        $formulas++;
                        break;
                }
            }
            
            // 解析表格
            $pageTables = $page['tables'] ?? [];
            foreach ($pageTables as $table) {
                $tableData = [
                    'layout_id' => $table['layout_id'] ?? '',
                    'markdown' => $table['markdown'] ?? '',
                    'position' => $table['position'] ?? [],
                ];
                $pageData['tables'][] = $tableData;
            }
            
            // 解析图片
            $pageImages = $page['images'] ?? [];
            foreach ($pageImages as $img) {
                $imgData = [
                    'layout_id' => $img['layout_id'] ?? '',
                    'position' => $img['position'] ?? [],
                    'data_url' => $img['data_url'] ?? '',
                    'image_description' => $img['image_description'] ?? '',
                ];
                $pageData['images'][] = $imgData;
            }
            
            // 更新页面统计
            $pageData['stats'] = [
                'text_blocks' => $textBlocks,
                'tables' => $tables,
                'images' => $images,
                'formulas' => $formulas,
            ];
            
            // 更新全局统计
            $result['summary']['total_text_blocks'] += $textBlocks;
            $result['summary']['total_tables'] += $tables;
            $result['summary']['total_images'] += $images;
            $result['summary']['total_formulas'] += $formulas;

            $result['pages'][] = $pageData;
        }

        return $result;
    }

    /**
     * 提取文档中的所有公式（用于批改融合）
     *
     * 提取所有算式类型的内容，包括：
     * - display_formula: LaTeX 公式块
     * - text 中包含数字和运算符号的行
     *
     * @param array $document parseDocumentStructure 返回的结果
     * @return array 公式列表，每个元素包含 formula, position, y, x
     */
    public function extractFormulas($document)
    {
        $formulas = [];

        $pages = $document['pages'] ?? [];
        foreach ($pages as $page) {
            $layouts = $page['layouts'] ?? [];

            foreach ($layouts as $layout) {
                $type = $layout['type'] ?? '';
                $text = $layout['text'] ?? '';
                $position = $layout['position'] ?? [];
                $y = $position[1] ?? 0;
                $x = $position[0] ?? 0;

                if (empty($text)) {
                    continue;
                }

                // 处理公式块
                if ($type === 'display_formula') {
                    // 提取 LaTeX 中的算式
                    if (preg_match('/\$\$\s*([^\$]+)\s*\$\$/', $text, $matches)) {
                        $formula = $matches[1];
                        // 清理 LaTeX 命令
                        $formula = preg_replace('/\\\\([a-zA-Z]+|.)/', '', $formula);
                        $formula = preg_replace('/\{([^\}]*)\}/', '$1', $formula);
                        $formula = trim($formula);

                        // 标准化运算符号
                        $formula = str_replace(['×', '÷'], ['×', '÷'], $formula);

                        if (!empty($formula)) {
                            $formulas[] = [
                                'formula' => $formula,
                                'position' => $position,
                                'y' => $y,
                                'x' => $x,
                                'source' => 'display_formula',
                            ];
                        }
                    }
                }
                // 处理普通文本行中的算式
                elseif ($type === 'text') {
                    // 跳过标题和短文本
                    if (mb_strlen($text) < 3) {
                        continue;
                    }

                    // 跳过纯数字
                    if (preg_match('/^\d+$/', $text)) {
                        continue;
                    }

                    // 检测是否包含算式特征
                    $hasCalc = preg_match('/\d+\s*[×x÷\-\+\*\/\=]/u', $text);
                    if ($hasCalc) {
                        // 提取算式部分
                        if (preg_match('/(\d+\s*[×x÷\-\+\*\/\=]\d+(?:\s*[×x÷\-\+\*\/\=]\d+)*)/u', $text, $matches)) {
                            $formula = preg_replace('/\s+/', '', $matches[1]);
                            $formulas[] = [
                                'formula' => $formula,
                                'position' => $position,
                                'y' => $y,
                                'x' => $x,
                                'source' => 'text_line',
                            ];
                        }
                    }
                }
            }
        }

        return $formulas;
    }

    /**
     * 提取印刷体文本行（用于匹配题干）
     *
     * @param array $document parseDocumentStructure 返回的结果
     * @return array 文本行列表
     */
    public function extractPrintLines($document)
    {
        $lines = [];

        $pages = $document['pages'] ?? [];
        foreach ($pages as $page) {
            $layouts = $page['layouts'] ?? [];

            foreach ($layouts as $layout) {
                $type = $layout['type'] ?? '';
                $text = trim($layout['text'] ?? '');
                $position = $layout['position'] ?? [];
                $y = $position[1] ?? 0;
                $x = $position[0] ?? 0;

                // 只收集 text 和 title 类型
                if (in_array($type, ['text', 'title']) && !empty($text)) {
                    // 过滤纯数字和太短的文本
                    if (mb_strlen($text) >= 3 && !preg_match('/^\d+$/', $text)) {
                        $lines[] = [
                            'text' => $text,
                            'position' => $position,
                            'y' => $y,
                            'x' => $x,
                            'type' => $type,
                        ];
                    }
                }
            }
        }

        // 按 Y 坐标排序
        usort($lines, function($a, $b) {
            $yDiff = $a['y'] - $b['y'];
            if (abs($yDiff) > 20) {
                return $yDiff;
            }
            return $a['x'] - $b['x'];
        });

        return $lines;
    }

    /**
     * 下载并解析 Markdown 内容
     * 
     * @param string $url Markdown 文件的 URL
     * @return array
     */
    public function downloadMarkdown($url)
    {
        if (empty($url)) {
            return [
                'success' => false,
                'error' => 'URL为空',
            ];
        }
        
        try {
            $response = $this->httpClient->get($url, [
                'timeout' => 60,
            ]);
            
            $content = $response->getBody()->getContents();
            
            return [
                'success' => true,
                'content' => $content,
            ];
            
        } catch (GuzzleException $e) {
            return [
                'success' => false,
                'error' => '下载失败: ' . $e->getMessage(),
            ];
        }
    }
    
    /**
     * 从 Markdown 内容中提取试卷信息
     * 
     * 按方案文档"百度API试卷分析融合方案"要求提取：
     * - paper_info: 试卷标题、科目、年级、总分、附加分、时间限制
     * - scoring_rules: 分值规则（每空X分、共Y分）
     * 
     * @param string $markdown Markdown 内容
     * @return array ['paper_info' => [...], 'scoring_rules' => [...]]
     */
    public function extractPaperInfo($markdown)
    {
        $result = [
            'paper_info' => [
                'title' => '',
                'subject' => '',
                'grade' => '',
                'total_score' => 0,
                'bonus_score' => 0,
                'time_limit' => '',
            ],
            'scoring_rules' => [],
        ];
        
        if (empty($markdown)) {
            return $result;
        }
        
        // 提取标题（# 标题 或 第一行）
        if (preg_match('/^#\s*(.+)/m', $markdown, $m)) {
            $result['paper_info']['title'] = trim($m[1]);
        }
        
        // 提取总分和附加分：如 "满分:100 分 +10 分"
        if (preg_match('/满分[：:]\s*(\d+)\s*分\s*[+＋]\s*(\d+)\s*分/', $markdown, $m)) {
            $result['paper_info']['total_score'] = (int)$m[1];
            $result['paper_info']['bonus_score'] = (int)$m[2];
        } elseif (preg_match('/满分[：:]\s*(\d+)\s*分/', $markdown, $m)) {
            $result['paper_info']['total_score'] = (int)$m[1];
        }
        
        // 提取时间限制：如 "90分钟"、"时间：90分钟"
        if (preg_match('/时间[：:]\s*(\d+)\s*分钟/', $markdown, $m)) {
            $result['paper_info']['time_limit'] = $m[1] . '分钟';
        }
        
        // 提取科目和年级（如有）
        if (preg_match('/(数学|语文|英语|物理|化学|生物|历史|地理|政治)[期卷卷]/u', $markdown, $m)) {
            $result['paper_info']['subject'] = $m[1];
        }
        if (preg_match('/(一年级|二年级|三年级|四年级|五年级|六年级|初一|初二|初三|高一|高二|高三|[一二三四五六]年级|[上下]册)/u', $markdown, $m)) {
            $result['paper_info']['grade'] = $m[1];
        }
        
        // 提取分值规则（如 "一、填一填。(每空2分,共34分)"）
        if (preg_match_all('/([一二三四五六七八九十]+)[.、．]\s*([^\n（(]+)[（(]每[空题].*?(\d+)分.*?共(\d+)分[)）]/u', $markdown, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $idx => $match) {
                $sectionKey = 'section_' . ($idx + 1);
                $result['scoring_rules'][$sectionKey] = [
                    'name' => trim($match[1] . '. ' . $match[2]),
                    'score_per_slot' => (int)$match[3],
                    'total_slots' => (int)$match[4] / (int)$match[3],
                    'section_total' => (int)$match[4],
                ];
            }
        }
        
        return $result;
    }
    
    /**
     * 从 Markdown 内容中提取题目结构
     * 
     * @param string $markdown Markdown 内容
     * @return array 题目列表，每个包含 num, stem, score, section 等
     */
    public function parseMarkdownQuestions($markdown)
    {
        $questions = [];
        
        if (empty($markdown)) {
            return $questions;
        }
        
        // 提取总分和分值规则
        $scoreRule = [];
        if (preg_match('/每[空题].*?(\d+)分.*?共(\d+)分/', $markdown, $m)) {
            $scoreRule['per_slot'] = (int)$m[1];
            $scoreRule['section_total'] = (int)$m[2];
        }
        if (preg_match('/满分[：:]\s*(\d+)\s*分/', $markdown, $m)) {
            $scoreRule['total'] = (int)$m[1];
        }
        
        // 提取大题标题（如 "一、填一填。"）
        $sections = [];
        if (preg_match_all('/^[#\#]*\s*([一二三四五六七八九十]+[.、．]\s*[^\n]+)/mu', $markdown, $matches)) {
            foreach ($matches[1] as $idx => $section) {
                $sections[] = trim($section);
            }
        }
        
        // 按行解析题目
        $lines = explode("\n", $markdown);
        $currentQuestion = null;
        $currentSection = '';
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            // 跳过标题行和分隔线
            if (preg_match('/^#/', $line)) continue;
            if (preg_match('/^[-=]{3,}$/', $line)) continue;
            
            // 提取大题标题
            if (preg_match('/^([一二三四五六七八九十]+[.、．]\s*[^\n]+)/u', $line, $m)) {
                $currentSection = trim($m[1]);
                continue;
            }
            
            // 检测题目行：阿拉伯数字 + 句号 + 内容
            // 例如: "1. 36×3的积是()位数"
            if (preg_match('/^(\d+)[.、．、]\s*(.+)/u', $line, $m)) {
                // 保存上一题
                if ($currentQuestion !== null) {
                    $questions[] = $currentQuestion;
                }
                
                $currentQuestion = [
                    'num' => (int)$m[1],
                    'section' => $currentSection,
                    'stem' => $m[2],
                    'full_stem' => $line, // 包含所有内容（可能含多行）
                    'score_rule' => $scoreRule,
                ];
            } elseif ($currentQuestion !== null) {
                // 继续补充上一题的内容（可能是多行题干）
                // 检查是否包含LaTeX公式块
                if (preg_match('/\$\$[\s\S]+?\$\$/', $line) || preg_match('/\$[^\$]+\$/', $line)) {
                    $currentQuestion['full_stem'] .= "\n" . $line;
                    $currentQuestion['stem'] .= " " . preg_replace('/\$\$?([^\$]+)\$\$?/', '$1', $line);
                } elseif (preg_match('/^[（(]\d+分[)）]/', $line)) {
                    // 分值信息，如 "(5分)"
                    $currentQuestion['score'] = preg_replace('/[（(](\d+)分[)）]/', '$1', $line);
                }
            }
        }
        
        // 保存最后一题
        if ($currentQuestion !== null) {
            $questions[] = $currentQuestion;
        }
        
        return [
            'questions' => $questions,
            'sections' => $sections,
            'score_rule' => $scoreRule,
        ];
    }
    
    /**
     * 完整解析流程：提交任务 -> 获取结果 -> 解析结构
     * 
     * @param string $imagePathOrUrl 图片路径或 HTTP URL
     * @param bool $analyzeChart 是否解析图表
     * @param string|null $fileName 自定义文件名
     * @return array
     */
    public function analyze($imagePathOrUrl, $analyzeChart = false, $fileName = null)
    {
        // 1. 提交并等待结果
        $parseResult = $this->parse($imagePathOrUrl, $analyzeChart, null, null, $fileName);
        
        if (!$parseResult['success']) {
            return $parseResult;
        }
        
        // 保存原始API响应（供 DataFusionService 保存到数据库）
        $parseResult['raw_result'] = $parseResult;
        
        // 2. 下载并解析结果
        if (!empty($parseResult['parse_result_url'])) {
            $downloadResult = $this->downloadAndParse($parseResult['parse_result_url']);
            
            if ($downloadResult['success']) {
                $structure = $this->parseDocumentStructure($downloadResult['data']);
                $parseResult['document'] = $structure;
            } else {
                $parseResult['download_error'] = $downloadResult['error'];
            }
        }
        
        return $parseResult;
    }
    
    /**
     * 将解析结果转换为适合显示的文本格式
     * 
     * @param array $document parseDocumentStructure 返回的结果
     * @return string
     */
    public function toReadableText($document)
    {
        if (!isset($document['pages']) || empty($document['pages'])) {
            return '';
        }
        
        $output = [];
        
        foreach ($document['pages'] as $page) {
            $pageNum = $page['page_num'] + 1;
            $output[] = "=== 第 {$pageNum} 页 ===";
            
            // 按位置排序 layouts
            $layouts = $page['layouts'] ?? [];
            usort($layouts, function($a, $b) {
                $posA = $a['position'] ?? [0, 0, 0, 0];
                $posB = $b['position'] ?? [0, 0, 0, 0];
                
                // 先按Y坐标，再按X坐标
                $yDiff = ($posA[1] ?? 0) - ($posB[1] ?? 0);
                if (abs($yDiff) > 10) {
                    return $yDiff;
                }
                return ($posA[0] ?? 0) - ($posB[0] ?? 0);
            });
            
            foreach ($layouts as $layout) {
                $type = $layout['type'] ?? 'unknown';
                $text = trim($layout['text'] ?? '');
                
                if (empty($text)) {
                    continue;
                }
                
                // 根据类型添加标签
                $prefix = '';
                switch ($type) {
                    case 'title':
                        $prefix = '[标题] ';
                        break;
                    case 'table':
                        // 表格直接用 markdown 格式
                        $tableIdx = array_search($layout['layout_id'], array_column($page['tables'] ?? [], 'layout_id'));
                        if ($tableIdx !== false && isset($page['tables'][$tableIdx]['markdown'])) {
                            $output[] = "\n[表格]\n" . $page['tables'][$tableIdx]['markdown'] . "\n";
                        }
                        continue 2;
                    case 'formula':
                    case 'display_formula':
                        $prefix = '[公式] ';
                        break;
                    case 'image':
                        $prefix = '[图片] ';
                        break;
                }
                
                $output[] = $prefix . $text;
            }
            
            $output[] = '';
        }
        
        return implode("\n", $output);
    }
    
    /**
     * 测试接口连通性
     * 
     * @return array
     */
    public function test()
    {
        $accessToken = $this->getAccessToken();
        
        if (!$accessToken) {
            return [
                'success' => false,
                'error' => $this->lastError ?: '无法获取Access Token',
                'stage' => 'auth',
            ];
        }
        
        return [
            'success' => true,
            'message' => 'API配置正常，Token获取成功',
            'token_preview' => substr($accessToken, 0, 20) . '...',
        ];
    }
}
