<?php

use yii\db\Migration;

/**
 * 班级科目教师关联表
 */
class m260419_080200_create_class_teacher extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableOptions = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="班级科目教师关联表"';
        
        $this->createTable('{{%addon_tutor_class_teacher}}', [
            'id' => $this->primaryKey(),
            'class_id' => $this->integer()->notNull()->comment('班级ID'),
            'teacher_id' => $this->integer()->notNull()->comment('教师ID'),
            'subject_id' => $this->integer()->notNull()->comment('科目ID'),
            'is_class_teacher' => $this->tinyInteger(1)->defaultValue(0)->comment('是否班主任 1是0否'),
            'created_at' => $this->integer()->comment('创建时间'),
        ], $tableOptions);

        // 添加索引
        $this->createIndex('idx_class_subject', '{{%addon_tutor_class_teacher}}', ['class_id', 'subject_id'], true);
        $this->createIndex('idx_teacher', '{{%addon_tutor_class_teacher}}', ['teacher_id']);

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable('{{%addon_tutor_class_teacher}}');
        
        return true;
    }
}
