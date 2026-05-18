-- 创建 rf_addon_tutor_parent 表（家长表）
CREATE TABLE IF NOT EXISTS `rf_addon_tutor_parent` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `member_id` int(11) NOT NULL COMMENT '会员ID',
    `realname` varchar(50) NOT NULL DEFAULT '' COMMENT '真实姓名',
    `phone` varchar(20) NOT NULL DEFAULT '' COMMENT '手机号',
    `children` text COMMENT '孩子ID列表(JSON)',
    `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态',
    `created_at` int(11) NOT NULL COMMENT '创建时间',
    `updated_at` int(11) NOT NULL COMMENT '更新时间',
    PRIMARY KEY (`id`),
    KEY `idx_member_id` (`member_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='tutor家长表';

-- 给学生表添加绑定码字段（如果不存在）
ALTER TABLE `rf_addon_tutor_student` 
ADD COLUMN IF NOT EXISTS `bind_code` varchar(20) NOT NULL DEFAULT '' COMMENT '绑定码' AFTER `student_no`;

-- 验证
SHOW TABLES LIKE 'rf_addon_tutor_parent';
