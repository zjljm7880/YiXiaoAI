-- TutorPro 插件配置初始化SQL
-- 请在数据库中执行此脚本

-- 创建配置表（如果不存在）
CREATE TABLE IF NOT EXISTS `rf_addon_tutor_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `key` varchar(100) NOT NULL,
  `value` text,
  `type` varchar(20) DEFAULT 'string',
  `description` varchar(255) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `updated_at` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `key` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='TutorPro插件配置';

-- 插入初始配置
INSERT INTO `rf_addon_tutor_config` (`key`, `value`, `type`, `description`, `created_at`, `updated_at`) VALUES
('access_key_id', 'LTAI5tLp2v4kRX3qDuMCwKCa', 'string', '阿里云AccessKey ID', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('access_key_secret', 'DbzT8!UyIdNvX?1ev2PlmT%KiWv0(RMq', 'string', '阿里云AccessKey Secret', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('workspace_id', 'llm-qt990r3whgg134g1', 'string', '百炼业务空间ID', UNIX_TIMESTAMP(), UNIX_TIMESTAMP())
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `updated_at` = UNIX_TIMESTAMP();
