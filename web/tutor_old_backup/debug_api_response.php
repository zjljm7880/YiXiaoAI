<?php
/**
 * 调试API返回的数据结构
 */
$dbConfig = [
    'host' => '127.0.0.1',
    'dbname' => 'yixiaoai',
    'username' => 'yixiao',
    'password' => '402203',
];

$pdo = new PDO("mysql:host={$dbConfig['host']};dbname={$dbConfig['dbname']};charset=utf8mb4", $dbConfig['username'], $dbConfig['password']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$taskId = $_GET['task_id'] ?? 'task_1777417593_9103';
$stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_task WHERE task_id = ?");
$stmt->execute([$taskId]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) die("任务不存在");

echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>API数据结构调试</title>";
echo "<style>
body{font-family:monospace;font-size:13px;padding:20px;background:#f5f5f5;}
h1,h2,h3{color:#333;}
.section{background:#fff;padding:15px;margin:15px 0;border-radius:5px;}
.json-view{background:#f8f8f8;padding:10px;border-radius:3px;max-height:600px;overflow:auto;}
pre{white-space:pre-wrap;word-wrap:break-word;margin:5px 0;}
table{border-collapse:collapse;width:100%;}
th,td{border:1px solid #ddd;padding:8px;text-align:left;}
th{background:#e0e0e0;}
.field-match{background:#e8f5e9;padding:10px;margin:5px 0;border-radius:3px;}
.field-mismatch{background:#ffebee;padding:10px;margin:5px 0;border-radius:3px;}
</style></head><body>";

echo "<h1>API数据结构调试 - $taskId</h1>";

// 模拟后端API返回的数据结构
$resultData = json_decode($task['results'] ?? '{}', true);
$rawPaperCut = json_decode($task['raw_paper_cut'] ?? '{}', true);
$rawCorrect = json_decode($task['raw_correct'] ?? '{}', true);

// 模拟 getCorrectionDetail 的 summary 计算逻辑
$originalSummary = $resultData['summary'] ?? [];
$summary = [
    'total'           => $originalSummary['total'] ?? $originalSummary['total_questions'] ?? 0,
    'total_score'     => $originalSummary['total_score'] ?? 0,
    'earned_score'    => $originalSummary['earned_score'] ?? 0,
    'correct'         => $originalSummary['correct'] ?? $originalSummary['correct_count'] ?? 0,
    'wrong'           => $originalSummary['wrong'] ?? $originalSummary['wrong_count'] ?? 0,
    'unanswered'      => $originalSummary['unanswered'] ?? $originalSummary['unanswered_count'] ?? 0,
    'score'           => $originalSummary['score'] ?? 0,
];

echo "<div class='section'>";
echo "<h2>1. 数据库 results 字段 (原始summary)</h2>";
echo "<div class='json-view'><pre>" . json_encode($originalSummary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "</pre></div>";
echo "</div>";

echo "<div class='section'>";
echo "<h2>2. API返回的 summary 结构 (模拟后端逻辑)</h2>";
echo "<div class='json-view'><pre>" . json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "</pre></div>";
echo "</div>";

echo "<div class='section'>";
echo "<h2>3. 前端期望的字段 vs 后端返回的字段</h2>";
echo "<table>";
echo "<tr><th>前端期望字段</th><th>后端返回字段</th><th>匹配状态</th></tr>";

$frontendExpected = [
    'correct_count' => $summary['correct'] ?? null,
    'wrong_count' => $summary['wrong'] ?? null,
    'total_questions' => $summary['total'] ?? null,
    'score' => $summary['score'] ?? null,
];

foreach ($frontendExpected as $field => $value) {
    $hasField = array_key_exists($field, $summary);
    $matchClass = $hasField ? 'field-match' : 'field-mismatch';
    $status = $hasField ? '✓ 匹配' : '✗ 不匹配';
    echo "<tr><td>summary.{$field}</td><td>" . ($value !== null ? $value : '(无)') . "</td><td class='{$matchClass}'>{$status}</td></tr>";
}
echo "</table>";
echo "</div>";

// 检查 raw_correct 中的批改统计
echo "<div class='section'>";
echo "<h2>4. 从 raw_correct 统计批改结果</h2>";

$correctCount = 0;
$wrongCount = 0;
$unansweredCount = 0;

foreach ($rawCorrect['imageResults'] ?? [] as $imgResult) {
    foreach ($imgResult['result'] ?? [] as $q) {
        foreach ($q['slot'] ?? [] as $slot) {
            $result = intval($slot['correctResult'] ?? $q['correctResult'] ?? 0);
            if ($result === 1) {
                $correctCount++;
            } elseif ($result === 2) {
                $wrongCount++;
            } else {
                $unansweredCount++;
            }
        }
    }
}

$totalQuestions = $correctCount + $wrongCount + $unansweredCount;
$accuracy = $totalQuestions > 0 ? round($correctCount / $totalQuestions * 100) : 0;

echo "<div class='json-view'><pre>";
echo "从 raw_correct 统计结果:\n";
echo "  正确: {$correctCount}\n";
echo "  错误: {$wrongCount}\n";
echo "  未批改: {$unansweredCount}\n";
echo "  总题数: {$totalQuestions}\n";
echo "  正确率: {$accuracy}%\n";
echo "</pre></div>";
echo "</div>";

echo "<div class='section'>";
echo "<h2>5. 结论</h2>";
echo "<p>问题根源: API返回的 summary 字段使用了 <code>correct</code> 而不是 <code>correct_count</code></p>";
echo "<p>解决方案: 修改后端返回的 summary 字段名，使其与前端期望一致</p>";
echo "</div>";

echo "</body></html>";
?>