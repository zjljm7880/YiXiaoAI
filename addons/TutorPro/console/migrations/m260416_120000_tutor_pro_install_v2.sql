-- 修复 rf_addon_tutor_task 表结构，添加缺失字段
-- 执行前请备份数据库

-- 添加缺失字段
ALTER TABLE `rf_addon_tutor_task` 
ADD COLUMN IF NOT EXISTS `student_id` INT(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '学生ID' AFTER `user_id`,
ADD COLUMN IF NOT EXISTS `student_name` VARCHAR(100) NOT NULL DEFAULT '' COMMENT '学生姓名' AFTER `student_id`,
ADD COLUMN IF NOT EXISTS `subject` VARCHAR(20) NOT NULL DEFAULT 'math' COMMENT '科目' AFTER `student_name`,
ADD COLUMN IF NOT EXISTS `grade_level` TINYINT(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '年级' AFTER `subject`;

-- 如果上面的语法不支持，使用下面的单独语句
-- ALTER TABLE `rf_addon_tutor_task` ADD COLUMN `student_id` INT(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '学生ID';
-- ALTER TABLE `rf_addon_tutor_task` ADD COLUMN `student_name` VARCHAR(100) NOT NULL DEFAULT '' COMMENT '学生姓名';
-- ALTER TABLE `rf_addon_tutor_task` ADD COLUMN `subject` VARCHAR(20) NOT NULL DEFAULT 'math' COMMENT '科目';
-- ALTER TABLE `rf_addon_tutor_task` ADD COLUMN `grade_level` TINYINT(3) UNSIGNED NOT NULL DEFAULT 1 COMMENT '年级';

SELECT '表结构修复完成' AS status;
