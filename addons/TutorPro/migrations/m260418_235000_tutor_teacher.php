<?php

use yii\db\Migration;

/**
 * Class m260418_235000_tutor_teacher
 */
class m260418_235000_tutor_teacher extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableOptions = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="老师表"';
        
        $this->createTable('{{%addon_tutor_teacher}}', [
            'id' => $this->primaryKey(),
            'name' => $this->string(50)->notNull()->comment('姓名'),
            'gender' => $this->tinyInteger(1)->defaultValue(1)->comment('性别 1男2女'),
            'phone' => $this->string(20)->null()->comment('手机'),
            'subject' => $this->string(20)->notNull()->comment('科目'),
            'title' => $this->string(50)->null()->comment('职称/职位'),
            'status' => $this->tinyInteger(1)->defaultValue(1)->comment('状态 1启用0禁用'),
            'created_at' => $this->integer()->comment('创建时间'),
            'updated_at' => $this->integer()->comment('更新时间'),
        ], $tableOptions);

        // 插入一些示例老师
        $this->batchInsert('{{%addon_tutor_teacher}}', ['name', 'gender', 'subject', 'status', 'created_at'], [
            ['张老师', 1, 'math', 1, time()],
            ['李老师', 2, 'chinese', 1, time()],
            ['王老师', 1, 'english', 1, time()],
        ]);

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->delete('{{%addon_tutor_teacher}}');
        $this->dropTable('{{%addon_tutor_teacher}}');
        
        return true;
    }
}
