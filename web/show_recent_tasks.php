<?php
/**
 * 检查最近的正常上传任务
 */
try {
    $pdo = new PDO(
        "mysql:host=127.0.0.1;port=3306;dbname=yixiaoai;charset=utf8mb4",
        "yixiao",
        "402203"
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("DB连接失败: " . $e->getMessage());
}

echo "=== 今天的任务（按时间倒序）===\n";
$stmt = $pdo->query("
    SELECT task_id, images, image_urls, created_at, status, submit_status, result_status 
    FROM rf_addon_tutor_task 
    WHERE DATE(FROM_UNIXTIME(created_at)) = CURDATE()
    ORDER BY created_at DESC
    LIMIT 20
");

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "Task: {$row['task_id']}\n";
    echo "  images: " . substr($row['images'], 0, 100) . (strlen($row['images']) > 100 ? '...' : '') . "\n";
    echo "  image_urls: " . substr($row['image_urls'], 0, 100) . (strlen($row['image_urls']) > 100 ? '...' : '') . "\n";
    echo "  created: {$row['created_at']} (" . date('Y-m-d H:i:s', $row['created_at']) . ")\n";
    echo "  status: {$row['status']} / submit: {$row['submit_status']} / result: {$row['result_status']}\n";
    
    // 检查图片是否存在
    $imgPath = 'H:/phpstudy_pro/WWW/' . ltrim(json_decode($row['images'], true)[0] ?? '', '/');
    echo "  图片存在: " . (file_exists($imgPath) ? '是' : '否') . " ($imgPath)\n";
    echo "---\n";
}

echo "\n=== uploads目录今天的文件 ===\n";
$uploadsDir = 'H:/phpstudy_pro/WWW/uploads';
$files = glob($uploadsDir . '/correction_*.{jpg,jpeg}', GLOB_BRACE);
$todayStart = strtotime('today');
$todayFiles = array_filter($files, function($f) use ($todayStart) {
    return filemtime($f) >= $todayStart;
});
if (empty($todayFiles)) {
    echo "今天没有新上传的文件\n";
} else {
    foreach ($todayFiles as $f) {
        echo basename($f) . " (" . date('Y-m-d H:i:s', filemtime($f)) . ")\n";
    }
}
