<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>最简单的测试</title>
</head>
<body>
    <h1>最简单的测试页面</h1>
    <p id="output">页面加载中...</p>

<?php
echo "<h2>PHP执行结果</h2>";
echo "<p>PHP正在执行...</p>";

try {
    echo "<p>1. 尝试连接数据库...</p>";
    
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    
    echo "<p style='color:green'>2. 数据库连接成功！</p>";
    
    $stmt = $pdo->query("SELECT task_id FROM rf_addon_tutor_task LIMIT 3");
    $tasks = $stmt->fetchAll();
    
    echo "<p>3. 找到 " . count($tasks) . " 个任务</p>";
    
    foreach ($tasks as $task) {
        echo "<p>- 任务ID: " . htmlspecialchars($task['task_id']) . "</p>";
    }
    
} catch (Exception $e) {
    echo "<p style='color:red'>错误: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<p>4. PHP执行完成</p>";
?>

<script>
    document.getElementById('output').textContent = 'JavaScript执行成功';
</script>
</body>
</html>
