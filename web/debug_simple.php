<?php
/**
 * 简化任务诊断页面（不依赖 Yii 框架）
 * 访问：http://yixiaoai/debug_simple.php?id=task_1777510630_8419
 */

header('Content-Type: text/html; charset=utf-8');

$id = $_GET['id'] ?? '';

echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>任务诊断</title>";
echo "<style>body{font-family:monospace;margin:20px;} .ok{color:green;} .err{color:red;}</style>";
echo "</head><body>";

echo "<h1>任务诊断</h1>";

if (empty($id)) {
    echo "<p>用法：<code>?id=task_xxx</code></p>";
    echo "</body></html>";
    exit;
}

echo "<h2>查询任务：{$id}</h2>";

try {
    // 连接数据库
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // 获取任务信息
    $stmt = $pdo->prepare('SELECT * FROM rf_addon_tutor_task WHERE task_id = ?');
    $stmt->execute([$id]);
    $task = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$task) {
        echo "<p class='err'>❌ 任务不存在：{$id}</p>";
    } else {
        echo "<h3>基本信息</h3>";
        echo "<p><strong>task_id:</strong> " . htmlspecialchars($task['task_id']) . "</p>";
        echo "<p><strong>status:</strong> " . htmlspecialchars($task['status']) . "</p>";
        echo "<p><strong>submit_status:</strong> " . htmlspecialchars($task['submit_status'] ?? 'NULL') . "</p>";
        echo "<p><strong>result_status:</strong> " . htmlspecialchars($task['result_status'] ?? 'NULL') . "</p>";
        echo "<p><strong>retry_count:</strong> " . $task['retry_count'] . "</p>";
        echo "<p><strong>created_at:</strong> " . date('Y-m-d H:i:s', $task['created_at']) . "</p>";
        echo "<p><strong>updated_at:</strong> " . date('Y-m-d H:i:s', $task['updated_at']) . "</p>";
        
        echo "<h3>API 数据状态</h3>";
        echo "<p><strong>raw_correct:</strong> " . (empty($task['raw_correct']) ? '<span class="err">空</span>' : '<span class="ok">有数据(' . strlen($task['raw_correct']) . '字节)</span>') . "</p>";
        echo "<p><strong>raw_paper_cut:</strong> " . (empty($task['raw_paper_cut']) ? '<span class="err">空</span>' : '<span class="ok">有数据(' . strlen($task['raw_paper_cut']) . '字节)</span>') . "</p>";
        echo "<p><strong>raw_paddle_vl:</strong> " . (empty($task['raw_paddle_vl']) ? '<span class="err">空</span>' : '<span class="ok">有数据(' . strlen($task['raw_paddle_vl']) . '字节)</span>') . "</p>";
        echo "<p><strong>raw_doc_analysis:</strong> " . (empty($task['raw_doc_analysis']) ? '<span class="err">空</span>' : '<span class="ok">有数据(' . strlen($task['raw_doc_analysis']) . '字节)</span>') . "</p>";
        echo "<p><strong>results:</strong> " . (empty($task['results']) ? '<span class="err">空</span>' : '<span class="ok">有数据(' . strlen($task['results']) . '字节)</span>') . "</p>";
        
        // 检查图片文件
        echo "<h3>图片文件</h3>";
        $images = json_decode($task['images'], true);
        if (!empty($images) && is_array($images)) {
            foreach ($images as $idx => $img) {
                $fullPath = 'H:/phpstudy_pro/WWW/YiXiaoAi/web/' . ltrim($img, '/');
                $exists = file_exists($fullPath);
                echo "<p>[{$idx}] {$img} - " . ($exists ? '<span class="ok">存在</span>' : '<span class="err">不存在</span>') . "</p>";
            }
        } else {
            echo "<p class='err'>无图片数据或格式错误</p>";
        }
        
        // 操作按钮
        echo "<h3>操作</h3>";
        echo "<p><a href='?id={$id}&action=reset' onclick='return confirm(\"确认重置任务状态？\")'>重置任务状态（设为 pending）</a></p>";
        echo "<p><a href='?id={$id}&action=clear_retry' onclick='return confirm(\"确认清空重试次数？\")'>清空重试次数</a></p>";
        
        // 执行操作
        $action = $_GET['action'] ?? '';
        if ($action === 'reset') {
            $pdo->prepare('UPDATE rf_addon_tutor_task SET status = "pending", updated_at = ? WHERE task_id = ?')->execute([time(), $id]);
            echo "<p class='ok'>✅ 任务状态已重置为 pending</p>";
            echo "<script>setTimeout(function(){window.location.href="?id={$id}";}, 1000);</script>";
        }
        if ($action === 'clear_retry') {
            $pdo->prepare('UPDATE rf_addon_tutor_task SET retry_count = 0, updated_at = ? WHERE task_id = ?')->execute([time(), $id]);
            echo "<p class='ok'>✅ 重试次数已清空</p>";
            echo "<script>setTimeout(function(){window.location.href="?id={$id}";}, 1000);</script>";
        }
    }
    
} catch (\Exception $e) {
    echo "<p class='err'>数据库错误：" . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<hr><p><a href='?'>返回</a></p>";
echo "</body></html>";
