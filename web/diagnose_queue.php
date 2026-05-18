<?php
/**
 * 诊断队列和任务状态脚本
 */

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>系统诊断工具</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        h1 { color: #333; border-bottom: 2px solid #4CAF50; padding-bottom: 10px; }
        h2 { color: #666; margin-top: 30px; }
        .section { background: #f9f9f9; padding: 15px; margin: 10px 0; border-radius: 5px; }
        .success { color: green; font-weight: bold; }
        .error { color: red; font-weight: bold; }
        .warning { color: orange; font-weight: bold; }
        table { border-collapse: collapse; width: 100%; margin-top: 10px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #4CAF50; color: white; }
        tr:nth-child(even) { background-color: #f2f2f2; }
        .btn { display: inline-block; padding: 10px 20px; background: #4CAF50; color: white; text-decoration: none; border-radius: 5px; margin: 5px; }
        .btn:hover { background: #45a049; }
    </style>
</head>
<body>

<h1>🔍 YiXiaoAi 系统诊断工具</h1>
<p>生成时间：<?php echo date('Y-m-d H:i:s'); ?></p>

<?php
try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo '<div class="section"><h2>✅ 数据库连接成功</h2></div>';
    
    // ========== 1. 任务状态统计 ==========
    echo '<h2>📊 任务状态统计</h2>';
    $stmt = $pdo->query("SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing,
        SUM(CASE WHEN status = 'submitting' THEN 1 ELSE 0 END) as submitting,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
        FROM rf_addon_tutor_task");
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo '<table>';
    echo '<tr><th>状态</th><th>数量</th></tr>';
    echo "<tr><td>总任务数</td><td>{$stats['total']}</td></tr>";
    echo "<tr><td>待处理 (pending)</td><td class='warning'>{$stats['pending']}</td></tr>";
    echo "<tr><td>处理中 (processing)</td><td class='warning'>{$stats['processing']}</td></tr>";
    echo "<tr><td>提交中 (submitting)</td><td class='error'>{$stats['submitting']}</td></tr>";
    echo "<tr><td>已完成 (completed)</td><td class='success'>{$stats['completed']}</td></tr>";
    echo "<tr><td>失败 (failed)</td><td class='error'>{$stats['failed']}</td></tr>";
    echo '</table>';
    
    // ========== 2. 处理中的任务详情 ==========
    if ($stats['processing'] > 0 || $stats['submitting'] > 0) {
        echo '<h2>⏳ 处理中的任务详情</h2>';
        $stmt = $pdo->query("SELECT task_id, student_id, subject, grade_level, status, result_status, fusion_status, submit_status, retry_count, error_msg, created_at, updated_at 
            FROM rf_addon_tutor_task 
            WHERE status IN ('processing', 'submitting') OR result_status = 'processing'
            ORDER BY created_at DESC 
            LIMIT 10");
        
        $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (!empty($tasks)) {
            echo '<table>';
            echo '<tr><th>Task ID</th><th>学生</th><th>科目</th><th>状态</th><th>重试</th><th>创建时间</th><th>错误信息</th></tr>';
            foreach ($tasks as $task) {
                $errorClass = !empty($task['error_msg']) ? 'error' : '';
                echo "<tr>";
                echo "<td><code>{$task['task_id']}</code></td>";
                echo "<td>{$task['student_id']}</td>";
                echo "<td>{$task['subject']}</td>";
                echo "<td>Status:{$task['status']}, Result:{$task['result_status']}</td>";
                echo "<td>{$task['retry_count']}</td>";
                echo "<td>" . date('Y-m-d H:i:s', $task['created_at']) . "</td>";
                echo "<td class='{$errorClass}'>" . ($task['error_msg'] ?? '无') . "</td>";
                echo '</tr>';
            }
            echo '</table>';
        } else {
            echo '<p>没有找到处理中的任务</p>';
        }
    }
    
    // ========== 3. 最近失败的任务 ==========
    echo '<h2>❌ 最近失败的任务</h2>';
    $stmt = $pdo->query("SELECT task_id, student_id, subject, error_msg, retry_count, created_at 
        FROM rf_addon_tutor_task 
        WHERE status = 'failed' OR result_status = 'failed'
        ORDER BY created_at DESC 
        LIMIT 5");
    
    $failedTasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (!empty($failedTasks)) {
        echo '<table>';
        echo '<tr><th>Task ID</th><th>学生</th><th>科目</th><th>重试次数</th><th>错误信息</th></tr>';
        foreach ($failedTasks as $task) {
            echo "<tr>";
            echo "<td><code>{$task['task_id']}</code></td>";
            echo "<td>{$task['student_id']}</td>";
            echo "<td>{$task['subject']}</td>";
            echo "<td>{$task['retry_count']}</td>";
            echo "<td class='error'>" . htmlspecialchars($task['error_msg'] ?? '无') . "</td>";
            echo '</tr>';
        }
        echo '</table>';
    } else {
        echo '<p class="success">没有失败的任务</p>';
    }
    
    // ========== 4. API 数据完整性检查 ==========
    echo '<h2>📦 API 数据完整性</h2>';
    $stmt = $pdo->query("SELECT 
        SUM(CASE WHEN raw_paddle_vl IS NOT NULL AND raw_paddle_vl != '' THEN 1 ELSE 0 END) as paddle_count,
        SUM(CASE WHEN raw_paper_cut IS NOT NULL AND raw_paper_cut != '' THEN 1 ELSE 0 END) as papercut_count,
        SUM(CASE WHEN raw_correct IS NOT NULL AND raw_correct != '' THEN 1 ELSE 0 END) as correct_count,
        SUM(CASE WHEN raw_doc_analysis IS NOT NULL AND raw_doc_analysis != '' THEN 1 ELSE 0 END) as docanalysis_count,
        SUM(CASE WHEN results IS NOT NULL AND results != '' THEN 1 ELSE 0 END) as results_count
        FROM rf_addon_tutor_task");
    $apiStats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo '<table>';
    echo '<tr><th>API 类型</th><th>有数据的任务数</th></tr>';
    echo "<tr><td>PaddleVL 文档解析</td><td>{$apiStats['paddle_count']}</td></tr>";
    echo "<tr><td>PaperCut 试卷切题</td><td>{$apiStats['papercut_count']}</td></tr>";
    echo "<tr><td>Correct 智能批改</td><td>{$apiStats['correct_count']}</td></tr>";
    echo "<tr><td>DocAnalysis 文档分析</td><td>{$apiStats['docanalysis_count']}</td></tr>";
    echo "<tr><td>融合结果</td><td>{$apiStats['results_count']}</td></tr>";
    echo '</table>';
    
    // ========== 5. 百度 API 配置检查 ==========
    echo '<h2>⚙️ 百度 API 配置</h2>';
    $stmt = $pdo->query("SELECT `key`, value FROM {{%addon_tutor_config}} WHERE `key` IN ('baidu_app_id', 'baidu_api_key', 'baidu_secret_key')");
    $configs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $configMap = [];
    foreach ($configs as $c) {
        $configMap[$c['key']] = $c['value'];
    }
    
    echo '<table>';
    echo '<tr><th>配置项</th><th>值</th><th>状态</th></tr>';
    
    $appId = $configMap['baidu_app_id'] ?? '';
    $apiKey = $configMap['baidu_api_key'] ?? '';
    $secretKey = $configMap['baidu_secret_key'] ?? '';
    
    echo "<tr><td>baidu_app_id</td><td>" . ($appId ? substr($appId, 0, 4) . '...' : '<span class="error">未配置</span>') . "</td><td>" . ($appId ? '<span class="success">已配置</span>' : '<span class="error">缺失</span>') . "</td></tr>";
    echo "<tr><td>baidu_api_key</td><td>" . ($apiKey ? substr($apiKey, 0, 8) . '...' : '<span class="error">未配置</span>') . "</td><td>" . ($apiKey ? '<span class="success">已配置</span>' : '<span class="error">缺失</span>') . "</td></tr>";
    echo "<tr><td>baidu_secret_key</td><td>" . ($secretKey ? substr($secretKey, 0, 8) . '...' : '<span class="error">未配置</span>') . "</td><td>" . ($secretKey ? '<span class="success">已配置</span>' : '<span class="error">缺失</span>') . "</td></tr>";
    echo '</table>';
    
    $hasAllConfig = !empty($appId) && !empty($apiKey) && !empty($secretKey);
    echo '<p>配置状态：' . ($hasAllConfig ? '<span class="success">✅ 所有配置已设置</span>' : '<span class="error">❌ 缺少必要配置</span>') . '</p>';
    
    // ========== 6. 建议操作 ==========
    echo '<h2>💡 建议操作</h2>';
    
    $issues = [];
    if ($stats['submitting'] > 0) {
        $issues[] = "有 {$stats['submitting']} 个任务卡在 'submitting' 状态，可能 API 调用超时";
    }
    if ($stats['processing'] > 0) {
        $issues[] = "有 {$stats['processing']} 个任务在 'processing' 状态，可能队列未执行";
    }
    if (!$hasAllConfig) {
        $issues[] = "百度 API 配置不完整，请检查后台设置";
    }
    if ($stats['failed'] > 0) {
        $issues[] = "有 {$stats['failed']} 个失败任务，建议查看错误信息并手动重试";
    }
    
    if (empty($issues)) {
        echo '<p class="success">系统运行正常，未发现明显问题</p>';
    } else {
        echo '<ul>';
        foreach ($issues as $issue) {
            echo "<li class='error'>{$issue}</li>";
        }
        echo '</ul>';
        
        echo '<h3>解决方案</h3>';
        echo '<ol>';
        if ($stats['submitting'] > 0 || $stats['processing'] > 0) {
            echo '<li><strong>启动队列 Worker:</strong><br>';
            echo '在终端运行：<code>cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web && php yii tutor-pro/process --watch</code><br>';
            echo '或者使用 Supervisor 管理队列进程';
            echo '</li>';
        }
        if (!$hasAllConfig) {
            echo '<li><strong>配置百度 API:</strong><br>';
            echo '进入后台 → 教师辅助系统设置 → 配置百度 API Key 和 Secret Key';
            echo '</li>';
        }
        if ($stats['failed'] > 0) {
            echo '<li><strong>重试失败任务:</strong><br>';
            echo '访问：<a href="reset_failed_tasks.php" class="btn">重置失败任务</a> 或手动更新数据库状态';
            echo '</li>';
        }
        echo '</ol>';
    }
    
} catch (PDOException $e) {
    echo '<div class="section"><h2>❌ 数据库连接失败</h2></div>';
    echo '<p class="error">错误信息：' . htmlspecialchars($e->getMessage()) . '</p>';
}
?>

</body>
</html>
