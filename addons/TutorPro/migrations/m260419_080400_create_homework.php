<?php

use yii\db\Migration;

/**
 * 作业发送记录表
 */
class m260419_080400_create_homework extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableOptions = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="作业发送记录表"';
        
        $this->createTable('{{%addon_tutor_homework}}', [
            'id' => $this->primaryKey(),
            'student_id' => $this->integer()->notNull()->comment('学生ID'),
            'class_id' => $this->integer()->notNull()->comment('班级ID'),
            'subject_id' => $this->integer()->notNull()->comment('科目ID'),
            'teacher_id' => $this->integer()->notNull()->comment('发送教师ID'),
            'type' => $this->string(20)->notNull()->comment('类型: homework/mistake/exam/custom'),
            'title' => $this->string(200)->notNull()->comment('作业标题'),
            'content' => $this->text()->comment('作业内容 JSON'),
            'questions' => $this->text()->comment('题目列表 JSON'),
            'is_read' => $this->tinyInteger(1)->defaultValue(0)->comment('是否已读 1是0否'),
            'is_completed' => $this->tinyInteger(1)->defaultValue(0)->comment('是否完成 1是0否'),
            'completed_at' => $this->integer()->comment('完成时间'),
            'deadline' => $this->integer()->comment('截止时间'),
            'created_at' => $this->integer()->comment('创建时间'),
        ], $tableOptions);

        // 添加索引
        $this->createIndex('idx_student', '{{%addon_tutor_homework}}', ['student_id', 'is_read']);

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable('{{%addon_tutor_homework}}');
        
        return true;
    }
}
