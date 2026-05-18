-- =====================================================
-- TutorPro插件清理脚本 v2
-- 请在phpMyAdmin中执行此SQL (数据库: yixiaoai)
-- =====================================================

-- 1. 删除TutorPro相关的迁移记录
DELETE FROM `rf_migration` WHERE `description` LIKE '%tutor%' OR `description` LIKE '%Tutor%' OR `description` LIKE '%tutor_pro%';
SELECT CONCAT('已删除迁移记录: ', ROW_COUNT(), ' 条') AS result;

-- 2. 删除插件记录
DELETE FROM `rf_common_addons` WHERE `name` = 'TutorPro';
SELECT CONCAT('已删除插件记录: ', ROW_COUNT(), ' 条') AS result;

-- 3. 删除TutorPro创建的所有权限记录
DELETE FROM `rf_rbac_auth_item` WHERE `addon_name` = 'TutorPro';
SELECT CONCAT('已删除权限记录: ', ROW_COUNT(), ' 条') AS result;

DELETE FROM `rf_rbac_auth_item_child` WHERE `parent` IN (SELECT `name` FROM `rf_rbac_auth_item` WHERE `addon_name` = 'TutorPro');
SELECT CONCAT('已删除权限关系记录: ', ROW_COUNT(), ' 条') AS result;

-- 4. 删除数据表
DROP TABLE IF EXISTS `rf_addon_tutor_question`;
DROP TABLE IF EXISTS `rf_addon_tutor_answer`;
DROP TABLE IF EXISTS `rf_addon_tutor_mistake`;
DROP TABLE IF EXISTS `rf_addon_tutor_knowledge`;
DROP TABLE IF EXISTS `rf_addon_tutor_report`;
DROP TABLE IF EXISTS `rf_addon_tutor_task`;
DROP TABLE IF EXISTS `rf_addon_tutor_config`;

SELECT '清理完成！可以重新安装TutorPro插件了。' AS result;
