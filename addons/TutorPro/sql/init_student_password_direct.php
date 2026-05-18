<?php
/**
 * 直接执行SQL初始化学生密码
 */

$host = '127.0.0.1';
$dbname = 'yixiaoai';
$username = 'yixiao';
$password = '402203';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "连接数据库成功\n\n";
    
    // 生成密码哈希
    $defaultPassword = '123456';
    $passwordHash = password_hash($defaultPassword, PASSWORD_DEFAULT);
    echo "默认密码: $defaultPassword\n";
    echo "密码哈希: $passwordHash\n\n";
    
    // 执行更新
    $sql = "UPDATE rf_addon_tutor_student 
            SET username = name,
                password_hash = :hash,
                bind_code = LPAD(FLOOR(RAND() * 900000 + 100000), 6, '0')
            WHERE status = 1
            AND (username IS NULL OR username = '' OR password_hash IS NULL OR password_hash = '')";
    
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':hash', $passwordHash);
    $affected = $stmt->execute();
    
    $count = $stmt->rowCount();
    echo "更新了 $count 名学生\n\n";
    
    // 查看结果
    $students = $pdo->query("SELECT id, name, username, bind_code, 
        CASE WHEN password_hash IS NOT NULL AND password_hash != '' THEN '已设置' ELSE '未设置' END as password_status
        FROM rf_addon_tutor_student WHERE status = 1")->fetchAll(PDO::FETCH_ASSOC);
    
    echo "学生列表:\n";
    echo str_repeat("-", 60) . "\n";
    foreach ($students as $s) {
        printf("%-10s | %-15s | %-10s | %s\n", 
            $s['name'], 
            $s['username'], 
            $s['bind_code'],
            $s['password_status']);
    }
    
    echo "\n初始化完成！\n";
    echo "学生可以使用以下方式登录：\n";
    echo "- 用户名: 学生姓名\n";
    echo "- 密码: 123456\n";
    
} catch (PDOException $e) {
    echo "错误: " . $e->getMessage() . "\n";
    exit(1);
}
