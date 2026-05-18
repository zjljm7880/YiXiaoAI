<?php
// 修复现有 token 的 group 字段
$db = new PDO('mysql:host=localhost;dbname=yixiaoai;charset=utf8mb4', 'root', '402203');

// 找出所有家长 member_id
$stmt = $db->query("SELECT DISTINCT member_id FROM rf_addon_tutor_parent");
$parentIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

// 更新这些家长的 token
foreach ($parentIds as $memberId) {
    $affected = $db->prepare("UPDATE rf_member_access_token SET `group` = 'parent' WHERE member_id = ? AND (`group` = '' OR `group` IS NULL)")->execute([$memberId]);
    echo "Updated member_id {$memberId}: {$affected} rows affected\n";
}

// 验证
echo "\n=== 更新后的家长 Token ===\n";
$stmt = $db->query("SELECT t.*, m.username 
    FROM rf_member_access_token t 
    LEFT JOIN rf_member m ON t.member_id = m.id 
    WHERE t.`group` = 'parent'
    ORDER BY t.create_time DESC LIMIT 10");
foreach($stmt as $row) {
    echo "member_id: {$row['member_id']}, username: {$row['username']}, `group`: '{$row['group']}', token: " . substr($row['token'], 0, 15) . "...\n";
}
