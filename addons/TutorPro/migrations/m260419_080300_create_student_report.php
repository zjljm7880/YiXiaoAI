<?php

use yii\db\Migration;

/**
 * 学生分析报告表
 */
class m260419_080300_create_student_report extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableOptions = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="学生分析报告表"';
        
        $this->createTable('{{%addon_tutor_student_report}}', [
            'id' => $this->primaryKey(),
            'student_id' => $this->integer()->notNull()->comment('学生ID'),
            'class_id' => $this->integer()->notNull()->comment('班级ID'),
            'subject_id' => $this->integer()->notNull()->comment('科目ID'),
            'teacher_id' => $this->integer()->notNull()->comment('分析教师ID'),
            'period' => $this->string(20)->notNull()->comment('统计周期 week/month/term'),
            'total_tasks' => $this->integer()->defaultValue(0)->comment('完成作业数'),
            'correct_rate' => $this->decimal(5,2)->defaultValue(0)->comment('正确率%'),
            'weak_points' => $this->text()->comment('薄弱知识点 JSON'),
            'strong_points' => $this->text()->comment('擅长知识点 JSON'),
            'suggestions' => $this->text()->comment('学习建议'),
            'ai_analysis' => $this->text()->comment('AI分析详情'),
            'report_date' => $this->date()->comment('报告日期'),
            'created_at' => $this->integer()->comment('创建时间'),
        ], $tableOptions);

        // 添加索引
        $this->createIndex('idx_student_date', '{{%addon_tutor_student_report}}', ['student_id', 'report_date']);

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable('{{%addon_tutor_student_report}}');
        
        return true;
    }
}
