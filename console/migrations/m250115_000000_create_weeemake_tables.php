<?php

use yii\db\Migration;

/**
 * 创建 Weeemake 传感器优化系统相关表
 * 
 * 本迁移创建三个表：
 * 1. weeemake_credential - 存储用户的 TinyWebDB 访问凭证
 * 2. weeemake_sensor_config - 存储用户的传感器配置
 * 3. weeemake_cache - 存储传感器数据缓存
 */
class m250115_000000_create_weeemake_tables extends Migration
{
    public function up()
    {
        /* 取消外键约束 */
        $this->execute('SET foreign_key_checks = 0');

        /* 创建 weeemake_credential 表 - 用户 TinyWebDB 凭证 */
        $this->createTable('{{%weeemake_credential}}', [
            'id' => "int(11) NOT NULL AUTO_INCREMENT",
            'member_id' => "int(11) NOT NULL COMMENT '用户ID'",
            'tinywebdb_user' => "varchar(100) NOT NULL DEFAULT '' COMMENT 'TinyWebDB用户名'",
            'tinywebdb_secret' => "varchar(255) NOT NULL DEFAULT '' COMMENT 'TinyWebDB密钥（加密存储）'",
            'status' => "tinyint(4) NULL DEFAULT '1' COMMENT '状态：1启用，0禁用'",
            'created_at' => "int(10) unsigned NULL DEFAULT '0' COMMENT '创建时间'",
            'updated_at' => "int(10) unsigned NULL DEFAULT '0' COMMENT '修改时间'",
            'PRIMARY KEY (`id`)',
            'UNIQUE KEY `idx_member_id` (`member_id`)',
            'KEY `idx_status` (`status`)'
        ], "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Weeemake TinyWebDB凭证表'");

        /* 创建 weeemake_sensor_config 表 - 用户传感器配置 */
        $this->createTable('{{%weeemake_sensor_config}}', [
            'id' => "int(11) NOT NULL AUTO_INCREMENT",
            'member_id' => "int(11) NOT NULL COMMENT '用户ID'",
            'tag' => "varchar(100) NOT NULL DEFAULT '' COMMENT '传感器标签'",
            'display_name' => "varchar(100) NOT NULL DEFAULT '' COMMENT '显示名称'",
            'sensor_type' => "varchar(50) NOT NULL DEFAULT '' COMMENT '传感器类型'",
            'sort_order' => "int(11) NULL DEFAULT '0' COMMENT '排序顺序'",
            'status' => "tinyint(4) NULL DEFAULT '1' COMMENT '状态：1启用，0禁用'",
            'created_at' => "int(10) unsigned NULL DEFAULT '0' COMMENT '创建时间'",
            'updated_at' => "int(10) unsigned NULL DEFAULT '0' COMMENT '修改时间'",
            'PRIMARY KEY (`id`)',
            'UNIQUE KEY `idx_member_tag` (`member_id`, `tag`)',
            'KEY `idx_member_sort` (`member_id`, `sort_order`)'
        ], "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Weeemake传感器配置表'");

        /* 创建 weeemake_cache 表 - 传感器数据缓存 */
        $this->createTable('{{%weeemake_cache}}', [
            'id' => "int(11) NOT NULL AUTO_INCREMENT",
            'member_id' => "int(11) NOT NULL COMMENT '用户ID'",
            'tag' => "varchar(100) NOT NULL DEFAULT '' COMMENT '传感器标签'",
            'value' => "text NULL COMMENT '缓存的数据值'",
            'cached_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '缓存时间'",
            'expires_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '过期时间'",
            'PRIMARY KEY (`id`)',
            'UNIQUE KEY `idx_member_tag` (`member_id`, `tag`)',
            'KEY `idx_expires` (`expires_at`)'
        ], "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Weeemake数据缓存表'");

        /* 为现有用户创建默认配置 */
        // 注意：这里假设系统中已有用户，为他们创建默认的 TinyWebDB 凭证和传感器配置
        // 如果系统中有共享的 TinyWebDB 账户，可以在这里为所有用户创建默认凭证
        
        // 示例：为 ID 为 1 的用户创建默认配置（根据实际情况调整）
        // 注意：实际部署时需要根据现有系统的共享账户信息来设置默认值
        $this->insert('{{%weeemake_credential}}', [
            'member_id' => 1,
            'tinywebdb_user' => 'default_user',  // 需要替换为实际的共享账户用户名
            'tinywebdb_secret' => 'default_secret',  // 需要替换为实际的共享账户密钥（加密后）
            'status' => 1,
            'created_at' => time(),
            'updated_at' => time(),
        ]);

        // 为默认用户创建常用传感器配置
        $defaultSensors = [
            ['tag' => 'temperature', 'display_name' => '温度传感器', 'sensor_type' => 'temperature', 'sort_order' => 1],
            ['tag' => 'humidity', 'display_name' => '湿度传感器', 'sensor_type' => 'humidity', 'sort_order' => 2],
            ['tag' => 'light', 'display_name' => '光照传感器', 'sensor_type' => 'light', 'sort_order' => 3],
            ['tag' => 'motion', 'display_name' => '运动传感器', 'sensor_type' => 'motion', 'sort_order' => 4],
            ['tag' => 'relay1', 'display_name' => '继电器1', 'sensor_type' => 'relay', 'sort_order' => 5],
            ['tag' => 'relay2', 'display_name' => '继电器2', 'sensor_type' => 'relay', 'sort_order' => 6],
        ];

        foreach ($defaultSensors as $sensor) {
            $this->insert('{{%weeemake_sensor_config}}', [
                'member_id' => 1,
                'tag' => $sensor['tag'],
                'display_name' => $sensor['display_name'],
                'sensor_type' => $sensor['sensor_type'],
                'sort_order' => $sensor['sort_order'],
                'status' => 1,
                'created_at' => time(),
                'updated_at' => time(),
            ]);
        }

        /* 设置外键约束 */
        $this->execute('SET foreign_key_checks = 1;');
    }

    public function down()
    {
        $this->execute('SET foreign_key_checks = 0');
        
        /* 删除表 */
        $this->dropTable('{{%weeemake_cache}}');
        $this->dropTable('{{%weeemake_sensor_config}}');
        $this->dropTable('{{%weeemake_credential}}');
        
        $this->execute('SET foreign_key_checks = 1;');
    }
}
