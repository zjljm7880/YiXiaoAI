<?php
/**
 * 调试页面：测试保存原始API数据
 * 
 * 访问：http://yixiaoai/tutor/debug_save_api.php
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/bootstrap.php';

use addons\TutorPro\common\services\DataFusionService;
use addons\TutorPro\common\services\PaddleVLService;
use addons\TutorPro\common\services\EduTutorService;
use addons\TutorPro\common\services\BaiduCorrectionService;
use addons\TutorPro\common\models\Task;

$debug = [];
$debug['开始时间'] = date('Y-m-d H:i:s');
$debug['错误'] = [];

// 检查图片路径
$testImagePath = isset($_GET['image']) ? $_GET['image'] : null;

// 默认测试图片
if (empty($testImagePath)) {
    // 查找最近的批改图片
    $uploadsDir = Yii::getAlias('@webroot') . '/uploads';
    if (is_dir($uploadsDir)) {
        $files = glob($uploadsDir . '/correction_*.{jpg,jpeg,png}', GLOB_BRACE);
        if (!empty($files)) {
            usort($files, function($a, $b) {
                return filemtime($b) - filemtime($a);
            });
            $testImagePath = $files[0];
        }
    }
}

$debug['测试图片'] = $testImagePath;

if (empty($testImagePath) || !file_exists($testImagePath)) {
    $debug['错误'][] = '测试图片不存在: ' . $testImagePath;
    echo json_encode($debug, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// 生成测试任务ID
$taskId = 'debug_' . time() . '_' . rand(1000, 9999);

// ========== 步骤1：创建任务记录 ==========
$debug['步骤1_创建任务'] = [];
try {
    $tableName = Task::getTableName();
    $debug['步骤1_创建任务']['表名'] = $tableName;
    
    // 检查表是否存在
    if (Yii::$app->db->getTableSchema($tableName) !== null) {
        Task::createTask(
            $taskId,
            1,
            '调试用户',
            'math',
            1,
            'homework',
            ['uploads/' . basename($testImagePath)]
        );
        $debug['步骤1_创建任务']['结果'] = '任务创建成功';
        $debug['步骤1_创建任务']['task_id'] = $taskId;
    } else {
        $debug['错误'][] = '表不存在: ' . $tableName;
    }
} catch (\Exception $e) {
    $debug['步骤1_创建任务']['错误'] = $e->getMessage();
    $debug['错误'][] = '步骤1失败: ' . $e->getMessage();
}

// ========== 步骤2：调用各个API ==========
$debug['步骤2_API调用'] = [];

// 读取图片为 base64
$mimeType = mime_content_type($testImagePath);
$imageBase64 = 'data:' . $mimeType . ';base64,' . base64_encode(file_get_contents($testImagePath));

// 2.1 PaddleVL
$debug['步骤2_API调用']['PaddleVL'] = [];
try {
    $paddleService = new PaddleVLService();
    $result = $paddleService->analyze($testImagePath, false);
    $debug['步骤2_API调用']['PaddleVL']['success'] = $result['success'] ?? false;
    $debug['步骤2_API调用']['PaddleVL']['raw_result类型'] = gettype($result['raw_result'] ?? null);
    $debug['步骤2_API调用']['PaddleVL']['raw_result_keys'] = is_array($result['raw_result'] ?? null) ? array_keys($result['raw_result']) : 'N/A';
    $paddleVLResult = $result['raw_result'] ?? null;
} catch (\Exception $e) {
    $debug['步骤2_API调用']['PaddleVL']['错误'] = $e->getMessage();
    $debug['错误'][] = 'PaddleVL失败: ' . $e->getMessage();
    $paddleVLResult = null;
}

// 2.2 PaperCut
$debug['步骤2_API调用']['PaperCut'] = [];
try {
    $result = EduTutorService::cutQuestions($imageBase64, true, false);
    $debug['步骤2_API调用']['PaperCut']['success'] = $result['success'] ?? false;
    $debug['步骤2_API调用']['PaperCut']['raw_response_exists'] = isset($result['raw_response']);
    $debug['步骤2_API调用']['PaperCut']['raw_result_exists'] = isset($result['raw_result']);
    // cutQuestions 返回 raw_response，需要转换为 raw_result
    $paperCutResult = isset($result['raw_result']) 
        ? $result 
        : ['raw_result' => $result['raw_response'] ?? $result, 'success' => $result['success'] ?? false];
    $debug['步骤2_API调用']['PaperCut']['转换后raw_result类型'] = gettype($paperCutResult['raw_result']);
} catch (\Exception $e) {
    $debug['步骤2_API调用']['PaperCut']['错误'] = $e->getMessage();
    $debug['错误'][] = 'PaperCut失败: ' . $e->getMessage();
    $paperCutResult = null;
}

// 2.3 Correct
$debug['步骤2_API调用']['Correct'] = [];
try {
    $result = BaiduCorrectionService::correct($testImagePath);
    $debug['步骤2_API调用']['Correct']['success'] = $result['success'] ?? false;
    $debug['步骤2_API调用']['Correct']['raw_result类型'] = gettype($result['raw_result'] ?? null);
    $correctResult = $result['raw_result'] ?? null;
} catch (\Exception $e) {
    $debug['步骤2_API调用']['Correct']['错误'] = $e->getMessage();
    $debug['错误'][] = 'Correct失败: ' . $e->getMessage();
    $correctResult = null;
}

// 2.4 DocAnalysis
$debug['步骤2_API调用']['DocAnalysis'] = [];
try {
    $result = EduTutorService::docAnalysis($imageBase64);
    $debug['步骤2_API调用']['DocAnalysis']['success'] = $result['success'] ?? false;
    $debug['步骤2_API调用']['DocAnalysis']['raw_result类型'] = gettype($result['raw_result'] ?? null);
    $docAnalysisResult = $result['raw_result'] ?? null;
} catch (\Exception $e) {
    $debug['步骤2_API调用']['DocAnalysis']['错误'] = $e->getMessage();
    $debug['错误'][] = 'DocAnalysis失败: ' . $e->getMessage();
    $docAnalysisResult = null;
}

// ========== 步骤3：调用 DataFusionService ==========
$debug['步骤3_DataFusion'] = [];
try {
    $fusionService = new DataFusionService();
    
    $debug['步骤3_DataFusion']['传入参数'] = [
        'paddleVLResult类型' => gettype($paddleVLResult),
        'paperCutResult类型' => gettype($paperCutResult),
        'correctResult类型' => gettype($correctResult),
        'docAnalysisResult类型' => gettype($docAnalysisResult),
    ];
    
    // 调用融合
    $fusionResult = $fusionService->fuseWithResults(
        $taskId,
        $paddleVLResult,
        $paperCutResult,
        $correctResult,
        $docAnalysisResult,
        ['subject' => 'math', 'grade_level' => 1]
    );
    
    $debug['步骤3_DataFusion']['融合成功'] = $fusionResult['success'] ?? false;
    $debug['步骤3_DataFusion']['融合状态'] = $fusionResult['fusion_status'] ?? 'unknown';
    $debug['步骤3_DataFusion']['API成功标志'] = $fusionResult['api_success_flags'] ?? [];
    
} catch (\Exception $e) {
    $debug['步骤3_DataFusion']['错误'] = $e->getMessage();
    $debug['错误'][] = 'DataFusion失败: ' . $e->getMessage();
}

// ========== 步骤4：检查数据库保存结果 ==========
$debug['步骤4_数据库检查'] = [];
try {
    $row = Yii::$app->db->createCommand(
        "SELECT task_id, raw_paddle_vl, raw_paper_cut, raw_correct, raw_doc_analysis, 
                LENGTH(raw_paddle_vl) as paddle_len, 
                LENGTH(raw_paper_cut) as paper_len,
                LENGTH(raw_correct) as correct_len,
                LENGTH(raw_doc_analysis) as doc_len
         FROM {$tableName} 
         WHERE task_id = :task_id"
    )->bindValue(':task_id', $taskId)->queryOne();
    
    if ($row) {
        $debug['步骤4_数据库检查']['记录存在'] = true;
        $debug['步骤4_数据库检查']['raw_paddle_vl长度'] = $row['paddle_len'] ?? 0;
        $debug['步骤4_数据库检查']['raw_paper_cut长度'] = $row['paper_len'] ?? 0;
        $debug['步骤4_数据库检查']['raw_correct长度'] = $row['correct_len'] ?? 0;
        $debug['步骤4_数据库检查']['raw_doc_analysis长度'] = $row['doc_len'] ?? 0;
        
        // 检查是否都有数据
        $allSaved = ($row['paddle_len'] > 0 || $row['paper_len'] > 0 || $row['correct_len'] > 0);
        $debug['步骤4_数据库检查']['全部保存成功'] = $allSaved;
        
        if (!$allSaved) {
            $debug['错误'][] = '数据库中没有保存原始API数据！';
        }
    } else {
        $debug['步骤4_数据库检查']['记录存在'] = false;
        $debug['错误'][] = '数据库中找不到任务记录';
    }
} catch (\Exception $e) {
    $debug['步骤4_数据库检查']['错误'] = $e->getMessage();
    $debug['错误'][] = '数据库检查失败: ' . $e->getMessage();
}

// ========== 调试 DataFusionService 内部状态 ==========
$debug['DataFusionService_内部状态'] = [];
try {
    // 重新创建 fusionService 检查内部状态
    $fusionService2 = new DataFusionService();
    
    // 模拟传入参数
    $fusionService2->paddleVLResult = $paddleVLResult !== null 
        ? (isset($paddleVLResult['raw_result']) ? $paddleVLResult : ['raw_result' => $paddleVLResult])
        : [];
    $fusionService2->paperCutResult = $paperCutResult !== null 
        ? (isset($paperCutResult['raw_result']) ? $paperCutResult : ['raw_result' => $paperCutResult])
        : [];
    $fusionService2->correctResult = $correctResult !== null 
        ? (isset($correctResult['raw_result']) ? $correctResult : ['raw_result' => $correctResult])
        : [];
    $fusionService2->docAnalysisResult = $docAnalysisResult !== null 
        ? (isset($docAnalysisResult['raw_result']) ? $docAnalysisResult : ['raw_result' => $docAnalysisResult])
        : [];
    
    $debug['DataFusionService_内部状态']['paddleVLResult_raw_result_exists'] = isset($fusionService2->paddleVLResult['raw_result']);
    $debug['DataFusionService_内部状态']['paperCutResult_raw_result_exists'] = isset($fusionService2->paperCutResult['raw_result']);
    $debug['DataFusionService_内部状态']['correctResult_raw_result_exists'] = isset($fusionService2->correctResult['raw_result']);
    $debug['DataFusionService_内部状态']['docAnalysisResult_raw_result_exists'] = isset($fusionService2->docAnalysisResult['raw_result']);
    
} catch (\Exception $e) {
    $debug['DataFusionService_内部状态']['错误'] = $e->getMessage();
}

$debug['结束时间'] = date('Y-m-d H:i:s');

// 输出结果
header('Content-Type: application/json; charset=utf-8');
echo json_encode($debug, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
