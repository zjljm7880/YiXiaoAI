<?php

use yii\db\Migration;

class m260416_120000_tutor_pro_install extends Migration
{
    public function up()
    {
        $this->execute('SET foreign_key_checks = 0');
        
        /* 创建题目表 */
        $this->createTable('{{%addon_tutor_question}}', [
            'id' => "int(11) NOT NULL AUTO_INCREMENT COMMENT '主键'",
            'subject' => "varchar(20) NOT NULL COMMENT '科目'",
            'grade_level' => "tinyint(3) unsigned DEFAULT '0' COMMENT '年级'",
            'question_text' => "text NOT NULL COMMENT '题目'",
            'answer' => "text NOT NULL COMMENT '答案'",
            'solution' => "text NULL COMMENT '解析'",
            'source' => "varchar(100) NULL COMMENT '来源'",
            'created_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间'",
            'updated_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间'",
            'PRIMARY KEY (`id`)'
        ], "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='TutorPro题目表'");
        
        /* 创建作答记录表 */
        $this->createTable('{{%addon_tutor_answer}}', [
            'id' => "int(11) NOT NULL AUTO_INCREMENT COMMENT '主键'",
            'user_id' => "int(10) unsigned NOT NULL COMMENT '用户ID'",
            'question_id' => "int(10) unsigned NOT NULL COMMENT '题目ID'",
            'answer_text' => "text NULL COMMENT '答案文本'",
            'is_correct' => "tinyint(1) unsigned DEFAULT '0' COMMENT '是否正确'",
            'confidence' => "decimal(5,4) NULL COMMENT '置信度'",
            'batch_id' => "varchar(50) NULL COMMENT '批次ID'",
            'submitted_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '提交时间'",
            'created_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间'",
            'PRIMARY KEY (`id`)'
        ], "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='TutorPro作答记录表'");
        
        /* 创建错题记录表 */
        $this->createTable('{{%addon_tutor_mistake}}', [
            'id' => "int(11) NOT NULL AUTO_INCREMENT COMMENT '主键'",
            'user_id' => "int(10) unsigned NOT NULL COMMENT '用户ID'",
            'question_id' => "int(10) unsigned NOT NULL COMMENT '题目ID'",
            'mistake_type' => "varchar(50) NULL COMMENT '错误类型'",
            'is_mastered' => "tinyint(1) unsigned DEFAULT '0' COMMENT '是否掌握'",
            'review_count' => "int(10) unsigned DEFAULT '0' COMMENT '复习次数'",
            'last_review_at' => "int(10) unsigned DEFAULT '0' COMMENT '最后复习时间'",
            'next_review_at' => "int(10) unsigned DEFAULT '0' COMMENT '下次复习时间'",
            'created_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间'",
            'PRIMARY KEY (`id`)'
        ], "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='TutorPro错题记录表'");
        
        /* 创建知识点表 */
        $this->createTable('{{%addon_tutor_knowledge}}', [
            'id' => "int(11) NOT NULL AUTO_INCREMENT COMMENT '主键'",
            'subject' => "varchar(20) NOT NULL COMMENT '科目'",
            'name' => "varchar(100) NOT NULL COMMENT '知识点名称'",
            'parent_id' => "int(10) unsigned DEFAULT '0' COMMENT '父级ID'",
            'level' => "tinyint(2) unsigned DEFAULT '1' COMMENT '层级'",
            'created_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间'",
            'PRIMARY KEY (`id`)'
        ], "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='TutorPro知识点表'");
        
        /* 创建学习报告表 */
        $this->createTable('{{%addon_tutor_report}}', [
            'id' => "int(11) NOT NULL AUTO_INCREMENT COMMENT '主键'",
            'user_id' => "int(10) unsigned NOT NULL COMMENT '用户ID'",
            'type' => "varchar(20) NOT NULL DEFAULT 'daily' COMMENT '报告类型'",
            'report_date' => "date NOT NULL COMMENT '报告日期'",
            'total_questions' => "int(10) unsigned DEFAULT '0' COMMENT '总题数'",
            'correct_count' => "int(10) unsigned DEFAULT '0' COMMENT '正确数'",
            'accuracy_rate' => "decimal(5,2) DEFAULT '0.00' COMMENT '正确率'",
            'summary_data' => "text NULL COMMENT '汇总数据'",
            'created_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间'",
            'PRIMARY KEY (`id`)'
        ], "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='TutorPro学习报告表'");
        
        /* 创建任务记录表 */
        $this->createTable('{{%addon_tutor_task}}', [
            'id' => "int(11) NOT NULL AUTO_INCREMENT COMMENT '主键'",
            'task_id' => "varchar(50) NOT NULL COMMENT '任务ID'",
            'user_id' => "int(10) unsigned NOT NULL COMMENT '用户ID'",
            'batch_id' => "varchar(50) NULL COMMENT '批次ID'",
            'images' => "text NULL COMMENT '图片列表'",
            'results' => "text NULL COMMENT '批改结果'",
            'status' => "varchar(20) NOT NULL DEFAULT 'pending' COMMENT '状态'",
            'error_message' => "text NULL COMMENT '错误信息'",
            'created_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间'",
            'updated_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间'",
            'PRIMARY KEY (`id`)'
        ], "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='TutorPro任务记录表'");
        
        /* 创建配置表 */
        $this->createTable('{{%addon_tutor_config}}', [
            'id' => "int(11) NOT NULL AUTO_INCREMENT COMMENT '主键'",
            'key' => "varchar(100) NOT NULL COMMENT '配置键'",
            'value' => "text NULL COMMENT '配置值'",
            'type' => "varchar(20) DEFAULT 'string' COMMENT '配置类型'",
            'description' => "varchar(255) NULL COMMENT '配置描述'",
            'created_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间'",
            'updated_at' => "int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间'",
            'PRIMARY KEY (`id`)',
            'UNIQUE KEY `key` (`key`)'
        ], "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='TutorPro插件配置'");
        
        /* 创建索引 */
        $this->createIndex('idx_subject_grade', '{{%addon_tutor_question}}', 'subject,grade_level');
        $this->createIndex('idx_user_time', '{{%addon_tutor_answer}}', 'user_id,submitted_at');
        $this->createIndex('idx_user_mastered', '{{%addon_tutor_mistake}}', 'user_id,is_mastered,next_review_at');
        $this->createIndex('uk_user_type_date', '{{%addon_tutor_report}}', 'user_id,type,report_date');
        $this->createIndex('idx_task_id', '{{%addon_tutor_task}}', 'task_id');
        $this->createIndex('idx_user_status', '{{%addon_tutor_task}}', 'user_id,status');
        
        $this->execute('SET foreign_key_checks = 1');
    }

    public function down()
    {
        $this->execute('SET foreign_key_checks = 0');
        $this->dropTable('{{%addon_tutor_task}}');
        $this->dropTable('{{%addon_tutor_report}}');
        $this->dropTable('{{%addon_tutor_knowledge}}');
        $this->dropTable('{{%addon_tutor_mistake}}');
        $this->dropTable('{{%addon_tutor_answer}}');
        $this->dropTable('{{%addon_tutor_question}}');
        $this->dropTable('{{%addon_tutor_config}}');
        $this->execute('SET foreign_key_checks = 1');
    }
}
