<?php

use yii\db\Migration;

/**
 * 教师辅助系统插件数据库迁移
 */
class m2110251055 extends Migration
{
    /**
     * 表前缀
     */
    protected $tablePrefix = '{{%addon_tutor_}}';
    
    /**
     * 表选项
     */
    protected $tableOptions = "COMMENT '教师辅助系统插件数据库' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        // 题目表
        $this->createTable($this->tablePrefix . 'question', [
            'id' => $this->primaryKey()->unsigned(),
            'subject' => $this->string(20)->notNull()->comment('科目'),
            'grade_level' => $this->tinyInteger()->unsigned()->notNull()->comment('年级'),
            'chapter' => $this->string(100)->null()->comment('章节'),
            'knowledge_point_id' => $this->integer()->unsigned()->null()->comment('知识点ID'),
            'difficulty' => $this->tinyInteger()->unsigned()->defaultValue(3)->comment('难度1-5'),
            'question_text' => $this->text()->notNull()->comment('题目'),
            'answer' => $this->text()->notNull()->comment('答案'),
            'solution' => $this->text()->null()->comment('解析'),
            'source' => $this->string(100)->null()->comment('来源'),
            'created_at' => $this->integer()->unsigned()->defaultValue(0),
            'updated_at' => $this->integer()->unsigned()->defaultValue(0),
        ], $this->tableOptions);

        $this->createIndex('idx_subject_grade', $this->tablePrefix . 'question', ['subject', 'grade_level']);


        // 学生作答记录表
        $this->createTable($this->tablePrefix . 'answer', [
            'id' => $this->primaryKey()->unsigned(),
            'user_id' => $this->integer()->unsigned()->notNull()->comment('用户ID'),
            'question_id' => $this->integer()->unsigned()->notNull()->comment('题目ID'),
            'image_url' => $this->string(500)->null()->comment('作答图片'),
            'answer_text' => $this->text()->null()->comment('答案文本'),
            'is_correct' => $this->tinyInteger()->unsigned()->defaultValue(0)->comment('是否正确'),
            'confidence' => $this->decimal(5, 4)->null()->comment('置信度'),
            'batch_id' => $this->string(50)->null()->comment('批次ID'),
            'submitted_at' => $this->integer()->unsigned()->defaultValue(0)->comment('提交时间'),
            'created_at' => $this->integer()->unsigned()->defaultValue(0),
        ], $this->tableOptions);

        $this->createIndex('idx_user_time', $this->tablePrefix . 'answer', ['user_id', 'submitted_at']);


        // 错题记录表
        $this->createTable($this->tablePrefix . 'mistake', [
            'id' => $this->primaryKey()->unsigned(),
            'user_id' => $this->integer()->unsigned()->notNull()->comment('用户ID'),
            'question_id' => $this->integer()->unsigned()->notNull()->comment('题目ID'),
            'answer_id' => $this->integer()->unsigned()->notNull()->comment('作答ID'),
            'mistake_type' => $this->string(50)->null()->comment('错误类型'),
            'is_mastered' => $this->tinyInteger()->unsigned()->defaultValue(0)->comment('是否掌握'),
            'review_count' => $this->integer()->unsigned()->defaultValue(0)->comment('复习次数'),
            'last_review_at' => $this->integer()->unsigned()->defaultValue(0)->comment('最后复习时间'),
            'next_review_at' => $this->integer()->unsigned()->defaultValue(0)->comment('下次复习时间'),
            'created_at' => $this->integer()->unsigned()->defaultValue(0),
        ], $this->tableOptions);

        $this->createIndex('idx_user_mastered', $this->tablePrefix . 'mistake', ['user_id', 'is_mastered', 'next_review_at']);


        // 知识点表
        $this->createTable($this->tablePrefix . 'knowledge', [
            'id' => $this->primaryKey()->unsigned(),
            'subject' => $this->string(20)->notNull()->comment('科目'),
            'name' => $this->string(100)->notNull()->comment('知识点名称'),
            'parent_id' => $this->integer()->unsigned()->defaultValue(0)->comment('父级ID'),
            'level' => $this->tinyInteger()->unsigned()->defaultValue(1)->comment('层级'),
            'created_at' => $this->integer()->unsigned()->defaultValue(0),
        ], $this->tableOptions);


        // 学习报告表
        $this->createTable($this->tablePrefix . 'report', [
            'id' => $this->primaryKey()->unsigned(),
            'user_id' => $this->integer()->unsigned()->notNull()->comment('用户ID'),
            'type' => $this->string(20)->notNull()->defaultValue('daily')->comment('报告类型'),
            'report_date' => $this->date()->notNull()->comment('报告日期'),
            'total_questions' => $this->integer()->unsigned()->defaultValue(0)->comment('总题数'),
            'correct_count' => $this->integer()->unsigned()->defaultValue(0)->comment('正确数'),
            'accuracy_rate' => $this->decimal(5, 2)->defaultValue(0)->comment('正确率'),
            'summary_data' => $this->text()->null()->comment('汇总数据'),
            'created_at' => $this->integer()->unsigned()->defaultValue(0),
        ], $this->tableOptions);

        $this->createIndex('uk_user_type_date', $this->tablePrefix . 'report', ['user_id', 'type', 'report_date'], true);


        // 任务记录表（用于存储批改任务）
        $this->createTable($this->tablePrefix . 'task', [
            'id' => $this->primaryKey()->unsigned(),
            'task_id' => $this->string(50)->notNull()->comment('任务ID'),
            'user_id' => $this->integer()->unsigned()->notNull()->comment('用户ID'),
            'batch_id' => $this->string(50)->null()->comment('批次ID'),
            'images' => $this->text()->null()->comment('图片列表'),
            'results' => $this->text()->null()->comment('批改结果'),
            'status' => $this->string(20)->defaultValue('pending')->comment('状态'),
            'error_message' => $this->text()->null()->comment('错误信息'),
            'created_at' => $this->integer()->unsigned()->defaultValue(0),
            'updated_at' => $this->integer()->unsigned()->defaultValue(0),
        ], $this->tableOptions);

        $this->createIndex('idx_task_id', $this->tablePrefix . 'task', ['task_id']);
        $this->createIndex('idx_user_status', $this->tablePrefix . 'task', ['user_id', 'status']);
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable($this->tablePrefix . 'task');
        $this->dropTable($this->tablePrefix . 'report');
        $this->dropTable($this->tablePrefix . 'knowledge');
        $this->dropTable($this->tablePrefix . 'mistake');
        $this->dropTable($this->tablePrefix . 'answer');
        $this->dropTable($this->tablePrefix . 'question');
    }
}
