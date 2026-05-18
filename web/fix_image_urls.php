<?php
/**
 * 修复 image_urls 字段 - 从 images 字段复制数据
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

echo "=== 修复 image_urls 字段 ===\n\n";

// 先查看影响多少条记录
$stmt = $pdo->query("
    SELECT COUNT(*) as cnt FROM rf_addon_tutor_task 
    WHERE (image_urls IS NULL OR image_urls = '') 
      AND images IS NOT NULL 
      AND images != ''
");
$affected = $stmt->fetch()['cnt'];
echo "将修复 {$affected} 条记录\n\n";

if ($affected === 0) {
    echo "没有需要修复的记录\n";
    exit;
}

// 执行修复
$stmt = $pdo->query("
    UPDATE rf_addon_tutor_task 
    SET image_urls = images 
    WHERE (image_urls IS NULL OR image_urls = '') 
      AND images IS NOT NULL 
      AND images != ''
");
$updated = $stmt->rowCount();
echo "已更新 {$updated} 条记录\n\n";

// 验证
$stmt = $pdo->query("
    SELECT COUNT(*) as cnt FROM rf_addon_tutor_task 
    WHERE (image_urls IS NULL OR image_urls = '') 
      AND images IS NOT NULL 
      AND images != ''
");
$remaining = $stmt->fetch()['cnt'];
echo "剩余未修复: {$remaining} 条\n";
