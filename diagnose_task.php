<?php
/**
 * 批改任务诊断页面 - 纯PDO版（不依赖Yii2应用）
 */

// ==================== 数据库配置 ====================
$DB_HOST = '127.0.0.1';
$DB_PORT = 8889;
$DB_NAME = 'yixiaoai';
$DB_USER = 'root';
$DB_PASS = 'root';

// ==================== 配置 ====================
$TASK_ID = 'task_1777888354_1662';
$QUEUE_DIR = __DIR__ . '/api/runtime/queue';

// ==================== 连接数据库 ====================
try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};port={$DB_PORT};dbname={$DB_NAME}",
        $DB_USER,
        $DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    echo "<h1>❌ 数据库连接失败: " . htmlspecialchars($e->getMessage()) . "</h1>";
    exit;
}

// ==================== 获取任务数据 ====================
$stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_task WHERE task_id = :tid");
$stmt->execute([':tid' => $TASK_ID]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    echo "<h1>❌ 任务不存在: {$TASK_ID}</h1>";
    exit;
}

// ==================== 工具函数 ====================
function badge($status, $color) {
    return "<span class='badge badge-{$color}'>{$status}</span>";
}

function jsonPretty($data) {
    if (empty($data)) return '<span class="json-empty">空</span>';
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) return '<span class="json-empty">无法解析</span>';
    return "<pre class='json'>{$json}</pre>";
}

function fileSizeHuman($bytes) {
    if ($bytes === 0 || $bytes === null) return '0 B';
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log(1024));
    return round($bytes / pow(1024, $i), 2) . ' ' . $units[$i];
}

// ==================== 解析数据 ====================
$task['created_at_str'] = date('Y-m-d H:i:s', $task['created_at']);
$task['updated_at_str'] = date('Y-m-d H:i:s', $task['updated_at']);
$submitTimeStr = $task['submit_at'] ? date('Y-m-d H:i:s', $task['submit_at']) : '未提交';
$completedTimeStr = $task['completed_at'] ? date('Y-m-d H:i:s', $task['completed_at']) : '未完成';
$elapsed = time() - $task['created_at'];

$imagePaths = json_decode($task['images'] ?? '', true) ?: [];
$rawPaperCut = $task['raw_paper_cut'] ?? '';
$rawCorrect  = $task['raw_correct'] ?? '';
$rawHandwriting = $task['raw_handwriting'] ?? '';
$rawDocAnalysis = $task['raw_doc_analysis'] ?? '';
$resultsData = json_decode($task['results'] ?? '', true) ?: null;
$standardResult = json_decode($task['standard_result'] ?? '', true) ?: null;
$apiSuccessFlags = json_decode($task['api_success_flags'] ?? '', true) ?: [];

// ==================== 队列检查 ====================
$indexFile = $QUEUE_DIR . '/index.data';
$queueInfo = ['lastId' => 0, 'waiting' => [], 'reserved' => [], 'delayed' => []];
if (file_exists($indexFile)) {
    $raw = file_get_contents($indexFile);
    if ($raw) $queueInfo = @unserialize($raw) ?: [];
}

$taskInQueue = null;
foreach (['waiting', 'reserved', 'delayed'] as $queueType) {
    if (!empty($queueInfo[$queueType])) {
        foreach ($queueInfo[$queueType] as $jobId => $jobData) {
            if (is_array($jobData)) {
                $serialized = $QUEUE_DIR . "/job{$jobId}.data";
                if (file_exists($serialized)) {
                    $rawJob = file_get_contents($serialized);
                    if (strpos($rawJob, $TASK_ID) !== false) {
                        $taskInQueue = [
                            'type' => $queueType,
                            'jobId' => (int)$jobId,
                            'delay' => $jobData[1] ?? 0,
                            'priority' => $jobData[2] ?? 0,
                        ];
                        break;
                    }
                }
            }
        }
    }
}

$waitingCount = count($queueInfo['waiting'] ?? []);
$reservedCount = count($queueInfo['reserved'] ?? []);
$delayedCount = count($queueInfo['delayed'] ?? []);

// Worker检查
$workerRunning = false;
exec('ps aux | grep "queue/listen" | grep -v grep', $workerOutput, $rc);
$workerRunning = !empty($workerOutput);

// 队列文件列表
$queueFiles = [];
if (is_dir($QUEUE_DIR)) {
    foreach (glob($QUEUE_DIR . '/*.data') as $f) $queueFiles[] = basename($f);
}

$typeLabel = ['waiting' => '等待执行', 'reserved' => '正在处理', 'delayed' => '延迟队列'];

// ==================== 日志检查 ====================
$logFile = __DIR__ . '/api/runtime/logs/' . date('Y-m/d') . '.log';
$logContent = '';
$logLines = [];
if (file_exists($logFile)) {
    $content = file_get_contents($logFile);
    $lines = explode("\n", trim($content));
    $tutorLines = array_filter($lines, function($line) {
        return stripos($line, 'tutor') !== false || strpos($line, $TASK_ID) !== false;
    });
    $logLines = array_slice(array_values($tutorLines), -20);
    $logContent = implode("\n", $logLines ?: [$content]);
}

// ==================== 输出 HTML ====================
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <title>任务诊断 - <?= $TASK_ID ?></title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, sans-serif; background: #0f172a; color: #e2e8f0; padding: 20px; }
        .container { max-width: 1200px; margin: 0 auto; }
        h1 { text-align: center; color: #38bdf8; margin-bottom: 8px; }
        .subtitle { text-align: center; color: #64748b; margin-bottom: 30px; font-size: 14px; }
        .section { background: #1e293b; border-radius: 12px; padding: 24px; margin-bottom: 20px; border: 1px solid #334155; }
        .section h2 { color: #38bdf8; margin-bottom: 16px; font-size: 18px; }
        .section h2 .step { background: #38bdf8; color: #0f172a; width: 28px; height: 28px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 14px; font-weight: bold; margin-right: 8px; }
        .info-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 12px; }
        .info-item { background: #0f172a; border-radius: 8px; padding: 12px 16px; }
        .info-item .label { color: #94a3b8; font-size: 12px; margin-bottom: 4px; }
        .info-item .value { font-size: 14px; word-break: break-all; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; }
        .badge-success { background: #064e3b; color: #6ee7b7; }
        .badge-warning { background: #78350f; color: #fcd34d; }
        .badge-danger { background: #7f1d1d; color: #fca5a5; }
        .badge-info { background: #1e3a5f; color: #93c5fd; }
        .json { background: #0f172a; border-radius: 8px; padding: 16px; overflow-x: auto; font-size: 12px; line-height: 1.6; color: #a5f3fc; max-height: 400px; overflow-y: auto; }
        .json-empty { color: #64748b; font-style: italic; }
        .check-list { list-style: none; padding: 0; }
        .check-list li { padding: 10px 16px; margin-bottom: 8px; background: #0f172a; border-radius: 8px; display: flex; align-items: center; gap: 10px; font-size: 14px; }
        .check-list li .icon { font-size: 18px; min-width: 24px; }
        .summary-box { background: #0f172a; border-radius: 8px; padding: 20px; margin-top: 16px; }
        .summary-box h3 { color: #fbbf24; margin-bottom: 12px; }
        .summary-box p { color: #cbd5e1; line-height: 1.8; }
        .progress-bar { height: 8px; background: #334155; border-radius: 4px; overflow: hidden; margin-top: 8px; }
        .progress-fill { height: 100%; border-radius: 4px; }
        .queue-info { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-top: 12px; }
        .queue-card { background: #0f172a; border-radius: 8px; padding: 16px; text-align: center; }
        .queue-card .count { font-size: 28px; font-weight: bold; margin-bottom: 4px; }
        .queue-card .label { font-size: 12px; color: #94a3b8; }
        .queue-card.waiting .count { color: #fbbf24; }
        .queue-card.reserved .count { color: #38bdf8; }
        .queue-card.delayed .count { color: #a78bfa; }
        .queue-card.completed .count { color: #6ee7b7; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th { padding: 10px; text-align: left; color: #38bdf8; border-bottom: 2px solid #38bdf8; }
        td { padding: 10px; border-bottom: 1px solid #334155; }
        code { color: #a5f3fc; font-size: 12px; }
    </style>
</head>
<body>
<div class="container">
    <h1>🔍 批改任务诊断面板</h1>
    <p class="subtitle">任务ID: <?= $TASK_ID ?> | 诊断时间: <?= date('Y-m-d H:i:s') ?></p>

    <!-- 第0步：基本信息 -->
    <div class="section">
        <h2><span class="step">0</span> 任务基本信息</h2>
        <div class="info-grid">
            <div class="info-item"><div class="label">任务ID</div><div class="value"><?= htmlspecialchars($task['task_id']) ?></div></div>
            <div class="info-item"><div class="label">当前状态</div><div class="value"><?= badge($task['status'], in_array($task['status'],['completed']) ? 'success' : (in_array($task['status'],['processing','submitting']) ? 'warning' : 'danger')) ?> <?= $task['status'] ?></div></div>
            <div class="info-item"><div class="label">提交状态</div><div class="value"><?= badge($task['submit_status'] ?? 'unknown', ($task['submit_status']==='success'?'success':($task['submit_status']==='failed'?'danger':'info'))) ?> <?= $task['submit_status'] ?? '未知' ?></div></div>
            <div class="info-item"><div class="label">结果状态</div><div class="value"><?= badge($task['result_status'] ?? 'unknown', ($task['result_status']==='success'?'success':($task['result_status']==='failed'?'danger':'info'))) ?> <?= $task['result_status'] ?? '未知' ?></div></div>
            <div class="info-item"><div class="label">百度任务ID</div><div class="value"><?= $task['baidu_task_id'] ? htmlspecialchars($task['baidu_task_id']) : '<span class="json-empty">空</span>' ?></div></div>
            <div class="info-item"><div class="label">重试次数</div><div class="value"><?= $task['retry_count'] ?? 0 ?> / 10</div></div>
            <div class="info-item"><div class="label">科目</div><div class="value"><?= htmlspecialchars($task['subject'] ?? '未知') ?></div></div>
            <div class="info-item"><div class="label">年级</div><div class="value"><?= $task['grade_level'] ?? '未知' ?></div></div>
            <div class="info-item"><div class="label">上传类型</div><div class="value"><?= htmlspecialchars($task['api_type'] ?? '未知') ?></div></div>
            <div class="info-item"><div class="label">创建时间</div><div class="value"><?= $task['created_at_str'] ?> (距今 <?= $elapsed ?> 秒)</div></div>
            <div class="info-item"><div class="label">更新时间</div><div class="value"><?= $task['updated_at_str'] ?></div></div>
            <div class="info-item"><div class="label">提交时间</div><div class="value"><?= $submitTimeStr ?></div></div>
            <div class="info-item"><div class="label">完成时间</div><div class="value"><?= $completedTimeStr ?></div></div>
            <div class="info-item"><div class="label">提交错误</div><div class="value"><?= $task['submit_error'] ? '<span style="color:#fca5a5">'.htmlspecialchars($task['submit_error']).'</span>' : '<span class="json-empty">无</span>' ?></div></div>
            <div class="info-item"><div class="label">结果错误</div><div class="value"><?= $task['result_error'] ? '<span style="color:#fca5a5">'.htmlspecialchars($task['result_error']).'</span>' : '<span class="json-empty">无</span>' ?></div></div>
        </div>
    </div>

    <!-- 第1步：队列检查 -->
    <div class="section">
        <h2><span class="step">1</span> 是否加入队列中</h2>
        <div class="queue-info">
            <div class="queue-card waiting"><div class="count"><?= $waitingCount ?></div><div class="label">等待中</div></div>
            <div class="queue-card reserved"><div class="count"><?= $reservedCount ?></div><div class="label">处理中</div></div>
            <div class="queue-card delayed"><div class="count"><?= $delayedCount ?></div><div class="label">延迟队列</div></div>
            <div class="queue-card completed"><div class="count"><?= $queueInfo['lastId'] ?? 0 ?></div><div class="label">总任务数</div></div>
        </div>

        <ul class="check-list">
            <?php if (file_exists($indexFile)): ?>
            <li><span class="icon">✅</span> 队列索引文件存在 (<?= fileSizeHuman(filesize($indexFile)) ?>)</li>
            <?php else: ?>
            <li><span class="icon">❌</span> 队列索引文件不存在！</li>
            <?php endif; ?>

            <?php if ($taskInQueue): ?>
            <li><span class="icon">✅</span> 任务在队列中！位置: <strong><?= $typeLabel[$taskInQueue['type']] ?></strong>, Job #<?= $taskInQueue['jobId'] ?>, 延迟: <?= $taskInQueue['delay'] ?>秒</li>
            <?php else: ?>
            <li><span class="icon">❌</span> 任务 <strong><?= $TASK_ID ?></strong> 不在队列中！</li>
            <?php endif; ?>

            <?php if ($workerRunning): ?>
            <li><span class="icon">✅</span> 队列Worker正在运行！<br><small style="color:#64748b"><?= htmlspecialchars(implode('; ', $workerOutput)) ?></small></li>
            <?php else: ?>
            <li><span class="icon">⚠️</span> <strong style="color:#fcd34d">队列Worker未运行！</strong><br>请执行: <code>cd <?= __DIR__ ?> && php yii queue/listen</code></li>
            <?php endif; ?>

            <li><span class="icon">ℹ️</span> 队列文件: <?= implode(', ', $queueFiles) ?></li>
        </ul>

        <div class="summary-box">
            <h3>📊 诊断结论</h3>
<?php if (!$taskInQueue): ?>
            <p style="color:#fca5a5">⚠️ 任务不在队列中。可能原因：1)已被处理过但结果未保存 2)入队失败 3)队列被清空</p>
<?php elseif (!$workerRunning): ?>
            <p style="color:#fcd34d">⚠️ 任务在队列中等待，但 <strong>Worker未运行</strong>。请启动: <code>php yii queue/listen --color=0</code></p>
<?php else: ?>
            <p style="color:#6ee7b7">✅ 任务在队列中，Worker也在运行。如果卡住可能是延迟队列等待或API调用超时。</p>
<?php endif; ?>
        </div>
    </div>

    <!-- 第2步：API调用检查 -->
    <div class="section">
        <h2><span class="step">2</span> 是否把图片发送给百度的API了</h2>
<?php
$webroot = __DIR__ . '/web';

if (!empty($imagePaths)): ?>
        <ul class="check-list">
            <?php foreach ($imagePaths as $imgPath): ?>
                <?php
                $fullPath = rtrim($webroot, '/') . '/' . ltrim($imgPath, '/');
                $exists = file_exists($fullPath);
                ?>
                <li><span class="icon"><?= $exists ? '✅' : '❌' ?></span> <?= htmlspecialchars($imgPath) ?> (<?= $exists ? fileSizeHuman(filesize($fullPath)) : '文件不存在' ?>)</li>
            <?php endforeach; ?>
        </ul>
<?php else: ?>
        <p style="color:#fca5a5">❌ 没有图片路径记录！</p>
<?php endif; ?>

        <table>
            <tr><th>API名称</th><th>成功标志</th><th>原始数据</th><th>数据大小</th></tr>
            <?php
            $apiChecks = [
                'paper_cut' => ['name' => 'PaperCut 试卷切题'],
                'correct'   => ['name' => 'Correct 智能批改'],
                'paddle_vl' => ['name' => 'PaddleVL 文档解析'],
                'doc_analysis' => ['name' => 'DocAnalysis 文档分析'],
            ];
            $rawFields = [
                'paper_cut' => &$rawPaperCut,
                'correct'   => &$rawCorrect,
                'paddle_vl' => &$rawHandwriting,
                'doc_analysis' => &$rawDocAnalysis,
            ];
            foreach ($apiChecks as $key => $info):
                $flag = $apiSuccessFlags[$key] ?? false;
                $rawData = $rawFields[$key];
                $dataSize = strlen($rawData);
            ?>
            <tr>
                <td><?= htmlspecialchars($info['name']) ?></td>
                <td><?= badge($flag ? '✅ 成功' : '❌ 未标记', $flag ? 'success' : 'danger') ?></td>
                <td><?= empty($rawData) ? '<span class="json-empty">空</span>' : badge('有数据', 'success') ?></td>
                <td><?= fileSizeHuman($dataSize) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>

<?php if ($task['baidu_task_id']): ?>
        <div style="margin-top:16px;">
            <span class="label" style="color:#94a3b8;font-size:12px;">百度API任务ID</span><br>
            <code><?= htmlspecialchars($task['baidu_task_id']) ?></code>
        </div>
<?php endif; ?>

        <div class="summary-box">
            <h3>📊 诊断结论</h3>
<?php
$allFailed = empty($rawPaperCut) && empty($rawCorrect) && empty($rawHandwriting) && empty($rawDocAnalysis);
$anyCalled = !empty($rawPaperCut) || !empty($rawCorrect) || !empty($rawHandwriting) || !empty($rawDocAnalysis);
if ($allFailed): ?>
            <p style="color:#fca5a5">⚠️ <strong>所有API原始数据为空</strong>。说明任务可能从未成功提交到百度API，或提交失败。<br>
            检查: submit_status=<?= $task['submit_status'] ?? 'unknown' ?>, baidu_task_id=<?= $task['baidu_task_id'] ? '有' : '无' ?></p>
<?php elseif ($anyCalled): ?>
            <p style="color:#6ee7b7">✅ 部分API已调用并保存了原始数据。成功: <?= array_sum($apiSuccessFlags) ?>/4</p>
<?php else: ?>
            <p>未检测到API调用记录。</p>
<?php endif; ?>
        </div>
    </div>

    <!-- 第3步：API返回数据检查 -->
    <div class="section">
        <h2><span class="step">3</span> 是否获取到API返回的数据了</h2>
        <ul class="check-list">
            <?php if (!empty($task['results'])): ?>
            <li><span class="icon">✅</span> results 字段有数据 (<?= fileSizeHuman(strlen($task['results'])) ?>)</li>
            <?php else: ?>
            <li><span class="icon">❌</span> results 字段为空 — API返回数据未保存！</li>
            <?php endif; ?>

            <?php if (!empty($task['standard_result'])): ?>
            <li><span class="icon">✅</span> standard_result 字段有数据 (<?= fileSizeHuman(strlen($task['standard_result'])) ?>)</li>
            <?php else: ?>
            <li><span class="icon">⚠️</span> standard_result 字段为空（可能使用旧格式results）</li>
            <?php endif; ?>

            <?php if (!empty($task['fusion_status'])):
                $fusionBadge = badge($task['fusion_status'], $task['fusion_status']==='completed'?'success':($task['fusion_status']==='failed'?'danger':'warning'));
            ?>
            <li><span class="icon">ℹ️</span> 融合状态: <?= $fusionBadge ?> <?= htmlspecialchars($task['fusion_status']) ?></li>
            <?php if (!empty($task['fusion_error'])): ?>
            <li><span class="icon">❌</span> 融合错误: <span style="color:#fca5a5"><?= htmlspecialchars($task['fusion_error']) ?></span></li>
            <?php endif; ?>
            <?php else: ?>
            <li><span class="icon">ℹ️</span> 融合状态字段为空</li>
            <?php endif; ?>

            <?php if (!empty($task['slot_count'])): ?>
            <li><span class="icon">ℹ️</span> 小题数量: <strong><?= $task['slot_count'] ?></strong></li>
            <?php else: ?>
            <li><span class="icon">⚠️</span> slot_count 为空 — 可能未进行数据融合</li>
            <?php endif; ?>
        </ul>

<?php if (!empty($resultsData)): ?>
        <h3 style="color:#c4b5fd;margin-top:16px;">📄 results 数据预览</h3>
        <div class="json"><?= jsonPretty($resultsData) ?></div>
<?php elseif (!empty($standardResult)): ?>
        <h3 style="color:#c4b5fd;margin-top:16px;">📄 standard_result 数据预览</h3>
        <div class="json"><?= jsonPretty($standardResult) ?></div>
<?php else: ?>
        <h3 style="color:#c4b5fd;margin-top:16px;">📄 数据预览</h3>
        <p class="json-empty">没有可展示的结果数据。</p>
<?php endif; ?>

        <div class="summary-box">
            <h3>📊 诊断结论</h3>
<?php if (empty($task['results']) && empty($task['standard_result'])): ?>
            <p style="color:#fca5a5">⚠️ <strong>数据库中没有保存任何API返回结果</strong>。任务可能卡在了API调用阶段，或Worker处理时抛出异常。</p>
<?php elseif (!empty($resultsData) || !empty($standardResult)): ?>
            <p style="color:#6ee7b7">✅ API返回数据已保存到数据库。<?= $task['slot_count'] > 0 ? '共识别出 <strong>'.$task['slot_count'].'</strong> 个小题。' : '' ?></p>
<?php else: ?>
            <p>未检测到结果数据。</p>
<?php endif; ?>
        </div>
    </div>

    <!-- 第4步：数据库保存检查 -->
    <div class="section">
        <h2><span class="step">4</span> 是否把返回的数据保存到数据库中了</h2>
        <ul class="check-list">
            <?php
            $statusMap = [
                'pending' => ['label' => '待处理', 'color' => 'info'],
                'submitting' => ['label' => '提交中', 'color' => 'warning'],
                'processing' => ['label' => '处理中', 'color' => 'warning'],
                'completed' => ['label' => '已完成', 'color' => 'success'],
                'failed' => ['label' => '失败', 'color' => 'danger'],
            ];
            $statusInfo = $statusMap[$task['status']] ?? ['label' => $task['status'], 'color' => 'info'];
            ?>
            <li><span class="icon">📌</span> 最终状态: <?= badge($statusInfo['label'], $statusInfo['color']) ?></li>

            <?php if ($task['submit_status'] === 'success'): ?>
            <li><span class="icon">✅</span> 提交状态: <strong style="color:#6ee7b7">成功</strong></li>
            <?php elseif ($task['submit_status'] === 'failed'): ?>
            <li><span class="icon">❌</span> 提交状态: <strong style="color:#fca5a5">失败 — <?= htmlspecialchars($task['submit_error'] ?? '未知') ?></strong></li>
            <?php else: ?>
            <li><span class="icon">⚠️</span> 提交状态: <strong style="color:#fcd34d"><?= $task['submit_status'] ?? '未知' ?></strong></li>
            <?php endif; ?>

            <?php if ($task['result_status'] === 'success'): ?>
            <li><span class="icon">✅</span> 结果状态: <strong style="color:#6ee7b7">成功</strong></li>
            <?php elseif ($task['result_status'] === 'failed'): ?>
            <li><span class="icon">❌</span> 结果状态: <strong style="color:#fca5a5">失败 — <?= htmlspecialchars($task['result_error'] ?? '未知') ?></strong></li>
            <?php else: ?>
            <li><span class="icon">⚠️</span> 结果状态: <strong style="color:#fcd34d"><?= $task['result_status'] ?? '未知' ?></strong></li>
            <?php endif; ?>

            <?php if ($task['completed_at']): ?>
            <li><span class="icon">✅</span> 已完成时间: <?= date('Y-m-d H:i:s', $task['completed_at']) ?></li>
            <?php else: ?>
            <li><span class="icon">❌</span> 未完成 — completed_at 为空</li>
            <?php endif; ?>

            <?php if (!empty($resultsData) || !empty($standardResult)): ?>
            <li><span class="icon">✅</span> 数据库中有结果数据</li>
            <?php else: ?>
            <li><span class="icon">❌</span> 数据库中没有结果数据</li>
            <?php endif; ?>
        </ul>

<?php
$checks = [
    'task_id' => !empty($task['task_id']),
    'images' => !empty($task['images']),
    'subject' => !empty($task['subject']),
    'results' => !empty($task['results']) || !empty($task['standard_result']),
    'status' => in_array($task['status'], ['completed', 'failed']),
];
$passCount = array_sum($checks);
$totalChecks = count($checks);
$progressPercent = ($passCount / $totalChecks) * 100;
$barColor = $progressPercent === 100 ? '#22c55e' : ($progressPercent > 50 ? '#fbbf24' : '#ef4444');
?>

        <div style="margin-top:16px;">
            <span class="label" style="color:#94a3b8;font-size:12px;">数据完整性</span>
            <div class="progress-bar"><div class="progress-fill" style="width:<?= $progressPercent ?>%;background:<?= $barColor ?>"></div></div>
            <span style="font-size:12px;color:#94a3b8;"><?= $passCount ?>/<?= $totalChecks ?> 检查通过 (<?= round($progressPercent) ?>%)</span>
        </div>

        <div class="summary-box">
            <h3>📊 诊断结论</h3>
<?php if ($task['status'] === 'completed' && !empty($resultsData)): ?>
            <p style="color:#6ee7b7">✅ <strong>任务已完成</strong>，所有数据已正确保存。</p>
<?php elseif ($task['status'] === 'failed'): ?>
            <p style="color:#fca5a5">❌ <strong>任务已标记失败</strong>。错误: <?= htmlspecialchars($task['result_error'] ?? $task['submit_error'] ?? '未知') ?></p>
<?php elseif (in_array($task['status'], ['processing', 'submitting'])): ?>
            <?php if (empty($resultsData) && empty($standardResult)): ?>
            <p style="color:#fca5a5">⚠️ <strong>任务卡在 <?= $task['status'] ?> 状态</strong>，结果数据未保存。<br>
            <?= empty($task['baidu_task_id']) ? '• 提交到百度API阶段卡住' : '• API调用阶段卡住（有baidu_task_id但无结果数据）' ?><br>
            • Worker可能正在处理中，或者已崩溃</p>
            <?php else: ?>
            <p style="color:#fcd34d">⚠️ 状态为 <?= $task['status'] ?>，但有部分结果数据。Worker可能在保存时卡住。</p>
            <?php endif; ?>
<?php else: ?>
            <p>任务状态: <?= $task['status'] ?></p>
<?php endif; ?>
        </div>
    </div>

    <!-- 日志检查 -->
    <div class="section">
        <h2><span class="step">📜</span> 最近日志（tutor频道）</h2>
        <ul class="check-list">
            <?php if (!empty($logLines)): ?>
            <li><span class="icon">ℹ️</span> 找到 <?= count($logLines) ?> 条相关日志（最近20条）</li>
            <?php else: ?>
            <li><span class="icon">ℹ️</span> 今日日志存在，但没有找到 tutor 频道记录</li>
            <?php endif; ?>
        </ul>
<?php if ($logContent): ?>
        <div class="json" style="max-height:300px;font-family:monospace;white-space:pre-wrap;color:#94a3b8;font-size:12px;line-height:1.6;"><?= htmlspecialchars($logContent) ?></div>
<?php else: ?>
        <p style="color:#64748b;">今日日志文件不存在: <?= $logFile ?></p>
<?php endif; ?>
    </div>

    <!-- 修复建议 -->
    <div class="section">
        <h2><span class="step">🛠</span> 修复建议</h2>
        <ul class="check-list">
<?php if (in_array($task['status'], ['processing', 'submitting'])): ?>
            <?php if (empty($task['baidu_task_id'])): ?>
            <li><span class="icon">🔧</span> <strong>提交阶段卡住</strong><br>• 检查百度API配置<br>• 尝试重置状态让Worker重新处理</li>
            <?php else: ?>
            <li><span class="icon">🔧</span> <strong>API处理阶段卡住</strong><br>• 检查网络连接<br>• 检查百度API配额限制<br>• 查看队列Worker日志</li>
            <?php endif; ?>

            <?php if (empty($task['results']) && empty($task['standard_result'])): ?>
            <li><span class="icon">🔧</span> <strong>结果未保存</strong><br>• 尝试手动重置任务状态为 pending，让Worker重新处理<br>• 命令: <code>php yii queue/listen --color=0</code></li>
            <?php endif; ?>
<?php elseif ($task['status'] === 'failed'): ?>
            <li><span class="icon">🔧</span> <strong>任务已失败</strong><br>• 错误: <?= htmlspecialchars($task['result_error'] ?? $task['submit_error'] ?? '未知') ?><br>• 可以尝试重新提交处理</li>
<?php else: ?>
            <li><span class="icon">ℹ️</span> 任务状态: <?= $task['status'] ?>，暂无特殊修复建议。</li>
<?php endif; ?>
        </ul>
    </div>

</div>
</body>
</html>
