<?php

use yii\db\Migration;

/**
 * Class m260418_235500_add_teacher_id
 */
class m260418_235500_add_teacher_id extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        // 检查字段是否已存在
        $tableName = '{{%addon_tutor_class}}';
        $schema = Yii::$app->db->schema->getTableSchema($tableName);
        
        if (!isset($schema->columns['teacher_id'])) {
            $this->addColumn($tableName, 'teacher_id', $this->integer()->null()->comment('班主任ID')->after('subject'));
            $this->addCommentOnColumn($tableName, 'teacher_id', '班主任ID');
        }
        
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropColumn('{{%addon_tutor_class}}', 'teacher_id');
        
        return true;
    }
}
