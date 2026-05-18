<?php
/**
 * 数据融合调试页面 v3
 *
 * 用于查看批改结果、文档解析Markdown的实际数据结构
 * 重点分析reason字段的各种格式和答案提取效果
 *
 * 访问路径: http://yixiaoai/tutor/debug_fusion.php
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

$pdo = getDb();

// ========== 获取任务列表 ==========
function getTaskList($pdo) {
    $tasks = [];
    
    // 优先查询 rf_addon_tutor_task 表
    $stmt = $pdo->query(
        "SELECT id, task_id, student_id, student_name, status, results, raw_correct, standard_result, created_at
         FROM rf_addon_tutor_task
         ORDER BY created_at DESC
         LIMIT 100"
    );
    while ($row = $stmt->fetch()) {
        $tasks[] = $row;
    }
    
    // 如果上面没有，尝试 rf_tutor_task 表
    $stmt = $pdo->query("SHOW TABLES LIKE 'rf_tutor_task'");
    if ($stmt->fetch() !== false) {
        $stmt = $pdo->query(
            "SELECT id, task_id, student_id, student_name, status, results, raw_correct, standard_result, created_at
             FROM rf_tutor_task
             ORDER BY created_at DESC
             LIMIT 100"
        );
        while ($row = $stmt->fetch()) {
            $tasks[] = $row;
        }
    }
    
    // 按 created_at 排序
    usort($tasks, function($a, $b) {
        return $b['created_at'] - $a['created_at'];
    });
    
    return $tasks;
}

// ========== 获取选中的任务 ==========
$selectedId = isset($_GET['id']) ? intval($_GET['id']) : 0;
$task = null;

if ($selectedId > 0) {
    $stmt = $pdo->prepare(
        "SELECT id, task_id, student_id, student_name, status, images, results, raw_correct, standard_result, created_at
         FROM rf_addon_tutor_task WHERE id = ?"
    );
    $stmt->execute([$selectedId]);
    $task = $stmt->fetch();
    
    if (!$task) {
        $stmt = $pdo->prepare(
            "SELECT id, task_id, student_id, student_name, status, images, results, raw_correct, standard_result, created_at
             FROM rf_tutor_task WHERE id = ?"
        );
        $stmt->execute([$selectedId]);
        $task = $stmt->fetch();
    }
}

// ========== HTML 头部 ==========
echo "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <title>数据融合调试 v3</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Microsoft YaHei', Arial, sans-serif; margin: 0; padding: 20px; background: #f0f2f5; }
        h1 { text-align: center; color: #1890ff; margin-bottom: 30px; }
        h2 { color: #1890ff; border-bottom: 2px solid #1890ff; padding-bottom: 8px; margin-top: 30px; }
        h3 { color: #52c41a; margin-top: 20px; }
        .section { background: white; padding: 20px; margin: 15px 0; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 15px; }
        .card { background: #fafafa; padding: 15px; border-radius: 6px; border-left: 4px solid #1890ff; }
        .card.warning { border-left-color: #faad14; }
        .card.error { border-left-color: #f5222d; }
        .card.success { border-left-color: #52c41a; }
        pre { background: #1e1e1e; color: #d4d4d4; padding: 15px; overflow: auto; border-radius: 6px; font-size: 11px; line-height: 1.5; max-height: 400px; }
        table { border-collapse: collapse; width: 100%; margin: 15px 0; font-size: 13px; }
        th, td { border: 1px solid #e8e8e8; padding: 10px; text-align: left; }
        th { background: #1890ff; color: white; }
        tr:nth-child(even) { background: #fafafa; }
        tr:hover { background: #e6f7ff; }
        .success-text { color: #52c41a; font-weight: bold; }
        .error-text { color: #f5222d; font-weight: bold; }
        .warning-text { color: #faad14; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 11px; }
        .badge-correct { background: #f6ffed; color: #52c41a; }
        .badge-wrong { background: #fff2f0; color: #f5222d; }
        .badge-empty { background: #f5f5f5; color: #999; }
        .badge-pending { background: #fffbe6; color: #faad14; }
        .highlight { background: #fff7e6; padding: 15px; border-left: 4px solid #faad14; margin: 15px 0; border-radius: 4px; }
        .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px; margin: 15px 0; }
        .stat-box { text-align: center; padding: 20px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 8px; }
        .stat-box.green { background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%); }
        .stat-box.red { background: linear-gradient(135deg, #ff416c 0%, #ff4b2b 100%); }
        .stat-box.orange { background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); }
        .stat-number { font-size: 32px; font-weight: bold; }
        .stat-label { font-size: 14px; opacity: 0.9; }
        .selector { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin-bottom: 20px; }
        .selector select { padding: 10px; font-size: 14px; border: 1px solid #ddd; border-radius: 4px; min-width: 300px; }
        .selector button { padding: 10px 20px; background: #1890ff; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; }
        .selector button:hover { background: #40a9ff; }
        .task-info { display: flex; gap: 20px; flex-wrap: wrap; }
        .task-info-item { background: #f5f5f5; padding: 10px 15px; border-radius: 6px; }
        .task-info-item label { color: #888; font-size: 12px; display: block; }
        .task-info-item span { font-size: 14px; font-weight: bold; }
    </style>
</head>
<body>
    <h1>🔍 数据融合调试页面 v3</h1>";

// ========== 1. 任务选择器 ==========
echo "<div class='selector'>";
echo "<h2>1. 选择任务</h2>";
echo "<form method='get'>";
echo "<select name='id' onchange='this.form.submit()'>";
echo "<option value=''>-- 请选择一个任务 --</option>";

$tasks = getTaskList($pdo);
foreach ($tasks as $t) {
    $id = $t['id'];
    $taskId = htmlspecialchars($t['task_id'] ?? 'N/A');
    $student = htmlspecialchars($t['student_name'] ?? '未知');
    $status = $t['status'] ?? 'unknown';
    $hasRawCorrect = !empty($t['raw_correct']) ? '✓' : '✗';
    $hasResults = !empty($t['results']) ? '✓' : '✗';
    
    $selected = ($selectedId == $id) ? 'selected' : '';
    echo "<option value='{$id}' {$selected}>[{$id}] {$student} - {$status} (raw:{$hasRawCorrect} res:{$hasResults})</option>";
}

echo "</select>";
echo "<noscript><button type='submit'>查看</button></noscript>";
echo "</form>";
echo "</div>";

// ========== 2. 任务详情 ==========
if ($task) {
    echo "<div class='section'>";
    echo "<h2>2. 任务详情</h2>";
    
    echo "<div class='task-info'>";
    echo "<div class='task-info-item'><label>ID</label><span>{$task['id']}</span></div>";
    echo "<div class='task-info-item'><label>Task ID</label><span>" . htmlspecialchars($task['task_id'] ?? 'N/A') . "</span></div>";
    echo "<div class='task-info-item'><label>学生</label><span>" . htmlspecialchars($task['student_name'] ?? '未知') . "</span></div>";
    echo "<div class='task-info-item'><label>状态</label><span>{$task['status']}</span></div>";
    
    $createdAt = $task['created_at'];
    if (is_numeric($createdAt)) {
        $createdAt = date('Y-m-d H:i:s', (int)$createdAt);
    }
    echo "<div class='task-info-item'><label>创建时间</label><span>{$createdAt}</span></div>";
    echo "</div>";
    
    // 检查数据情况
    echo "<div class='highlight'>";
    echo "<h4>📊 数据检查</h4>";
    echo "<p>raw_correct: " . (!empty($task['raw_correct']) ? "<span class='success-text'>有数据</span>" : "<span class='error-text'>NULL</span>") . "</p>";
    echo "<p>standard_result: " . (!empty($task['standard_result']) ? "<span class='success-text'>有数据</span>" : "<span class='error-text'>NULL</span>") . "</p>";
    echo "<p>results: " . (!empty($task['results']) ? "<span class='success-text'>有数据</span>" : "<span class='error-text'>NULL</span>") . "</p>";
    echo "</div>";
    echo "</div>";
    
    // ========== 3. results 字段分析 ==========
    if (!empty($task['results'])) {
        echo "<div class='section'>";
        echo "<h2>3. Results 字段分析</h2>";
        
        $results = json_decode($task['results'], true);
        if ($results) {
            echo "<div class='stats-grid'>";
            echo "<div class='stat-box'><div class='stat-number'>" . ($results['success'] ? 'true' : 'false') . "</div><div class='stat-label'>success</div></div>";
            echo "<div class='stat-box green'><div class='stat-number'>" . ($results['summary']['total'] ?? 'N/A') . "</div><div class='stat-label'>总题数</div></div>";
            echo "<div class='stat-box green'><div class='stat-number'>" . ($results['summary']['correct'] ?? 'N/A') . "</div><div class='stat-label'>正确</div></div>";
            echo "<div class='stat-box red'><div class='stat-number'>" . ($results['summary']['wrong_count'] ?? 'N/A') . "</div><div class='stat-label'>错误</div></div>";
            echo "</div>";
            
            if (isset($results['error'])) {
                echo "<div class='card error'>";
                echo "<h4>⚠️ 错误信息</h4>";
                echo "<pre>" . htmlspecialchars($results['error']) . "</pre>";
                echo "</div>";
            }
            
            // 显示 questions
            $questions = $results['questions'] ?? [];
            if (!empty($questions)) {
                echo "<h3>题目列表</h3>";
                echo "<table>";
                echo "<tr><th>#</th><th>题目</th><th>学生答案</th><th>正确答案</th><th>结果</th><th>reason</th></tr>";
                
                foreach ($questions as $idx => $q) {
                    $cr = $q['correct_result'] ?? 0;
                    $badgeClass = $cr == 1 ? 'badge-correct' : ($cr == 2 ? 'badge-wrong' : 'badge-empty');
                    $badgeText = $cr == 1 ? '✓' : ($cr == 2 ? '✗' : '○');
                    $question = htmlspecialchars(mb_substr($q['question'] ?? $q['stem'] ?? '', 0, 30));
                    $studentAns = htmlspecialchars($q['student_answer'] ?? '');
                    $correctAns = htmlspecialchars($q['correct_answer'] ?? '');
                    $reason = htmlspecialchars(mb_substr($q['reason'] ?? '', 0, 50));
                    
                    echo "<tr>";
                    echo "<td>{$idx}</td>";
                    echo "<td>{$question}</td>";
                    echo "<td>{$studentAns}</td>";
                    echo "<td>{$correctAns}</td>";
                    echo "<td><span class='badge {$badgeClass}'>{$badgeText}</span></td>";
                    echo "<td style='max-width:200px;word-break:break-all;font-size:11px'>{$reason}</td>";
                    echo "</tr>";
                }
                echo "</table>";
            }
        } else {
            echo "<div class='card warning'>results JSON 解析失败</div>";
        }
        echo "</div>";
    }
    
    // ========== 4. raw_correct 字段分析 ==========
    if (!empty($task['raw_correct'])) {
        echo "<div class='section'>";
        echo "<h2>4. Raw Correct 字段分析 (百度批改原始返回)</h2>";
        
        $rawCorrect = json_decode($task['raw_correct'], true);
        if ($rawCorrect) {
            // 尝试提取 questions
            $questions = $rawCorrect['result']['questions'] ?? $rawCorrect['questions'] ?? [];
            $totalSlots = count($questions);
            
            echo "<div class='stats-grid'>";
            echo "<div class='stat-box'><div class='stat-number'>{$totalSlots}</div><div class='stat-label'>总槽位数</div></div>";
            echo "<div class='stat-box green'><div class='stat-number'>" . count(array_filter($questions, fn($q) => ($q['correct_result'] ?? 0) === 1)) . "</div><div class='stat-label'>正确</div></div>";
            echo "<div class='stat-box red'><div class='stat-number'>" . count(array_filter($questions, fn($q) => ($q['correct_result'] ?? 0) === 2)) . "</div><div class='stat-label'>错误</div></div>";
            echo "<div class='stat-box orange'><div class='stat-number'>" . count(array_filter($questions, fn($q) => ($q['correct_result'] ?? 0) === 3)) . "</div><div class='stat-label'>未答</div></div>";
            echo "</div>";
            
            if (!empty($questions)) {
                echo "<h3>Reason 字段正则提取测试</h3>";
                
                // 提取模式
                $studentPatterns = [
                    '/用户(?:作答|填写)为["""]?(\S+?)["""]?[，,。]/u',
                    '/识别作答为(\S+?)[，,。]/u',
                    '/作答内容为(.+?)[，,。]/u',
                    '/疑似为(\S+?)[，,。]/u',
                ];
                
                $correctPatterns = [
                    '/正确结果为(\S+?)[，,。]/u',
                    '/正确结果应为(\S+?)[，,。]/u',
                    '/答案是(\S+?)[，,。]/u',
                    '/商[是为](\d+)/u',
                    '/末尾有(\d+)个0/u',
                    '/是(\d+)位数/u',
                    '/填[入对]?([><=])/u',
                ];
                
                echo "<table>";
                echo "<tr><th>#</th><th>对错</th><th>原始reason</th><th>提取学生答案</th><th>提取正确答案</th><th>状态</th></tr>";
                
                foreach ($questions as $idx => $q) {
                    $cr = $q['correct_result'] ?? 0;
                    $reason = $q['reason'] ?? '';
                    $badgeClass = $cr == 1 ? 'badge-correct' : ($cr == 2 ? 'badge-wrong' : 'badge-empty');
                    $badgeText = $cr == 1 ? '✓' : ($cr == 2 ? '✗' : '○');
                    
                    // 测试学生答案提取
                    $studentAnswer = '';
                    foreach ($studentPatterns as $pattern) {
                        if (preg_match($pattern, $reason, $m)) {
                            $studentAnswer = trim($m[1]);
                            break;
                        }
                    }
                    
                    // 测试正确答案提取
                    $correctAnswer = '';
                    foreach ($correctPatterns as $pattern) {
                        if (preg_match($pattern, $reason, $m)) {
                            $correctAnswer = trim($m[1]);
                            break;
                        }
                    }
                    
                    $rowClass = (empty($studentAnswer) || empty($correctAnswer)) ? "style='background:#fff2f0'" : "style='background:#f6ffed'";
                    
                    echo "<tr {$rowClass}>";
                    echo "<td>{$idx}</td>";
                    echo "<td><span class='badge {$badgeClass}'>{$badgeText}</span></td>";
                    echo "<td style='max-width:250px;word-break:break-all;font-size:11px'>" . htmlspecialchars($reason) . "</td>";
                    echo "<td>" . ($studentAnswer ? "<span class='success-text'>{$studentAnswer}</span>" : "<span class='error-text'>-</span>") . "</td>";
                    echo "<td>" . ($correctAnswer ? "<span class='success-text'>{$correctAnswer}</span>" : "<span class='error-text'>-</span>") . "</td>";
                    echo "<td>";
                    if (empty($studentAnswer)) echo "<span class='error-text'>学生答案提取失败</span>";
                    elseif (empty($correctAnswer)) echo "<span class='warning-text'>正确答案提取失败</span>";
                    else echo "<span class='success-text'>✓ 完整</span>";
                    echo "</td>";
                    echo "</tr>";
                }
                echo "</table>";
            }
        } else {
            echo "<div class='card warning'>raw_correct JSON 解析失败</div>";
        }
        echo "</div>";
    }
    
    // ========== 5. standard_result 分析 ==========
    if (!empty($task['standard_result'])) {
        echo "<div class='section'>";
        echo "<h2>5. Standard Result 字段分析 (标准化融合结果)</h2>";
        
        $stdResult = json_decode($task['standard_result'], true);
        if ($stdResult) {
            $summary = $stdResult['summary'] ?? [];
            $debug = $stdResult['_debug'] ?? [];
            
            echo "<div class='stats-grid'>";
            echo "<div class='stat-box'><div class='stat-number'>" . ($summary['total'] ?? 'N/A') . "</div><div class='stat-label'>总题数</div></div>";
            echo "<div class='stat-box green'><div class='stat-number'>" . ($summary['correct'] ?? 'N/A') . "</div><div class='stat-label'>正确</div></div>";
            echo "<div class='stat-box red'><div class='stat-number'>" . ($summary['wrong'] ?? 'N/A') . "</div><div class='stat-label'>错误</div></div>";
            echo "<div class='stat-box orange'><div class='stat-number'>" . ($summary['accuracy'] ?? 'N/A') . "%</div><div class='stat-label'>正确率</div></div>";
            echo "</div>";
            
            if (!empty($debug['source_stats'])) {
                $stats = $debug['source_stats'];
                echo "<div class='highlight'>";
                echo "<h4>📊 数据来源统计</h4>";
                echo "<p>学生答案从reason提取: <strong>{$stats['sa_from_reason']}</strong></p>";
                echo "<p>学生答案从切题提取: <strong>{$stats['sa_from_cut']}</strong></p>";
                echo "<p>学生答案空: <strong class='error-text'>{$stats['sa_empty']}</strong></p>";
                echo "<p>正确答案从reason提取: <strong>{$stats['ca_from_reason']}</strong></p>";
                echo "<p>正确答案从括号提取: <strong>{$stats['ca_from_bracket']}</strong></p>";
                echo "<p>正确答案空: <strong class='error-text'>{$stats['ca_empty']}</strong></p>";
                echo "</div>";
            }
        }
        echo "</div>";
    }
}

echo "</body></html>";
