<?php
/**
 * 查找数据库中的任务图片
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    
    // 查询最近的图片路径
    $stmt = $pdo->query("SELECT id, images, created_at FROM rf_addon_tutor_task WHERE images IS NOT NULL AND images != '' ORDER BY id DESC LIMIT 3");
    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<h3>数据库中的任务图片</h3>";
    echo "<table border='1' cellpadding='8' style='border-collapse:collapse'>";
    echo "<tr><th>ID</th><th>Images (JSON)</th><th>Created</th></tr>";
    
    foreach ($tasks as $task) {
        $images = json_decode($task['images'], true);
        echo "<tr>";
        echo "<td>" . $task['id'] . "</td>";
        echo "<td><pre>" . json_encode($images, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "</pre></td>";
        echo "<td>" . $task['created_at'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // 尝试找第一个图片文件
    if (!empty($images) && is_array($images)) {
        $firstImg = $images[0];
        $imgPath = 'H:/phpstudy_pro/WWW/YiXiaoAi/web/' . ltrim($firstImg, '/');
        
        echo "<p>尝试路径: $imgPath</p>";
        echo "<p>文件存在: " . (file_exists($imgPath) ? '是' : '否') . "</p>";
        
        if (file_exists($imgPath)) {
            echo "<p>文件大小: " . filesize($imgPath) . " bytes</p>";
        }
    }
    
} catch (Exception $e) {
    echo "<p style='color:red'>错误: " . $e->getMessage() . "</p>";
}
