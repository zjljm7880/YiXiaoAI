<?php
/**
 * 处理所有待处理的批改任务
 * 
 * 用法: php web/process_pending.php [task_id]
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);
set_time_limit(300); // 5分钟超时

defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'dev');

// 加载 Yii
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/yiisoft/yii2/Yii.php';

$config = require __DIR__ . '/config/web.php';
$app = new yii\web\Application($config);

use addons\TutorPro\common\models\Task;
use addons\TutorPro\common\services\EduTutorService;

$taskId = $argv[1] ?? null;

if ($taskId) {
    // 处理指定任务
    processTask($taskId);
} else {
    // 处理所有待处理任务
    processAll();
}

function processTask($taskId) {
    echo "处理任务: {$taskId}\n";
    
    $task = Task::findByTaskId($taskId);
    if (!$task) {
        echo "任务不存在\n";
        return;
    }
    
    echo "当前状态: {$task->status} / {$task->submit_status} / {$task->result_status}\n";
    
    try {
        // 获取图片路径
        $imageList = $task->getImageList();
        if (empty($imageList)) {
            echo "没有图片，跳过\n";
            return;
        }
        
        // 使用实际路径
        $webroot = dirname(__DIR__);
        $imagePath = $webroot . '/' . ltrim($imageList[0], '/');
        
        if (!file_exists($imagePath)) {
            echo "图片不存在: {$imagePath}\n";
            Task::markFailed($taskId, "图片文件不存在: {$imagePath}");
            return;
        }
        
        echo "图片路径: {$imagePath}\n";
        
        // 获取 MIME 类型
        $mimeType = mime_content_type($imagePath);
        $imageBase64 = base64_encode(file_get_contents($imagePath));
        
        echo "开始调用百度 OCR...\n";
        
        // 更新状态
        Task::updateTaskStatus($taskId, Task::STATUS_SUBMITTING);
        
        // 调用 OCR API
        $result = EduTutorService::analyzeHomework($imageBase64, $task->subject, $task->grade_level, $imagePath);
        
        echo "OCR 返回: " . substr(json_encode($result), 0, 500) . "\n";
        
        // 解析结果
        $parsed = parseResult($result, $task);
        
        // 更新结果
        Task::updateResultStatus($taskId, Task::RESULT_SUCCESS, $parsed);
        
        echo "✓ 任务完成\n";
        
    } catch (Exception $e) {
        echo "✗ 处理失败: " . $e->getMessage() . "\n";
        Task::markFailed($taskId, $e->getMessage());
    }
}

function processAll() {
    echo "=== 处理所有待处理任务 ===\n";
    
    $tasks = Task::getPendingTasks(100);
    echo "找到 " . count($tasks) . " 个待处理任务\n";
    
    $success = 0;
    $failed = 0;
    
    foreach ($tasks as $task) {
        echo "\n--- 处理 {$task->task_id} ---\n";
        
        try {
            processTask($task->task_id);
            $success++;
        } catch (Exception $e) {
            echo "错误: " . $e->getMessage() . "\n";
            $failed++;
        }
        
        // 每处理一个任务后检查是否超时
        if (connection_aborted()) {
            echo "连接中断，停止处理\n";
            break;
        }
    }
    
    echo "\n=== 完成 ===\n";
    echo "成功: {$success}\n";
    echo "失败: {$failed}\n";
}

function parseResult($result, $task) {
    $parsed = [
        'details' => [],
        'summary' => [],
        'corrected_image_url' => '',
    ];
    
    if (empty($result)) {
        return $parsed;
    }
    
    // 解析题目详情
    if (isset($result['details']) && is_array($result['details'])) {
        $parsed['details'] = $result['details'];
    } elseif (isset($result['data']['details'])) {
        $parsed['details'] = $result['data']['details'];
    }
    
    // 统计
    $total = count($parsed['details']);
    $correct = 0;
    $wrong = 0;
    
    foreach ($parsed['details'] as $detail) {
        if (isset($detail['is_correct']) && $detail['is_correct']) {
            $correct++;
        } elseif (isset($detail['correct_result']) && $detail['correct_result'] == 1) {
            $correct++;
        } else {
            $wrong++;
        }
    }
    
    $parsed['summary'] = [
        'total_questions' => $total,
        'correct_count' => $correct,
        'wrong_count' => $wrong,
        'unanswered_count' => 0,
    ];
    
    // 批改图片
    if (isset($result['corrected_image_url'])) {
        $parsed['corrected_image_url'] = $result['corrected_image_url'];
    }
    
    return $parsed;
}
