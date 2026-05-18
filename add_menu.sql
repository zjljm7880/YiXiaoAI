-- 先删除旧的"发送作业"菜单
DELETE FROM `rf_common_menu` WHERE `name` = 'homework/index' AND `addon_name` = 'TutorPro';

-- 插入新的"作业管理"主菜单（父级为 TutorPro 分类）
-- 注意：需要先获取 TutorPro 的菜单分类 ID，这里假设 cate_id 为 TutorPro 的 ID
-- 实际执行前需要先查询 cate_id

-- 方法：先找到 TutorPro 的菜单分类 ID
-- SELECT id FROM rf_common_menu_cate WHERE addon_name = 'TutorPro' LIMIT 1;

-- 假设 cate_id = X，则插入如下：
-- INSERT INTO `rf_common_menu` (`title`, `name`, `icon`, `pid`, `level`, `url`, `sort`, `status`, `addon_name`, `is_addon`, `cate_id`, `created_at`, `updated_at`) 
-- VALUES ('作业管理', 'homework/index', 'fa fa-book', X, 1, 'homework/index', 50, 1, 'TutorPro', 1, X, UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 子菜单：
-- INSERT INTO `rf_common_menu` (`title`, `name`, `icon`, `pid`, `level`, `url`, `sort`, `status`, `addon_name`, `is_addon`, `cate_id`, `created_at`, `updated_at`) 
-- VALUES ('作业列表', 'homework/index', 'fa fa-list', LAST_INSERT_ID(), 2, 'homework/index', 10, 1, 'TutorPro', 1, X, UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 由于无法知道准确的 cate_id，让我用 PHP 脚本来执行
