<?php
/**
 * 调试页面：模拟 processSync 的完整流程
 * 
 * 访问：http://yixiaoai/tutor/debug_process_sync.php
 */

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/bootstrap.php';

use addons\TutorPro\common\services\DataFusionService;
use addons\TutorPro\common\services\PaddleVLService;
use addons\TutorPro\common\services\EduTutorService;
use addons\TutorPro\common\services\BaiduCorrectionService;
use addons\TutorPro\common\models\Task;

$log = [];
$log['开始时间'] = date('Y-m-d H:i:s');
$log['错误'] = [];

// 1. 查找测试图片
$uploadsDir = Yii::getAlias('@webroot') . '/uploads';
$testImage = null;
if (is_dir($uploadsDir)) {
    $files = glob($uploadsDir . '/correction_*.{jpg,jpeg,png}', GLOB_BRACE);
    if (!empty($files)) {
        usort($files, function($a, $b) { return filemtime($b) - filemtime($a); });
        $testImage = $files[0];
    }
}

if (!$testImage || !file_exists($testImage)) {
    die("没有找到测试图片，上传一张后再试\n");
}

$log['测试图片'] = $testImage;

// 2. 创建测试任务
$taskId = 'debug_sync_' . time();
$log['taskId'] = $taskId;

try {
    $tableName = Task::getTableName();
    $log['表名'] = $tableName;
    
    Task::createTask($taskId, 1, 'Debug', 'math', 1, 'homework', ['uploads/' . basename($testImage)]);
    $log['任务创建'] = '成功';
} catch (\Exception $e) {
    $log['任务创建'] = '失败: ' . $e->getMessage();
}

// 3. 读取图片为 base64
$mimeType = mime_content_type($testImage);
$imageBase64 = 'data:' . $mimeType . ';base64,' . base64_encode(file_get_contents($testImage));

// 4. 调用各个API（模拟 processSync 的逻辑）
$log['API调用'] = [];

// 4.1 PaddleVL
$log['API调用']['PaddleVL'] = [];
try {
    $paddleService = new PaddleVLService();
    $paddleResult = $paddleService->analyze($testImage, false);
    
    $log['API调用']['PaddleVL']['success'] = $paddleResult['success'] ?? false;
    $log['API调用']['PaddleVL']['hasRawResult'] = isset($paddleResult['raw_result']);
    
    // 提取 raw_result（processSync 的逻辑）
    $paddleVLResult = $paddleResult['raw_result'] ?? null;
    $log['API调用']['PaddleVL']['rawResultType'] = gettype($paddleVLResult);
    $log['API调用']['PaddleVL']['paddleVLResultIsNull'] = ($paddleVLResult === null);
} catch (\Exception $e) {
    $log['API调用']['PaddleVL']['error'] = $e->getMessage();
    $paddleVLResult = null;
}

// 4.2 PaperCut
$log['API调用']['PaperCut'] = [];
try {
    $paperCutResultRaw = EduTutorService::paperCutAnalyze($imageBase64);
    
    $log['API调用']['PaperCut']['success'] = $paperCutResultRaw['success'] ?? false;
    $log['API调用']['PaperCut']['keys'] = array_keys($paperCutResultRaw);
    $log['API调用']['PaperCut']['hasRawResult'] = isset($paperCutResultRaw['raw_result']);
    
    // 提取 raw_result（processSync 的逻辑）
    $paperCutResult = $paperCutResultRaw['raw_result'] ?? null;
    $log['API调用']['PaperCut']['paperCutResultType'] = gettype($paperCutResult);
    $log['API调用']['PaperCut']['paperCutResultIsNull'] = ($paperCutResult === null);
} catch (\Exception $e) {
    $log['API调用']['PaperCut']['error'] = $e->getMessage();
    $paperCutResult = null;
}

// 4.3 Correct
$log['API调用']['Correct'] = [];
try {
    $correctResultRaw = BaiduCorrectionService::correct($testImage);
    
    $log['API调用']['Correct']['success'] = $correctResultRaw['success'] ?? false;
    $log['API调用']['Correct']['hasRawResult'] = isset($correctResultRaw['raw_result']);
    
    // 提取 raw_result（processSync 的逻辑）
    $correctResult = $correctResultRaw['raw_result'] ?? null;
    $log['API调用']['Correct']['correctResultType'] = gettype($correctResult);
    $log['API调用']['Correct']['correctResultIsNull'] = ($correctResult === null);
} catch (\Exception $e) {
    $log['API调用']['Correct']['error'] = $e->getMessage();
    $correctResult = null;
}

// 4.4 DocAnalysis
$log['API调用']['DocAnalysis'] = [];
try {
    $docAnalysisResultRaw = EduTutorService::docAnalysis($imageBase64);
    
    $log['API调用']['DocAnalysis']['success'] = $docAnalysisResultRaw['success'] ?? false;
    $log['API调用']['DocAnalysis']['keys'] = array_keys($docAnalysisResultRaw);
    $log['API调用']['DocAnalysis']['hasRawResult'] = isset($docAnalysisResultRaw['raw_result']);
    
    // 提取 raw_result（processSync 的逻辑）
    $docAnalysisResult = $docAnalysisResultRaw['raw_result'] ?? null;
    $log['API调用']['DocAnalysis']['docAnalysisResultType'] = gettype($docAnalysisResult);
    $log['API调用']['DocAnalysis']['docAnalysisResultIsNull'] = ($docAnalysisResult === null);
} catch (\Exception $e) {
    $log['API调用']['DocAnalysis']['error'] = $e->getMessage();
    $docAnalysisResult = null;
}

// 5. 调用 DataFusionService::fuseWithResults（模拟 processSync 的逻辑）
$log['DataFusion'] = [];
try {
    $fusionService = new DataFusionService();
    
    // 记录传入参数的类型
    $log['DataFusion']['传入参数'] = [
        'paddleVLResult' => ['type' => gettype($paddleVLResult), 'isNull' => ($paddleVLResult === null)],
        'paperCutResult' => ['type' => gettype($paperCutResult), 'isNull' => ($paperCutResult === null)],
        'correctResult' => ['type' => gettype($correctResult), 'isNull' => ($correctResult === null)],
        'docAnalysisResult' => ['type' => gettype($docAnalysisResult), 'isNull' => ($docAnalysisResult === null)],
    ];
    
    // 调用融合（processSync 的逻辑）
    $fusionResult = $fusionService->fuseWithResults(
        $taskId,
        $paddleVLResult,
        $paperCutResult,
        $correctResult,
        $docAnalysisResult,
        ['subject' => 'math', 'grade_level' => 1]
    );
    
    $log['DataFusion']['success'] = $fusionResult['success'] ?? false;
    $log['DataFusion']['fusionStatus'] = $fusionResult['fusion_status'] ?? 'unknown';
    $log['DataFusion']['apiFlags'] = $fusionResult['api_success_flags'] ?? [];
    $log['DataFusion']['errors'] = $fusionResult['errors'] ?? [];
    $log['DataFusion']['hasSlots'] = !empty($fusionResult['slots']);
    $log['DataFusion']['slotCount'] = count($fusionResult['slots'] ?? []);
    
} catch (\Exception $e) {
    $log['DataFusion']['error'] = $e->getMessage();
    $log['DataFusion']['trace'] = $e->getTraceAsString();
}

// 6. 检查数据库保存结果
$log['数据库检查'] = [];
try {
    $row = Yii::$app->db->createCommand(
        "SELECT task_id, status, fusion_status, 
                LENGTH(raw_correct) as clen, 
                LENGTH(raw_paddle_vl) as plen,
                LENGTH(raw_paper_cut) as paplen,
                LENGTH(raw_doc_analysis) as dlen
         FROM {$tableName} 
         WHERE task_id = :task_id"
    )->bindValue(':task_id', $taskId)->queryOne();
    
    if ($row) {
        $log['数据库检查']['记录存在'] = true;
        $log['数据库检查']['raw_correct长度'] = (int)$row['clen'];
        $log['数据库检查']['raw_paddle_vl长度'] = (int)$row['plen'];
        $log['数据库检查']['raw_paper_cut长度'] = (int)$row['paplen'];
        $log['数据库检查']['raw_doc_analysis长度'] = (int)$row['dlen'];
        
        $totalSaved = (int)$row['clen'] + (int)$row['plen'] + (int)$row['paplen'] + (int)$row['dlen'];
        $log['数据库检查']['总保存长度'] = $totalSaved;
        $log['数据库检查']['保存成功'] = ($totalSaved > 0);
    } else {
        $log['数据库检查']['记录存在'] = false;
    }
} catch (\Exception $e) {
    $log['数据库检查']['error'] = $e->getMessage();
}

$log['结束时间'] = date('Y-m-d H:i:s');

// 输出
header('Content-Type: application/json; charset=utf-8');
echo json_encode($log, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
