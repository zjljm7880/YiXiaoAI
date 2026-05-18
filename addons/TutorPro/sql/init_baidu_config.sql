-- 百度批改服务配置初始化
-- 执行此SQL添加百度API配置

-- 检查表是否存在
-- 如果不存在，创建配置表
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

-- 插入百度API配置（请替换为您的实际配置）
INSERT INTO `rf_addon_tutor_config` (`key`, `value`, `type`, `description`, `created_at`, `updated_at`) VALUES
('baidu_app_id', '7649374', 'string', '百度AI应用AppID', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('baidu_api_key', 'f8QLVzfvDK5qQKM4cFr29r1R', 'string', '百度API Key', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
('baidu_secret_key', 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi', 'string', '百度Secret Key', UNIX_TIMESTAMP(), UNIX_TIMESTAMP())
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `updated_at` = UNIX_TIMESTAMP();

-- 验证插入结果
SELECT * FROM `rf_addon_tutor_config` WHERE `key` LIKE 'baidu%';
