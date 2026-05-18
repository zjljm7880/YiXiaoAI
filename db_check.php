<?php
try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'yixiao', '402203');
    
    // 按学生统计
    $stmt = $pdo->query("SELECT student_id, COUNT(*) as cnt FROM rf_addon_tutor_mistake GROUP BY student_id ORDER BY cnt DESC");
    echo "按学生统计:\n";
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "student_id={$row['student_id']}: {$row['cnt']}条\n";
    }
    
    // 马军玉兰的错题 (student_id=9)
    echo "\n=== 马军玉兰 (student_id=9) 的错题 ===\n";
    $stmt = $pdo->query("SELECT * FROM rf_addon_tutor_mistake WHERE student_id=9 LIMIT 3");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo json_encode($row, JSON_UNESCAPED_UNICODE) . "\n\n";
    }
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
