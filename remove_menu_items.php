<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/vendor/yiisoft/yii2/Yii.php';

use yii\db\Connection;

$db = new Connection([
    'dsn' => 'mysql:host=127.0.0.1;dbname=yixiaoai',
    'username' => 'yixiao',
    'password' => '402203',
    'charset' => 'utf8mb4',
]);

// 直接删除菜单项（按ID）
$db->createCommand("DELETE FROM rf_common_menu WHERE id IN (178, 182)")->execute();

echo "已删除菜单ID 178 (添加教师) 和 182 (添加班级)\n";

// 验证
echo "\n删除后剩余菜单:\n";
$menus = $db->createCommand("SELECT id, title, pid FROM rf_common_menu WHERE cate_id = 37 ORDER BY id")->queryAll();
foreach ($menus as $m) {
    $pid = $m['pid'] ?: '0 (顶级)';
    echo "  ID: {$m['id']}, Title: {$m['title']}, ParentID: $pid\n";
}

echo "\n完成！请刷新后台页面查看菜单变化。\n";
