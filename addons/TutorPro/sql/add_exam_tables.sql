-- 试卷管理相关表
-- 创建时间: 2026-05-14

-- 试卷主表
CREATE TABLE IF NOT EXISTS `rf_addon_tutor_exam` (
    `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '试卷ID',
    `teacher_id` INT(11) UNSIGNED NOT NULL DEFAULT '0' COMMENT '教师ID',
    `name` VARCHAR(255) NOT NULL DEFAULT '' COMMENT '试卷名称',
    `subject` VARCHAR(50) NOT NULL DEFAULT '' COMMENT '科目',
    `grade_level` VARCHAR(50) NOT NULL DEFAULT '' COMMENT '年级',
    `questions` LONGTEXT COMMENT '题目列表JSON',
    `question_count` INT(11) NOT NULL DEFAULT '0' COMMENT '题目数量',
    `status` TINYINT(1) NOT NULL DEFAULT '1' COMMENT '状态：0禁用 1启用',
    `created_at` INT(11) NOT NULL DEFAULT '0' COMMENT '创建时间',
    `updated_at` INT(11) NOT NULL DEFAULT '0' COMMENT '更新时间',
    PRIMARY KEY (`id`),
    KEY `idx_teacher_id` (`teacher_id`),
    KEY `idx_subject` (`subject`),
    KEY `idx_grade_level` (`grade_level`),
    KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='试卷表';

-- 试卷推送记录表
CREATE TABLE IF NOT EXISTS `rf_addon_tutor_exam_record` (
    `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '记录ID',
    `exam_id` INT(11) UNSIGNED NOT NULL DEFAULT '0' COMMENT '试卷ID',
    `student_id` INT(11) UNSIGNED NOT NULL DEFAULT '0' COMMENT '学生ID',
    `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT '状态：pending待完成/completed已完成',
    `score` DECIMAL(5,2) NOT NULL DEFAULT '0.00' COMMENT '得分',
    `answer_sheet` LONGTEXT COMMENT '答题卡JSON',
    `created_at` INT(11) NOT NULL DEFAULT '0' COMMENT '创建时间',
    `updated_at` INT(11) NOT NULL DEFAULT '0' COMMENT '更新时间',
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_exam_student` (`exam_id`, `student_id`),
    KEY `idx_exam_id` (`exam_id`),
    KEY `idx_student_id` (`student_id`),
    KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='试卷推送记录表';
