<?php
/**
 * V2数据融合测试页面 - 使用正确的表名和数据库配置
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ========== 配置 ==========
define('DB_DSN', 'mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4');
define('DB_USER', 'yixiao');
define('DB_PASS', '402203');

// ========== 数据库连接 ==========
function getDb() {
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function getTaskTable() {
    return 'rf_addon_tutor_task';
}

$taskTable = getTaskTable();

// 获取任务ID
$taskId = $_GET['task_id'] ?? '';
$action = $_GET['action'] ?? 'list';
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>V2数据融合测试</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
        .container { max-width: 1400px; margin: 0 auto; background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        h1 { color: #333; border-bottom: 2px solid #4CAF50; padding-bottom: 10px; }
        h2 { color: #666; margin-top: 30px; }
        .task-list { margin: 20px 0; }
        .task-item { padding: 10px; margin: 5px 0; background: #f9f9f9; border-left: 4px solid #4CAF50; }
        .task-item a { text-decoration: none; color: #2196F3; }
        .task-item:hover { background: #e9e9e9; }
        .section { margin: 20px 0; padding: 15px; background: #fafafa; border-radius: 4px; }
        .api-section { margin: 10px 0; padding: 10px; background: #fff; border: 1px solid #ddd; border-radius: 4px; }
        .api-success { border-left: 4px solid #4CAF50; }
        .api-failed { border-left: 4px solid #f44336; }
        .question { margin: 15px 0; padding: 15px; background: #fff; border: 1px solid #e0e0e0; border-radius: 4px; }
        .question-title { font-weight: bold; color: #333; margin-bottom: 10px; }
        .slot { margin: 10px 0; padding: 10px; background: #f5f5f5; border-radius: 4px; }
        .correct { background: #e8f5e9; border-left: 4px solid #4CAF50; }
        .wrong { background: #ffebee; border-left: 4px solid #f44336; }
        .info-row { margin: 5px 0; }
        .label { font-weight: bold; color: #666; min-width: 120px; display: inline-block; }
        .value { color: #333; }
        .error { color: #f44336; }
        .success { color: #4CAF50; }
        pre { background: #263238; color: #aed581; padding: 15px; border-radius: 4px; overflow-x: auto; font-size: 12px; }
        .summary { background: #e3f2fd; padding: 15px; border-radius: 4px; margin: 20px 0; }
        .btn { padding: 8px 16px; background: #4CAF50; color: white; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; }
        .btn:hover { background: #45a049; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { padding: 8px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #f5f5f5; font-weight: bold; }
    </style>
</head>
<body>
<div class="container">
    <h1>📊 V2数据融合测试</h1>

<?php
try {
    $pdo = getDb();

    if ($action === 'test' && !empty($taskId)) {
        // 测试指定任务
        testFusion($pdo, $taskId, $taskTable);
    } elseif ($action === 'list') {
        // 显示任务列表
        showTaskList($pdo, $taskTable);
    } else {
        echo '<p class="error">请选择要测试的任务</p>';
        showTaskList($pdo, $taskTable);
    }
} catch (Exception $e) {
    echo '<p class="error">错误: ' . htmlspecialchars($e->getMessage()) . '</p>';
    echo '<pre>' . $e->getTraceAsString() . '</pre>';
}
?>

</div>
</body>
</html>

<?php

function showTaskList($pdo, $taskTable) {
    $stmt = $pdo->query("
        SELECT task_id, student_name, status, created_at
        FROM {$taskTable}
        WHERE raw_correct IS NOT NULL AND raw_correct != '' AND raw_correct != 'null'
        ORDER BY created_at DESC
        LIMIT 20
    ");

    $tasks = $stmt->fetchAll();

    echo '<div class="task-list">';
    echo '<h2>最近批改任务（显示有批改数据的）</h2>';
    echo '<p>表名: ' . $taskTable . '，共 ' . count($tasks) . ' 个任务</p>';

    if (count($tasks) === 0) {
        echo '<p class="error">没有找到符合条件的任务</p>';
        return;
    }

    echo '<table>';
    echo '<tr><th>任务ID</th><th>学生</th><th>状态</th><th>创建时间</th><th>操作</th></tr>';

    foreach ($tasks as $row) {
        $statusClass = $row['status'] === 'completed' ? 'success' : ($row['status'] === 'failed' ? 'error' : '');
        echo '<tr>';
        echo '<td>' . htmlspecialchars($row['task_id']) . '</td>';
        echo '<td>' . htmlspecialchars($row['student_name'] ?? '-') . '</td>';
        echo '<td class="' . $statusClass . '">' . htmlspecialchars($row['status']) . '</td>';
        echo '<td>' . date('Y-m-d H:i', strtotime($row['created_at'])) . '</td>';
        echo '<td><a href="?action=test&task_id=' . urlencode($row['task_id']) . '" class="btn">测试V2</a></td>';
        echo '</tr>';
    }

    echo '</table>';
    echo '</div>';
}

function testFusion($pdo, $taskId, $taskTable) {
    echo '<p><a href="?action=list" class="btn">← 返回列表</a></p>';

    // 查询任务数据
    $stmt = $pdo->prepare("SELECT * FROM {$taskTable} WHERE task_id = ?");
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();

    if (!$task) {
        echo '<p class="error">任务不存在: ' . htmlspecialchars($taskId) . '</p>';
        return;
    }

    echo '<h2>任务信息</h2>';
    echo '<div class="section">';
    echo '<div class="info-row"><span class="label">任务ID:</span><span class="value">' . htmlspecialchars($task['task_id']) . '</span></div>';
    echo '<div class="info-row"><span class="label">学生:</span><span class="value">' . htmlspecialchars($task['student_name'] ?? '-') . '</span></div>';
    echo '<div class="info-row"><span class="label">状态:</span><span class="value">' . htmlspecialchars($task['status']) . '</span></div>';
    echo '<div class="info-row"><span class="label">创建时间:</span><span class="value">' . $task['created_at'] . '</span></div>';
    echo '</div>';

    // 检查原始API数据
    echo '<h2>原始API数据状态</h2>';

    $apiChecks = [
        'raw_paddle_vl' => 'PaddleVL',
        'raw_paper_cut' => 'PaperCut',
        'raw_correct' => 'Correct',
        'raw_doc_analysis' => 'DocAnalysis',
    ];

    foreach ($apiChecks as $field => $name) {
        $data = $task[$field] ?? '';
        $hasData = !empty($data) && $data !== 'null' && $data !== '[]';
        $class = $hasData ? 'api-success' : 'api-failed';
        $status = $hasData ? '✅ 有数据 (' . strlen($data) . '字节)' : '❌ 无数据';

        echo '<div class="api-section ' . $class . '">';
        echo '<strong>' . $name . '</strong>: ' . $status;
        if ($hasData) {
            $decoded = json_decode($data, true);
            if ($field === 'raw_paper_cut' && isset($decoded['qus_result'])) {
                echo ' - 题目数: ' . count($decoded['qus_result']);
            }
            if ($field === 'raw_correct' && isset($decoded['result']['task_result']['imageResults'])) {
                $slotCount = 0;
                foreach ($decoded['result']['task_result']['imageResults'] as $ir) {
                    $slotCount += count($ir['result'] ?? []);
                }
                echo ' - Slot数: ' . $slotCount;
            }
        }
        echo '</div>';
    }

    // 执行V2融合
    echo '<h2>V2融合执行</h2>';

    // 加载V2服务（require_once 已加载类）

    // 解析原始数据
    $paperCutData = json_decode($task['raw_paper_cut'] ?? 'null', true);
    $correctData = json_decode($task['raw_correct'] ?? 'null', true);
    $docAnalysisData = json_decode($task['raw_doc_analysis'] ?? 'null', true);
    $paddleData = json_decode($task['raw_paddle_vl'] ?? 'null', true);

    // 包装为标准格式
    $paperCutResult = $paperCutData ? ['raw_result' => $paperCutData, 'success' => true] : null;
    $correctResult = $correctData ? ['raw_result' => $correctData, 'success' => true] : null;
    $docAnalysisResult = $docAnalysisData ? ['raw_result' => $docAnalysisData, 'success' => true] : null;
    $paddleResult = $paddleData ? ['raw_result' => $paddleData, 'success' => true] : null;

    echo '<div class="section">';
    echo '<p>开始执行V2融合...</p>';

    try {
        $fusionService = new DataFusionServiceV2();
        $fusionResult = $fusionService->fuse(
            $taskId,
            $paddleResult,
            $paperCutResult,
            $correctResult,
            $docAnalysisResult
        );

        if ($fusionResult['success']) {
            echo '<p class="success">✅ V2融合成功！</p>';
        } else {
            echo '<p class="error">❌ V2融合失败: ' . htmlspecialchars($fusionResult['fusion_error'] ?? '未知错误') . '</p>';
        }

        echo '</div>';

        // 显示融合结果
        if (!empty($fusionResult['questions'])) {
            echo '<h2>V2融合结果</h2>';

            // 统计信息
            $summary = $fusionResult['summary'] ?? [];
            echo '<div class="summary">';
            echo '<h3>统计信息</h3>';
            echo '<div class="info-row"><span class="label">总题目数:</span><span class="value">' . intval($summary['total']) . '</span></div>';
            echo '<div class="info-row"><span class="label">正确:</span><span class="value success">' . intval($summary['correct']) . '</span></div>';
            echo '<div class="info-row"><span class="label">错误:</span><span class="value error">' . intval($summary['wrong']) . '</span></div>';
            echo '<div class="info-row"><span class="label">正确率:</span><span class="value">' . ($summary['accuracy'] ?? 0) . '%</span></div>';
            echo '</div>';

            // 题目详情
            echo '<h2>题目详情（' . count($fusionResult['questions']) . '个大题）</h2>';

            foreach ($fusionResult['questions'] as $qIndex => $question) {
                echo '<div class="question">';
                echo '<div class="question-title">';
                echo '📌 大题' . ($qIndex + 1) . ': ';
                echo '题号=' . ($question['question_num'] ?: '?');
                echo ' | 类型=' . ($question['type_name'] ?? '未知');
                echo ' | 分值=' . ($question['score'] ?: 0) . '分';
                echo '</div>';

                echo '<div class="info-row"><span class="label">题干:</span><span class="value">' . htmlspecialchars($question['stem'] ?: '-') . '</span></div>';
                echo '<div class="info-row"><span class="label">Correct Slots:</span><span class="value">' . count($question['correct_slots']) . '</span></div>';

                // 遍历correct_slots
                foreach ($question['correct_slots'] as $sIndex => $slot) {
                    $isCorrect = ($slot['correctResult'] ?? 0) === 1;
                    $class = $isCorrect ? 'correct' : 'wrong';

                    echo '<div class="slot ' . $class . '">';
                    echo '<strong>Slot ' . ($sIndex + 1) . ':</strong> ';
                    echo $isCorrect ? '✅ 正确' : '❌ 错误';
                    if (isset($slot['slot_count'])) {
                        echo ' (含' . $slot['slot_count'] . '个子slot)';
                    }
                    echo '<br>';

                    echo '<div class="info-row"><span class="label">学生答案:</span><span class="value">' . htmlspecialchars($slot['student_answer'] ?? '-') . '</span></div>';
                    echo '<div class="info-row"><span class="label">正确答案:</span><span class="value">' . htmlspecialchars($slot['correct_answer'] ?? '-') . '</span></div>';

                    if (!empty($slot['merged_reason'])) {
                        $reason = mb_substr($slot['merged_reason'], 0, 200);
                        echo '<div class="info-row"><span class="label">批改理由:</span><span class="value">' . htmlspecialchars($reason) . '</span></div>';
                    }

                    echo '</div>';
                }

                echo '</div>';
            }

            // 输出完整JSON
            echo '<h2>完整融合结果JSON</h2>';
            echo '<pre>' . json_encode($fusionResult['standard_result'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . '</pre>';
        }

    } catch (Exception $e) {
        echo '<p class="error">融合异常: ' . htmlspecialchars($e->getMessage()) . '</p>';
        echo '<pre>' . $e->getTraceAsString() . '</pre>';
    }
}

?>
