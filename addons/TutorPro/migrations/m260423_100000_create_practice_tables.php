<?php

use yii\db\Migration;

/**
 * Class m260423_100000_create_practice_tables
 */
class m260423_100000_create_practice_tables extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        // ==========================================
        // 1. 练习题表
        // ==========================================
        if (!$this->db->getTableSchema('{{%addon_tutor_practice}}')) {
            $this->createTable('{{%addon_tutor_practice}}', [
                'id' => $this->primaryKey()->comment('ID'),
                'mistake_id' => $this->integer()->notNull()->comment('关联错题ID'),
                'task_id' => $this->integer()->comment('关联任务ID'),
                'teacher_id' => $this->integer()->notNull()->comment('老师ID'),
                'student_id' => $this->integer()->notNull()->comment('学生ID'),
                'subject' => $this->string(20)->notNull()->comment('科目'),
                'question_type' => $this->string(50)->comment('题目类型'),
                'original_question' => $this->text()->comment('原错题内容'),
                'questions' => $this->text()->comment('生成的练习题(JSON)'),
                'question_count' => $this->tinyInteger()->defaultValue(3)->comment('生成题数'),
                'target_score' => $this->tinyInteger()->defaultValue(80)->comment('目标正确率(%)'),
                'status' => $this->tinyInteger()->defaultValue(0)->comment('状态:0待完成,1已完成,2已批改'),
                'push_status' => $this->tinyInteger()->defaultValue(0)->comment('推送状态:0未推送,1已推送'),
                'push_at' => $this->integer()->comment('推送时间'),
                ' deadline' => $this->integer()->comment('截止时间'),
                'created_at' => $this->integer()->comment('创建时间'),
                'updated_at' => $this->integer()->comment('更新时间'),
            ], "COMMENT = '练习题表' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $this->createIndex('idx_practice_mistake', '{{%addon_tutor_practice}}', 'mistake_id');
            $this->createIndex('idx_practice_student', '{{%addon_tutor_practice}}', 'student_id');
            $this->createIndex('idx_practice_status', '{{%addon_tutor_practice}}', 'status');
        }

        // ==========================================
        // 2. 练习记录表
        // ==========================================
        if (!$this->db->getTableSchema('{{%addon_tutor_practice_record}}')) {
            $this->createTable('{{%addon_tutor_practice_record}}', [
                'id' => $this->primaryKey()->comment('ID'),
                'practice_id' => $this->integer()->notNull()->comment('练习ID'),
                'student_id' => $this->integer()->notNull()->comment('学生ID'),
                'submit_image' => $this->string(500)->comment('提交图片'),
                'submit_at' => $this->integer()->comment('提交时间'),
                'task_id' => $this->integer()->comment('批改任务ID'),
                'total_questions' => $this->smallInteger()->defaultValue(0)->comment('总题数'),
                'correct_count' => $this->smallInteger()->defaultValue(0)->comment('正确数'),
                'wrong_count' => $this->smallInteger()->defaultValue(0)->comment('错误数'),
                'score' => $this->smallInteger()->defaultValue(0)->comment('得分'),
                'accuracy' => $this->smallInteger()->defaultValue(0)->comment('正确率(%)'),
                'mastered' => $this->tinyInteger()->defaultValue(0)->comment('是否掌握:0未,1已'),
                'details' => $this->text()->comment('批改详情(JSON)'),
                'status' => $this->tinyInteger()->defaultValue(0)->comment('状态:0待批改,1批改中,2已完成'),
                'created_at' => $this->integer()->comment('创建时间'),
                'updated_at' => $this->integer()->comment('更新时间'),
            ], "COMMENT = '练习记录表' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $this->createIndex('idx_record_practice', '{{%addon_tutor_practice_record}}', 'practice_id');
            $this->createIndex('idx_record_student', '{{%addon_tutor_practice_record}}', 'student_id');
        }

        // ==========================================
        // 3. 学习报告表
        // ==========================================
        if (!$this->db->getTableSchema('{{%addon_tutor_report}}')) {
            $this->createTable('{{%addon_tutor_report}}', [
                'id' => $this->primaryKey()->comment('ID'),
                'report_no' => $this->string(32)->unique()->comment('报告编号'),
                'student_id' => $this->integer()->notNull()->comment('学生ID'),
                'student_name' => $this->string(50)->comment('学生姓名'),
                'teacher_id' => $this->integer()->comment('老师ID'),
                'parent_phone' => $this->string(20)->comment('家长手机'),
                'report_type' => $this->tinyInteger()->defaultValue(1)->comment('报告类型:1练习报告,2阶段报告'),
                'period_start' => $this->integer()->comment('统计周期开始'),
                'period_end' => $this->integer()->comment('统计周期结束'),
                'total_mistakes' => $this->smallInteger()->defaultValue(0)->comment('总错题数'),
                'total_practices' => $this->smallInteger()->defaultValue(0)->comment('总练习次数'),
                'total_correct' => $this->smallInteger()->defaultValue(0)->comment('总正确数'),
                'total_questions' => $this->smallInteger()->defaultValue(0)->comment('总题数'),
                'accuracy' => $this->smallInteger()->defaultValue(0)->comment('整体正确率(%)'),
                'mastered_count' => $this->smallInteger()->defaultValue(0)->comment('已掌握数'),
                'unmastered_count' => $this->smallInteger()->defaultValue(0)->comment('未掌握数'),
                'weak_subjects' => $this->text()->comment('薄弱科目(JSON)'),
                'improvement' => $this->text()->comment('进步情况(JSON)'),
                'suggestions' => $this->text()->comment('学习建议'),
                'mastery_summary' => $this->text()->comment('掌握情况总结'),
                'pdf_url' => $this->string(500)->comment('PDF报告URL'),
                'send_status' => $this->tinyInteger()->defaultValue(0)->comment('发送状态:0未发,1已发家长,2已发老师'),
                'send_at' => $this->integer()->comment('发送时间'),
                'read_status' => $this->tinyInteger()->defaultValue(0)->comment('阅读状态:0未读,1已读'),
                'read_at' => $this->integer()->comment('阅读时间'),
                'created_at' => $this->integer()->comment('创建时间'),
                'updated_at' => $this->integer()->comment('更新时间'),
            ], "COMMENT = '学习报告表' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $this->createIndex('idx_report_student', '{{%addon_tutor_report}}', 'student_id');
            $this->createIndex('idx_report_no', '{{%addon_tutor_report}}', 'report_no');
            $this->createIndex('idx_report_created', '{{%addon_tutor_report}}', 'created_at');
        }

        // ==========================================
        // 4. 修改错题表，添加字段
        // ==========================================
        $mistakeSchema = $this->db->getTableSchema('{{%addon_tutor_mistake}}');
        if ($mistakeSchema) {
            if (!$mistakeSchema->getColumn('practice_count')) {
                $this->addColumn('{{%addon_tutor_mistake}}', 'practice_count', $this->smallInteger()->defaultValue(0)->comment('练习次数')->after('mastered'));
            }
            if (!$mistakeSchema->getColumn('mastery_level')) {
                $this->addColumn('{{%addon_tutor_mistake}}', 'mastery_level', $this->tinyInteger()->defaultValue(0)->comment('掌握等级')->after('practice_count'));
            }
            if (!$mistakeSchema->getColumn('last_practice_at')) {
                $this->addColumn('{{%addon_tutor_mistake}}', 'last_practice_at', $this->integer()->comment('最后练习时间')->after('mastery_level'));
            }
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $schema = $this->db->getTableSchema('{{%addon_tutor_mistake}}');
        if ($schema) {
            if ($schema->getColumn('last_practice_at')) $this->dropColumn('{{%addon_tutor_mistake}}', 'last_practice_at');
            if ($schema->getColumn('mastery_level')) $this->dropColumn('{{%addon_tutor_mistake}}', 'mastery_level');
            if ($schema->getColumn('practice_count')) $this->dropColumn('{{%addon_tutor_mistake}}', 'practice_count');
        }

        if ($this->db->getTableSchema('{{%addon_tutor_report}}')) {
            $this->dropTable('{{%addon_tutor_report}}');
        }
        if ($this->db->getTableSchema('{{%addon_tutor_practice_record}}')) {
            $this->dropTable('{{%addon_tutor_practice_record}}');
        }
        if ($this->db->getTableSchema('{{%addon_tutor_practice}}')) {
            $this->dropTable('{{%addon_tutor_practice}}');
        }

        return true;
    }
}
