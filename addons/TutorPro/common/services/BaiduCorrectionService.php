<?php

namespace addons\TutorPro\common\services;

use Yii;
use yii\base\Exception;

/**
 * 百度作业批改服务 - 独立服务类
 *
 * 专门封装百度 correct_edu API 的调用，独立于 EduTutorService
 *
 * @author 佳明
 */
class BaiduCorrectionService
{
    /**
     * 百度 API 地址
     */
    const BAIDU_CORRECT_API = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu';
    const BAIDU_TOKEN_URL = 'https://aip.baidubce.com/oauth/2.0/token';

    /**
     * Token 缓存
     */
    private static $tokenCache = [];

    /**
     * Token 缓存有效期（秒）- 25天
     */
    const TOKEN_CACHE_TTL = 2160000;

    /**
     * 轮询配置
     * 注意：百度批改API处理较慢，需要充足的重试次数
     * MAX_POLL_ATTEMPTS * POLL_INTERVAL = 最大总等待时间
     */
    const MAX_POLL_ATTEMPTS = 100; // 最多轮询次数（至少10次，确保稳定）
    const POLL_INTERVAL = 2;       // 轮询间隔（秒）

    /**
     * 检查服务是否已配置
     *
     * @return bool
     */
    public static function isConfigured()
    {
        $config = self::getBaiduConfig();
        return !empty($config['app_id']) && !empty($config['api_key']) && !empty($config['secret_key']);
    }

    /**
     * 获取百度配置
     *
     * @return array
     */
    public static function getBaiduConfig()
    {
        // 从数据库读取配置
        // 注意：表字段是 key 不是 name
        $config = Yii::$app->db->createCommand(
            "SELECT `key`, value FROM {{%addon_tutor_config}} WHERE `key` IN ('baidu_app_id', 'baidu_api_key', 'baidu_secret_key')"
        )->queryAll();

        $result = [];
        foreach ($config as $item) {
            $result[$item['key']] = $item['value'];
        }

        return [
            'app_id' => $result['baidu_app_id'] ?? '',
            'api_key' => $result['baidu_api_key'] ?? '',
            'secret_key' => $result['baidu_secret_key'] ?? '',
        ];
    }

    /**
     * 获取 Access Token
     *
     * @return string
     * @throws Exception
     */
    public static function getAccessToken()
    {
        $cacheKey = 'baidu_correction_token';

        // 检查内存缓存
        if (isset(self::$tokenCache[$cacheKey])) {
            return self::$tokenCache[$cacheKey];
        }

        // 检查 Redis 缓存
        try {
            $cached = Yii::$app->redis->get($cacheKey);
            if ($cached) {
                self::$tokenCache[$cacheKey] = $cached;
                return $cached;
            }
        } catch (\Exception $e) {
            Yii::warning('Redis 读取失败: ' . $e->getMessage());
        }

        // 获取新 Token
        $config = self::getBaiduConfig();
        if (empty($config['api_key']) || empty($config['secret_key'])) {
            throw new Exception('百度 OCR 未配置，请先在后台设置 API Key 和 Secret Key');
        }

        $tokenUrl = self::BAIDU_TOKEN_URL . '?' . http_build_query([
            'grant_type' => 'client_credentials',
            'client_id' => $config['api_key'],
            'client_secret' => $config['secret_key'],
        ]);

        $response = self::httpGet($tokenUrl);

        if (isset($response['access_token'])) {
            $token = $response['access_token'];

            // 存入缓存
            self::$tokenCache[$cacheKey] = $token;
            try {
                Yii::$app->redis->setex($cacheKey, self::TOKEN_CACHE_TTL, $token);
            } catch (\Exception $e) {
                Yii::warning('Redis 写入失败: ' . $e->getMessage());
            }

            return $token;
        }

        throw new Exception('获取百度 Token 失败: ' . ($response['error_description'] ?? json_encode($response)));
    }

    /**
     * 清除 Token 缓存
     *
     * @return bool
     */
    public static function clearTokenCache()
    {
        $cacheKey = 'baidu_correction_token';
        unset(self::$tokenCache[$cacheKey]);

        try {
            return Yii::$app->redis->del($cacheKey) > 0;
        } catch (\Exception $e) {
            Yii::warning('清除 Token 缓存失败: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 批改作业图片
     *
     * @param string $imagePath 本地图片路径
     * @param bool $onlySplit 是否只切题（不批改）
     * @param int $timeout 超时时间（秒）
     * @return array
     * @throws Exception
     */
    public static function correct($imagePath, $onlySplit = false, $timeout = 120)
    {
        if (!file_exists($imagePath)) {
            throw new Exception('图片文件不存在: ' . $imagePath);
        }

        // 读取图片并转为 Base64
        $imageData = file_get_contents($imagePath);
        if ($imageData === false) {
            throw new Exception('无法读取图片文件');
        }
        $base64Image = base64_encode($imageData);

        // 获取 Token
        $accessToken = self::getAccessToken();

        // 1. 创建批改任务
        $taskId = self::createTask($accessToken, $base64Image, $onlySplit);
        Yii::info("批改任务创建成功: {$taskId}");

        // 2. 轮询获取结果
        $startTime = time();
        $result = null;
        $lastError = null;

        for ($i = 0; $i < self::MAX_POLL_ATTEMPTS; $i++) {
            sleep(self::POLL_INTERVAL);

            try {
                $result = self::getResult($accessToken, $taskId);

                // 检查是否完成
                if (self::isResultCompleted($result)) {
                    Yii::info("批改完成，耗时 " . (time() - $startTime) . " 秒");
                    return self::parseResult($result);
                }

                // 检查是否有错误（但忽略 Pending/Running 状态）
                if (isset($result['error_code'])) {
                    $errorCode = $result['error_code'];
                    $errorMsg = $result['error_msg'] ?? '未知错误';

                    // error_code: 1 "Pending" 表示任务还在排队中，继续等待
                    // error_code: 2 "Running" 表示任务正在处理中，继续等待
                    // 这两种状态是正常的，不应该中断轮询
                    if (($errorCode == 1 && $errorMsg === 'Pending') ||
                        ($errorCode == 2 && $errorMsg === 'Running')) {
                        Yii::info("任务排队/处理中，继续等待... (第 " . ($i + 1) . " / " . self::MAX_POLL_ATTEMPTS . " 次轮询)");
                        continue;
                    }

                    // error_code: 282604/282605 等表示图片格式问题，直接报错
                    if ($errorCode == 216201 || $errorCode == 216200) {
                        $lastError = "图片格式错误: {$errorCode}, {$errorMsg}";
                        break;
                    }

                    // 其他错误码才报错（但不中断轮询，继续尝试）
                    Yii::warning("批改轮询遇到错误，继续等待: [{$errorCode}] {$errorMsg} (第 " . ($i + 1) . " 次)");
                    continue;  // 改为继续轮询，而不是中断
                }

            } catch (\Exception $e) {
                $lastError = $e->getMessage();
            }

            // 超时检查
            if ((time() - $startTime) > $timeout) {
                throw new Exception('批改超时');
            }
        }

        throw new Exception('批改失败: ' . ($lastError ?? '未知错误'));
    }

    /**
     * 创建批改任务
     *
     * @param string $accessToken
     * @param string $base64Image
     * @param bool $onlySplit
     * @return string 任务ID
     * @throws Exception
     */
    public static function createTask($accessToken, $base64Image, $onlySplit = false)
    {
        $url = self::BAIDU_CORRECT_API . '/create_task?access_token=' . $accessToken;

        $params = [
            'image' => $base64Image,
            'only_split' => $onlySplit,
        ];

        $response = self::httpPost($url, $params);

        // 百度 API 有时返回 error_code: 1 但仍然有 result.task_id
        // 优先检查 task_id 是否存在
        $taskId = $response['result']['task_id'] ?? $response['task_id'] ?? null;

        if (!empty($taskId)) {
            return $taskId;
        }

        // 没有 task_id，检查是否有错误
        if (isset($response['error_code'])) {
            $errorCode = $response['error_code'];
            $errorMsg = $response['error_msg'] ?? '未知错误';

            // error_code: 1 "Pending" 可能是百度内部状态，不一定是错误
            // 再次检查 result 字段
            if (isset($response['result']['task_id'])) {
                return $response['result']['task_id'];
            }

            throw new Exception("创建任务失败: [{$errorCode}] {$errorMsg}");
        }

        Yii::error('创建任务失败，响应: ' . json_encode($response), 'tutor');
        throw new Exception('创建任务失败: 未返回 task_id，响应: ' . json_encode($response));
    }

    /**
     * 获取批改结果
     *
     * @param string $accessToken
     * @param string $taskId
     * @return array
     * @throws Exception
     */
    public static function getResult($accessToken, $taskId)
    {
        $url = self::BAIDU_CORRECT_API . '/get_result?access_token=' . $accessToken;

        $response = self::httpPost($url, ['task_id' => $taskId]);

        return $response;
    }

    /**
     * 检查结果是否完成
     *
     * @param array $result
     * @return bool
     */
    public static function isResultCompleted($result)
    {
        // 方式1: isAllFinished 字段
        if (isset($result['isAllFinished']) && $result['isAllFinished'] === true) {
            return true;
        }

        // 方式2: error_code = 0
        if (isset($result['error_code']) && $result['error_code'] == 0) {
            return true;
        }

        // 方式3: 有 imageResults 数据
        if (isset($result['imageResults']) && !empty($result['imageResults'])) {
            return true;
        }

        return false;
    }

    /**
     * 解析批改结果
     *
     * 百度 correct_edu API 返回格式：
     * {
     *   "imageResults": [{
     *     "result": [{
     *       "type": 4,
     *       "questionId": "xxx",
     *       "slot": [{
     *         "correctResult": 1,  // 1=正确, 2=错误, 0=未答
     *         "reason": "...",
     *         "handwritingArea": {...},
     *         "slotId": "..."
     *       }]
     *     }]
     *   }]
     * }
     *
     * @param array $result 百度API返回的原始结果
     * @param array|null $docParseResult 文档解析结果（可选，用于获取题目文本）
     * @return array
     */
    public static function parseResult($result, $docParseResult = null)
    {
        $questions = [];
        
        // 解析文档结构，获取题目和公式信息
        $docInfo = [];
        if ($docParseResult && isset($docParseResult['pages'])) {
            foreach ($docParseResult['pages'] as $page) {
                if (isset($page['layouts'])) {
                    foreach ($page['layouts'] as $layout) {
                        $layoutId = $layout['layout_id'] ?? '';
                        $type = $layout['type'] ?? '';
                        $text = $layout['text'] ?? '';
                        $position = $layout['position'] ?? [];
                        
                        // 存储文本和公式
                        if ($text) {
                            $docInfo[$layoutId] = [
                                'type' => $type,
                                'text' => $text,
                                'position' => $position,
                            ];
                        }
                    }
                }
            }
        }

        if (isset($result['imageResults']) && is_array($result['imageResults'])) {
            foreach ($result['imageResults'] as $imageResult) {
                if (isset($imageResult['result']) && is_array($imageResult['result'])) {
                    foreach ($imageResult['result'] as $questionBlock) {
                        $questionId = $questionBlock['questionId'] ?? '';
                        $questionType = $questionBlock['type'] ?? 0;
                        $slots = $questionBlock['slot'] ?? [];

                        // 提取 questionBlock 级别的 questionArea（部分 API 返回中 questionArea 在 block 上而非 slot 上）
                        $blockQuestionArea = $questionBlock['questionArea'] ?? [];

                        foreach ($slots as $slot) {
                            $correctResult = $slot['correctResult'] ?? null;  // 1=正确, 2=错误, 0=未答
                            $reason = $slot['reason'] ?? '';
                            $handwritingArea = $slot['handwritingArea'] ?? [];
                            // 优先使用 slot 级别的 questionArea，回退到 questionBlock 级别
                            $questionArea = $slot['questionArea'] ?? $blockQuestionArea;
                            $slotId = $slot['slotId'] ?? '';
                            
                            // 提取坐标信息（供 DataFusionService 融合排序使用）
                            $location = [];
                            
                            // questionArea 可能是数组或对象，统一取第一个元素
                            $qArea = $questionArea;
                            if (is_array($questionArea) && isset($questionArea[0]) && is_array($questionArea[0])) {
                                $qArea = $questionArea[0];
                            }
                            
                            if (!empty($qArea)) {
                                // questionArea 格式可能有三种:
                                // 1. {left_x, left_y, right_x, right_y} — 百度correct API常用格式
                                // 2. {left, top, width, height}
                                // 3. {points: [{x,y},...]}
                                if (isset($qArea['left_x'])) {
                                    $location = [
                                        'left' => (int)$qArea['left_x'],
                                        'top' => (int)$qArea['left_y'],
                                        'width' => (int)(($qArea['right_x'] ?? $qArea['left_x']) - $qArea['left_x']),
                                        'height' => (int)(($qArea['right_y'] ?? $qArea['left_y']) - $qArea['left_y']),
                                    ];
                                } elseif (isset($qArea['left'])) {
                                    $location = [
                                        'left' => $qArea['left'] ?? 0,
                                        'top' => $qArea['top'] ?? 0,
                                        'width' => $qArea['width'] ?? 0,
                                        'height' => $qArea['height'] ?? 0,
                                    ];
                                } elseif (isset($qArea['points'][0])) {
                                    $location = [
                                        'left' => $qArea['points'][0]['x'] ?? 0,
                                        'top' => $qArea['points'][0]['y'] ?? 0,
                                        'width' => 0,
                                        'height' => 0,
                                        'points' => $qArea['points'],
                                    ];
                                }
                            } elseif (!empty($handwritingArea)) {
                                // 回退到 handwritingArea
                                if (isset($handwritingArea['left_x'])) {
                                    $location = [
                                        'left' => (int)$handwritingArea['left_x'],
                                        'top' => (int)$handwritingArea['left_y'],
                                        'width' => (int)(($handwritingArea['right_x'] ?? $handwritingArea['left_x']) - $handwritingArea['left_x']),
                                        'height' => (int)(($handwritingArea['right_y'] ?? $handwritingArea['left_y']) - $handwritingArea['left_y']),
                                    ];
                                } elseif (isset($handwritingArea['left'])) {
                                    $location = [
                                        'left' => $handwritingArea['left'] ?? 0,
                                        'top' => $handwritingArea['top'] ?? 0,
                                        'width' => $handwritingArea['width'] ?? 0,
                                        'height' => $handwritingArea['height'] ?? 0,
                                    ];
                                } elseif (isset($handwritingArea['points'][0])) {
                                    $location = [
                                        'left' => $handwritingArea['points'][0]['x'] ?? 0,
                                        'top' => $handwritingArea['points'][0]['y'] ?? 0,
                                        'width' => 0,
                                        'height' => 0,
                                        'points' => $handwritingArea['points'],
                                    ];
                                }
                            }

                            // 转换 correctResult 为布尔值
                            // 1 = 正确 (true)
                            // 2 = 错误 (false)
                            // 0 = 未答 (null)
                            $isCorrect = null;
                            if ($correctResult === 1) {
                                $isCorrect = true;
                            } elseif ($correctResult === 2) {
                                $isCorrect = false;
                            }

                            // 从 reason 中提取学生答案和正确答案
                            $studentAnswer = '';
                            $correctAnswer = '';
                            $formula = '';  // 原始公式（如 260×3=780）
                            
                            // 提取学生答案 - 多种模式
                            // 优先级从高到低：先匹配最精确的模式
                            $patterns = [
                                '/用户将[^\s，。,.]*写为\s*([^\s，。,.、；;！!？?\n]{1,50})/u',  // 用户将减号写为加号
                                '/用户结果[为:：]\s*([^\s，。,.、；;！!？?\n]{1,50})/u',         // 用户结果为2
                                '/用户填写的结果?\s*[:：为是]?\s*([^\s，。,.，。、；;！!？?\n]{1,50})/u',           // 用户填写的结果780
                                '/用户作答结果?\s*[:：为是]?\s*([^\s，。,.，。、；;！!？?\n]{1,50})/u',          // 用户作答结果780
                                '/最终结果[^，。]*?识别为\s*(\d+[^\s，。,.，。、；;！!？?\n]{0,20})/u',         // 最终结果...识别为528
                                '/识别为\s*(\d+[^\s，。,.，。、；;！!？?\n]{0,20})/u',                       // 识别为528
                                '/学生填写结果?\s*[:：为是]?\s*([^\s，。,.，。、；;！!？?\n]{1,50})/u',          // 学生填写结果780
                                '/学生作答结果?\s*[:：为是]?\s*([^\s，。,.，。、；;！!？?\n]{1,50})/u',          // 学生作答结果780
                                '/计算结果\s*[:：为是]?\s*([^\s，。,.，。、；;！!？?\n]{1,50})/u',              // 计算结果780
                                '/结果\s*[:：为是]?\s*([\d]+[^\s，。,.，。、；;！!？?\n]{0,20})/u',             // 结果780
                                '/得出结果\s*([^\s，。,.，。、；;！!？?\n]{1,50})/u',                         // 得出结果384千克
                                // 脱式计算："算式=结果，作答结果正确/错误" → 提取结果
                                '/[=＝]\s*(\d+)\s*[,，]\s*作答结果/u',
                            ];
                            
                            foreach ($patterns as $pattern) {
                                if (preg_match($pattern, $reason, $matches)) {
                                    // 双捕获组模式（脱式计算），取等号后的值
                                    $studentAnswer = count($matches) >= 3 ? trim($matches[2]) : trim($matches[1]);
                                    // 清理答案，移除句尾标点
                                    $studentAnswer = preg_replace('/[，。,.、；;！!？?]+$/u', '', $studentAnswer);
                                    break;
                                }
                            }
                            
                            // 回退：取reason中最后一个等号后的数值（脱式计算的最终结果）
                            if (empty($studentAnswer)) {
                                if (preg_match_all('/\d+\s*[=＝]\s*(\d+)/u', $reason, $eqMatches)) {
                                    $lastEq = count($eqMatches[1]) - 1;
                                    if ($lastEq >= 0) {
                                        $studentAnswer = trim($eqMatches[1][$lastEq]);
                                    }
                                }
                            }
                            
                            // 提取正确答案 - 多种模式
                            // 优先级从高到低：先匹配最精确的模式（Python算法 + PHP原有模式合并）
                            $correctPatterns = [
                                '/经计算[^\s=]*[=＝]\s*(\d+)/u',                                                           // 经计算85×7=595
                                '/计算结果[为:：]\s*(\d+)/u',                                                               // 计算结果为790
                                '/答案为\s*([^\s，。,.、；;！!？?\n]{1,50})/u',                                            // 答案为384千克
                                '/共卖出\s*(\d+)\s*千克/u',                                                                  // 共卖出384千克
                                '/共买了?\s*(\d+)\s*千克/u',                                                                 // 共买/共买了384千克
                                '/正确(?:和|结果)(?:应为|为|是|:|：)?\s*([^\s，。,.，。、；;！!？?\n]{1,50})/u',  // 正确结果780 / 正确和应为456
                                '/正确计算结果\s*(?:为|是|应)?\s*([^\s，。,.，。、；;！!？?\n]{1,50})/u',      // 正确计算结果应为790
                                '/正确值\s*(?:为|是)?\s*([^\s，。,.，。、；;！!？?\n]{1,50})/u',              // 正确值一致
                                '/标准答案\s*(?:为|是)?\s*([^\s，。,.，。、；;！!？?\n]{1,50})/u',              // 标准答案
                            ];
                            
                            foreach ($correctPatterns as $pattern) {
                                if (preg_match($pattern, $reason, $matches)) {
                                    $correctAnswer = trim($matches[1]);
                                    $correctAnswer = preg_replace('/[，。,.、；;！!？?]+$/u', '', $correctAnswer);
                                    if (!in_array($correctAnswer, ['一致', '不符', '错误', '正确', '判定'])) {
                                        break;
                                    }
                                    $correctAnswer = '';
                                }
                            }
                            
                            // 修正：如果reason中存在"结果XXX正确"模式（脱式计算的最终结果），
                            // 且该值比已提取的值更靠后/更大（说明是后续计算的结果），则覆盖
                            // 如 "正确和应为456，后续456×2结果912正确" → 应取912而非456
                            if (!empty($correctAnswer) && preg_match_all('/结果\s*(\d+)\s*正确/u', $reason, $resultMatches)) {
                                foreach ($resultMatches[1] as $finalResult) {
                                    $finalResult = trim($finalResult);
                                    // 如果"结果XXX正确"中的XXX数值大于当前正确答案，说明是最终结果
                                    // 或者reason位置更靠后（通过字符串位置判断）
                                    if (is_numeric($finalResult) && is_numeric($correctAnswer)) {
                                        $posFinal = mb_strpos($reason, '结果' . $finalResult . '正确');
                                        $posCurrent = mb_strpos($reason, $correctAnswer);
                                        if ($posFinal !== false && $posCurrent !== false && $posFinal > $posCurrent) {
                                            $correctAnswer = $finalResult;
                                        }
                                    }
                                }
                            }
                            
                            // 回退：如果reason含"作答结果正确"，正确答案 = 最后一个等号后的值
                            if (empty($correctAnswer) && preg_match('/作答结果正确/u', $reason)) {
                                if (preg_match_all('/\d+\s*[=＝]\s*(\d+)/u', $reason, $eqMatches)) {
                                    $lastEq = count($eqMatches[1]) - 1;
                                    if ($lastEq >= 0) {
                                        $correctAnswer = trim($eqMatches[1][$lastEq]);
                                    }
                                }
                            }
                            
                            // 回退：从"结果XXX正确"中提取最终正确答案
                            // 如 "456×2结果912正确" → 912
                            if (empty($correctAnswer) && preg_match('/结果\s*(\d+)\s*正确/u', $reason, $rm)) {
                                $correctAnswer = trim($rm[1]);
                            }
                            
                            // 最终回退：取最后一个等号后的值
                            if (empty($correctAnswer)) {
                                if (preg_match_all('/\d+\s*[=＝]\s*(\d+)/u', $reason, $eqMatches)) {
                                    $lastEq = count($eqMatches[1]) - 1;
                                    if ($lastEq >= 0) {
                                        $correctAnswer = trim($eqMatches[1][$lastEq]);
                                    }
                                }
                            }
                            
                            // 提取算式 - 从 reason 中提取数学算式
                            if (preg_match('/(\d+[×xX*\+\-\/÷]\d+(?:[×xX*\+\-\/÷]\d+)*\s*[=＝]\s*\d+)/u', $reason, $matches)) {
                                $formula = $matches[1];
                            }
                            
                            // 如果 reason 中没有公式，但有 "该题为 XXX 的计算题"，提取出来
                            if (!$formula && preg_match('/该题为\s*([^\s，。,.，。、；;！!？?\n]{5,50})/u', $reason, $matches)) {
                                $formula = trim($matches[1]);
                                if (strpos($formula, '的计算题') !== false) {
                                    $formula = str_replace('的计算题', '', $formula);
                                }
                            }
                            
                            // 尝试从 reason 中提取算式的答案部分
                            if ($formula && !$correctAnswer) {
                                // 匹配 算式=答案 或 算式 = 答案
                                if (preg_match('/[=＝]\s*(\d+)\s*(?:,|，|$|与|符合|一致)/u', $reason, $matches)) {
                                    $correctAnswer = trim($matches[1]);
                                }
                                // 匹配 "应为XXX" 或 "正确结果XXX"
                                if (preg_match('/(?:应为|是)\s*(\d+)/u', $reason, $matches)) {
                                    $correctAnswer = trim($matches[1]);
                                }
                            }

                            $question = [
                                'question_id' => $questionId,
                                'slot_id' => $slotId,
                                'type' => $questionType,
                                'correct' => $isCorrect,  // true/false/null
                                'correct_result' => $correctResult,  // 1/2/0
                                'formula' => $formula,  // 算式（如 260×3=780）
                                'student_answer' => $studentAnswer,  // 学生答案
                                'correct_answer' => $correctAnswer,  // 正确答案
                                'solution_approach' => $reason,  // 解题思路（完整reason）
                                'reason' => $reason,  // 批改理由（原始）
                                'handwriting_area' => $handwritingArea,  // 手写区域坐标
                                'location' => $location,  // 题目区域坐标（供融合排序使用）
                            ];

                            $questions[] = $question;
                        }
                    }
                }
            }
        }

        // 统计正确/错误/未答
        $correct = 0;
        $wrong = 0;
        $unanswered = 0;

        foreach ($questions as $q) {
            if ($q['correct'] === true) {
                $correct++;
            } elseif ($q['correct'] === false) {
                $wrong++;
            } else {
                $unanswered++;
            }
        }

        return [
            'success' => true,
            'task_id' => $result['task_id'] ?? '',
            'questions' => $questions,
            'summary' => [
                'total' => count($questions),
                'correct' => $correct,
                'wrong' => $wrong,
                'unanswered' => $unanswered,
                'accuracy' => count($questions) > 0 ? round($correct / count($questions) * 100, 1) : 0,
            ],
            'doc_parse' => $docParseResult,  // 文档解析原始数据（如果提供了）
            'raw_result' => $result,
        ];
    }

    /**
     * HTTP GET 请求
     *
     * @param string $url
     * @return array
     */
    private static function httpGet($url)
    {
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new Exception('HTTP GET 失败: ' . $error);
        }

        return json_decode($response, true) ?? [];
    }

    /**
     * HTTP POST 请求（JSON 格式）
     *
     * @param string $url
     * @param array $params
     * @return array
     */
    private static function httpPost($url, $params)
    {
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($params),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_0, // 强制 HTTP 1.0
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json; charset=utf-8',
            ],
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new Exception('HTTP POST 失败: ' . $error);
        }

        // 百度 API 有时会返回纯文本错误信息
        $decoded = json_decode($response, true);
        if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
            // 尝试解析为 key=value 格式
            if (preg_match('/error_code=(\d+)/', $response, $matches)) {
                return [
                    'error_code' => $matches[1],
                    'error_msg' => $response,
                ];
            }
            throw new Exception('响应解析失败: ' . substr($response, 0, 200));
        }

        return $decoded ?? [];
    }
}
