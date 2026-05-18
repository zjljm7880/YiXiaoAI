<?php
$db = new PDO('mysql:host=localhost;dbname=yixiaoai;charset=utf8mb4', 'root', '402203');

// 直接更新绑定
$children = [9]; // 马军玉兰的ID
$affected = $db->prepare("UPDATE rf_addon_tutor_parent SET children = ? WHERE member_id = 5")->execute([json_encode($children)]);

echo "更新结果: {$affected} 行受影响\n";

// 验证
$stmt = $db->prepare("SELECT * FROM rf_addon_tutor_parent WHERE member_id = 5");
$stmt->execute();
$parent = $stmt->fetch(PDO::FETCH_ASSOC);
echo "更新后 children: {$parent['children']}\n";

// 解析验证
$childrenDecoded = json_decode($parent['children'], true);
print_r($childrenDecoded);
