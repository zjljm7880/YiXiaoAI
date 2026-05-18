-- 扩展 homework 表
ALTER TABLE `rf_addon_tutor_homework` 
ADD COLUMN `publish_mode` tinyint(1) DEFAULT 1 COMMENT '发布方式: 1=单发 2=班级' AFTER `created_at`,
ADD COLUMN `attachments` text COMMENT '附件列表 JSON' AFTER `publish_mode`,
ADD COLUMN `status` tinyint(1) DEFAULT 0 COMMENT '状态: 0=草稿 1=已发布 2=进行中 3=已截止 4=已关闭' AFTER `attachments`,
ADD COLUMN `published_at` int(11) DEFAULT NULL COMMENT '发布时间' AFTER `status`,
ADD COLUMN `total_submitted` int(11) DEFAULT 0 COMMENT '总提交数' AFTER `published_at`,
ADD COLUMN `total_corrected` int(11) DEFAULT 0 COMMENT '总批改数' AFTER `total_submitted`;

-- 创建 homework_submission 表
CREATE TABLE IF NOT EXISTS `rf_addon_tutor_homework_submission` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `homework_id` int(11) NOT NULL COMMENT '作业ID',
  `student_id` int(11) NOT NULL COMMENT '学生ID',
  `student_name` varchar(50) DEFAULT '' COMMENT '学生姓名',
  `class_id` int(11) NOT NULL COMMENT '班级ID',
  `submit_images` text COMMENT '提交图片 JSON',
  `submit_files` text COMMENT '提交文件 JSON',
  `submit_text` text COMMENT '文字提交内容',
  `submit_status` tinyint(1) DEFAULT 0 COMMENT '提交状态: 0=未提交 1=已提交',
  `submit_at` int(11) DEFAULT NULL COMMENT '提交时间',
  `correction_status` tinyint(1) DEFAULT 0 COMMENT '批改状态: 0=待批改 1=批改中 2=已完成',
  `correction_progress` varchar(50) DEFAULT '0/0' COMMENT '批改进度',
  `total_score` decimal(10,2) DEFAULT 0.00 COMMENT '总分',
  `max_score` decimal(10,2) DEFAULT 0.00 COMMENT '满分',
  `created_at` int(11) DEFAULT NULL COMMENT '创建时间',
  `updated_at` int(11) DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_homework` (`homework_id`),
  KEY `idx_student` (`student_id`),
  KEY `idx_class` (`class_id`),
  KEY `idx_submit_status` (`homework_id`,`submit_status`),
  KEY `idx_correction_status` (`homework_id`,`correction_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='作业提交表';

-- 创建 homework_correction_progress 表
CREATE TABLE IF NOT EXISTS `rf_addon_tutor_homework_correction_progress` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `submission_id` int(11) NOT NULL COMMENT '提交ID',
  `homework_id` int(11) NOT NULL COMMENT '作业ID',
  `student_id` int(11) NOT NULL COMMENT '学生ID',
  `question_num` int(11) NOT NULL COMMENT '题号',
  `question_type` varchar(20) DEFAULT '' COMMENT '题型',
  `student_answer` text COMMENT '学生答案',
  `correct_answer` text COMMENT '参考答案',
  `is_correct` tinyint(1) DEFAULT NULL COMMENT '是否正确',
  `score` decimal(5,2) DEFAULT 0.00 COMMENT '得分',
  `correction_status` tinyint(1) DEFAULT 0 COMMENT '批改状态: 0=待批改 1=批改中 2=已完成',
  `correction_comment` text COMMENT '批改评语',
  `created_at` int(11) DEFAULT NULL COMMENT '创建时间',
  `updated_at` int(11) DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_submission` (`submission_id`),
  KEY `idx_homework_student` (`homework_id`,`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='作业批改进度表';

-- 创建 homework_score 汇总表
CREATE TABLE IF NOT EXISTS `rf_addon_tutor_homework_score` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `homework_id` int(11) NOT NULL COMMENT '作业ID',
  `class_id` int(11) NOT NULL COMMENT '班级ID',
  `subject_id` int(11) NOT NULL COMMENT '科目ID',
  `total_students` int(11) DEFAULT 0 COMMENT '应交人数',
  `submitted_count` int(11) DEFAULT 0 COMMENT '已交人数',
  `corrected_count` int(11) DEFAULT 0 COMMENT '已批人数',
  `avg_score` decimal(10,2) DEFAULT 0.00 COMMENT '平均分',
  `max_score` decimal(10,2) DEFAULT 0.00 COMMENT '最高分',
  `min_score` decimal(10,2) DEFAULT 0.00 COMMENT '最低分',
  `median_score` decimal(10,2) DEFAULT 0.00 COMMENT '中位数',
  `score_distribution` text COMMENT '分数分布 JSON',
  `created_at` int(11) DEFAULT NULL COMMENT '创建时间',
  `updated_at` int(11) DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_homework` (`homework_id`),
  KEY `idx_class` (`class_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='作业成绩汇总表';
