-- =====================================================
-- TutorPro 学生/教师/班级体系扩展
-- 数据库: yixiaoai  执行工具: phpMyAdmin
-- =====================================================

-- 1. 学生档案扩展表（补充 rf_member 没有的教育信息）
CREATE TABLE IF NOT EXISTS `rf_addon_tutor_student_profile` (
  `id`           int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_id`    int(11) UNSIGNED NOT NULL COMMENT '关联 rf_member.id',
  `student_no`   varchar(50) DEFAULT '' COMMENT '学号',
  `realname`     varchar(50) DEFAULT '' COMMENT '真实姓名（冗余方便查询）',
  `grade_level`  tinyint(2) UNSIGNED DEFAULT 1 COMMENT '年级 1-12',
  `class_name`   varchar(50) DEFAULT '' COMMENT '班级名称（如：三年二班）',
  `school`       varchar(100) DEFAULT '' COMMENT '学校名称',
  `parent_mobile` varchar(20) DEFAULT '' COMMENT '家长手机号',
  `avatar`       varchar(255) DEFAULT '' COMMENT '头像URL',
  `remark`       varchar(255) DEFAULT '' COMMENT '备注',
  `status`       tinyint(1) DEFAULT 1 COMMENT '状态 1启用 0禁用',
  `created_at`   int(11) UNSIGNED DEFAULT 0,
  `updated_at`   int(11) UNSIGNED DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_member_id` (`member_id`),
  KEY `idx_grade_class` (`grade_level`, `class_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='学生档案扩展表';


-- 2. 教师档案表
CREATE TABLE IF NOT EXISTS `rf_addon_tutor_teacher_profile` (
  `id`           int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_id`    int(11) UNSIGNED NOT NULL COMMENT '关联 rf_member.id',
  `teacher_no`   varchar(50) DEFAULT '' COMMENT '工号',
  `realname`     varchar(50) DEFAULT '' COMMENT '真实姓名',
  `subject`      varchar(20) DEFAULT '' COMMENT '主教科目',
  `school`       varchar(100) DEFAULT '' COMMENT '学校',
  `avatar`       varchar(255) DEFAULT '' COMMENT '头像URL',
  `remark`       varchar(255) DEFAULT '' COMMENT '备注',
  `status`       tinyint(1) DEFAULT 1,
  `created_at`   int(11) UNSIGNED DEFAULT 0,
  `updated_at`   int(11) UNSIGNED DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_member_id` (`member_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='教师档案扩展表';


-- 3. 班级表（一个教师可以管理多个班级）
CREATE TABLE IF NOT EXISTS `rf_addon_tutor_class` (
  `id`           int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `teacher_id`   int(11) UNSIGNED NOT NULL COMMENT '创建教师的 member_id',
  `name`         varchar(100) NOT NULL COMMENT '班级名称 如：三年二班数学',
  `grade_level`  tinyint(2) UNSIGNED DEFAULT 1 COMMENT '年级',
  `subject`      varchar(20) DEFAULT '' COMMENT '科目（可为空，表示全科）',
  `school`       varchar(100) DEFAULT '' COMMENT '学校',
  `student_count` int(11) UNSIGNED DEFAULT 0 COMMENT '学生人数（冗余统计）',
  `status`       tinyint(1) DEFAULT 1,
  `created_at`   int(11) UNSIGNED DEFAULT 0,
  `updated_at`   int(11) UNSIGNED DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_teacher` (`teacher_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='班级表';


-- 4. 班级-学生关联表（多对多）
CREATE TABLE IF NOT EXISTS `rf_addon_tutor_class_student` (
  `id`           int(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `class_id`     int(11) UNSIGNED NOT NULL COMMENT '班级ID',
  `student_id`   int(11) UNSIGNED NOT NULL COMMENT '学生 member_id',
  `joined_at`    int(11) UNSIGNED DEFAULT 0 COMMENT '加入时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_class_student` (`class_id`, `student_id`),
  KEY `idx_student` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='班级学生关联表';


-- 5. 给现有批改任务表增加 student_id 字段（记录是哪个学生的作业）
-- 若字段不存在则添加
ALTER TABLE `rf_addon_tutor_task`
  ADD COLUMN IF NOT EXISTS `student_id` int(11) UNSIGNED DEFAULT 0 COMMENT '学生 member_id（老师代操作时填写）' AFTER `user_id`,
  ADD COLUMN IF NOT EXISTS `student_name` varchar(50) DEFAULT '' COMMENT '学生姓名（冗余）' AFTER `student_id`,
  ADD COLUMN IF NOT EXISTS `image_urls` text COMMENT '所有上传图片URL列表(JSON)' AFTER `images`,
  ADD COLUMN IF NOT EXISTS `subject` varchar(20) DEFAULT '' COMMENT '科目' AFTER `image_urls`,
  ADD COLUMN IF NOT EXISTS `grade_level` tinyint(2) UNSIGNED DEFAULT 1 COMMENT '年级' AFTER `subject`;


-- 6. 预插入几条测试学生数据（基于已有的 rf_member）
-- 注意：这里假设已有 member_id 为 1,2,3 的用户，实际按需调整
INSERT IGNORE INTO `rf_addon_tutor_student_profile`
  (`member_id`, `student_no`, `realname`, `grade_level`, `class_name`, `school`, `created_at`, `updated_at`)
VALUES
  (1, 'S2026001', '张小明', 3, '三年二班', '实验小学', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
  (2, 'S2026002', '李晓红', 3, '三年二班', '实验小学', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
  (3, 'S2026003', '王大壮', 4, '四年一班', '实验小学', UNIX_TIMESTAMP(), UNIX_TIMESTAMP())
ON DUPLICATE KEY UPDATE `updated_at` = UNIX_TIMESTAMP();

SELECT '学生/教师/班级体系表创建完成！' AS result;
