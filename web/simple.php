<?php
echo "Hello World - PHP OK<br>";
echo "PHP Version: " . phpversion() . "<br>";

// 测试数据库连接
try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
    echo "✅ 数据库连接成功<br>";
    
    // 查询所有任务状态（包括所有状态）
    $stmt = $pdo->query("SELECT id, task_id, status, api_type, LENGTH(images) as img_len, created_at FROM rf_addon_tutor_task ORDER BY created_at DESC LIMIT 20");
    $tasks = $stmt->fetchAll();
    
    if (empty($tasks)) {
        echo "❌ 数据库中没有任务<br>";
    } else {
        echo "<h3>最近10个任务:</h3>";
        echo "<table border='1' cellpadding='5' style='border-collapse:collapse'>";
        echo "<tr><th>ID</th><th>Task ID</th><th>状态</th><th>API类型</th><th>图片大小</th><th>创建时间</th></tr>";
        foreach ($tasks as $t) {
            echo "<tr>";
            echo "<td>{$t['id']}</td>";
            echo "<td>{$t['task_id']}</td>";
            echo "<td>{$t['status']}</td>";
            echo "<td>{$t['api_type']}</td>";
            echo "<td>{$t['img_len']} bytes</td>";
            echo "<td>{$t['created_at']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
} catch (PDOException $e) {
    echo "❌ 数据库连接失败: " . $e->getMessage() . "<br>";
}
?>
