<?php

use yii\db\Migration;

class m260423_120000_create_parent_table extends Migration
{
    public function safeUp()
    {
        // 家长表
        if (!$this->db->getTableSchema('{{%addon_tutor_parent}}')) {
            $this->createTable('{{%addon_tutor_parent}}', [
                'id' => $this->primaryKey(),
                'member_id' => $this->integer()->notNull()->comment('会员ID'),
                'realname' => $this->string(50)->defaultValue('')->comment('真实姓名'),
                'phone' => $this->string(20)->defaultValue('')->comment('手机号'),
                'children' => $this->text()->comment('孩子ID列表(JSON)'),
                'status' => $this->tinyInteger(1)->defaultValue(1)->comment('状态'),
                'created_at' => $this->integer()->notNull()->comment('创建时间'),
                'updated_at' => $this->integer()->notNull()->comment('更新时间'),
            ]);
            $this->createIndex('idx_member_id', '{{%addon_tutor_parent}}', 'member_id');
        }

        // 学生表添加绑定码
        $studentSchema = $this->db->getTableSchema('{{%addon_tutor_student}}');
        if ($studentSchema && !$studentSchema->getColumn('bind_code')) {
            $this->addColumn('{{%addon_tutor_student}}', 'bind_code', $this->string(20)->defaultValue('')->after('student_no'));
        }
    }

    public function safeDown()
    {
        $studentSchema = $this->db->getTableSchema('{{%addon_tutor_student}}');
        if ($studentSchema && $studentSchema->getColumn('bind_code')) {
            $this->dropColumn('{{%addon_tutor_student}}', 'bind_code');
        }
        if ($this->db->getTableSchema('{{%addon_tutor_parent}}')) {
            $this->dropTable('{{%addon_tutor_parent}}');
        }
    }
}
