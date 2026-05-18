<?php
/**
 * 调试页面：测试保存原始API数据 - 详细版
 * 
 * 访问：http://yixiaoai/debug_save.php
 */

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/config/bootstrap.php';

use addons\TutorPro\common\services\DataFusionService;
use addons\TutorPro\common\services\PaddleVLService;
use addons\TutorPro\common\services\EduTutorService;
use addons\TutorPro\common\services\BaiduCorrectionService;
use addons\TutorPro\common\models\Task;

$log = [];
$log['time'] = date('Y-m-d H:i:s');

// 1. 检查表名
$tableName = Task::getTableName();
$log['tableName'] = $tableName;
$log['tableExists'] = Yii::$app->db->getTableSchema($tableName) !== null;

// 2. 查找测试图片
$uploadsDir = Yii::getAlias('@webroot') . '/uploads';
$testImage = null;
if (is_dir($uploadsDir)) {
    $files = glob($uploadsDir . '/correction_*.{jpg,jpeg,png}', GLOB_BRACE);
    if (!empty($files)) {
        usort($files, function($a, $b) { return filemtime($b) - filemtime($a); });
        $testImage = $files[0];
    }
}
$log['testImage'] = $testImage;
$log['testImageExists'] = $testImage && file_exists($testImage);

if (!$testImage || !file_exists($testImage)) {
    die("没有找到测试图片，上传一张后再试\n");
}

// 3. 创建测试任务
$taskId = 'debug_' . time();
$log['taskId'] = $taskId;

try {
    Task::createTask($taskId, 1, 'Test', 'math', 1, 'homework', ['uploads/' . basename($testImage)]);
    $log['taskCreated'] = true;
} catch (\Exception $e) {
    $log['taskCreated'] = false;
    $log['taskError'] = $e->getMessage();
}

// 4. 调用各个API
$mimeType = mime_content_type($testImage);
$imageBase64 = 'data:' . $mimeType . ';base64,' . base64_encode(file_get_contents($testImage));

// PaddleVL
$log['paddle'] = [];
try {
    $svc = new PaddleVLService();
    $r = $svc->analyze($testImage, false);
    $log['paddle']['success'] = $r['success'] ?? false;
    $log['paddle']['hasRawResult'] = isset($r['raw_result']);
    $log['paddle']['rawResultType'] = gettype($r['raw_result'] ?? null);
    $paddleData = $r['raw_result'] ?? null;
} catch (\Exception $e) {
    $log['paddle']['error'] = $e->getMessage();
    $paddleData = null;
}

// PaperCut
$log['paperCut'] = [];
try {
    $r = EduTutorService::paperCutAnalyze($imageBase64);
    $log['paperCut']['success'] = $r['success'] ?? false;
    $log['paperCut']['hasRawResult'] = isset($r['raw_result']);
    $log['paperCut']['rawResultType'] = gettype($r['raw_result'] ?? null);
    $log['paperCut']['keys'] = array_keys($r);
    $paperCutData = isset($r['raw_result']) ? $r : ['raw_result' => $r['raw_result'] ?? $r, 'success' => $r['success'] ?? false];
} catch (\Exception $e) {
    $log['paperCut']['error'] = $e->getMessage();
    $paperCutData = null;
}

// Correct
$log['correct'] = [];
try {
    $r = BaiduCorrectionService::correct($testImage);
    $log['correct']['success'] = $r['success'] ?? false;
    $log['correct']['hasRawResult'] = isset($r['raw_result']);
    $log['correct']['rawResultType'] = gettype($r['raw_result'] ?? null);
    $correctData = $r['raw_result'] ?? null;
} catch (\Exception $e) {
    $log['correct']['error'] = $e->getMessage();
    $correctData = null;
}

// DocAnalysis
$log['docAnalysis'] = [];
try {
    $r = EduTutorService::docAnalysis($imageBase64);
    $log['docAnalysis']['success'] = $r['success'] ?? false;
    $log['docAnalysis']['hasRawResult'] = isset($r['raw_result']);
    $log['docAnalysis']['rawResultType'] = gettype($r['raw_result'] ?? null);
    $log['docAnalysis']['keys'] = array_keys($r);
    $docData = $r['raw_result'] ?? null;
} catch (\Exception $e) {
    $log['docAnalysis']['error'] = $e->getMessage();
    $docData = null;
}

// 5. 调用 DataFusionService
$log['fusion'] = [];
try {
    $fusion = new DataFusionService();
    $fusionResult = $fusion->fuseWithResults(
        $taskId,
        $paddleData,
        $paperCutData,
        $correctData,
        $docData,
        ['subject' => 'math', 'grade_level' => 1]
    );
    $log['fusion']['success'] = $fusionResult['success'] ?? false;
    $log['fusion']['status'] = $fusionResult['fusion_status'] ?? 'unknown';
    $log['fusion']['apiFlags'] = $fusionResult['api_success_flags'] ?? [];
    $log['fusion']['errors'] = $fusionResult['errors'] ?? [];
} catch (\Exception $e) {
    $log['fusion']['error'] = $e->getMessage();
    $log['fusion']['trace'] = $e->getTraceAsString();
}

// 6. 检查数据库
$log['dbCheck'] = [];
try {
    $row = Yii::$app->db->createCommand(
        "SELECT LENGTH(raw_correct) as clen, LENGTH(raw_paddle_vl) as plen, 
                LENGTH(raw_paper_cut) as paplen, LENGTH(raw_doc_analysis) as dlen
         FROM {$tableName} WHERE task_id = :tid"
    )->bindValue(':tid', $taskId)->queryOne();
    
    if ($row) {
        $log['dbCheck']['found'] = true;
        $log['dbCheck']['raw_correct_len'] = (int)$row['clen'];
        $log['dbCheck']['raw_paddle_vl_len'] = (int)$row['plen'];
        $log['dbCheck']['raw_paper_cut_len'] = (int)$row['paplen'];
        $log['dbCheck']['raw_doc_analysis_len'] = (int)$row['dlen'];
    } else {
        $log['dbCheck']['found'] = false;
    }
} catch (\Exception $e) {
    $log['dbCheck']['error'] = $e->getMessage();
}

// 输出
header('Content-Type: application/json; charset=utf-8');
echo json_encode($log, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
