<?php

use yii\db\Migration;

/**
 * 更新教师表：支持多科目、关联用户账号
 */
class m260419_080000_update_teacher extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableName = '{{%addon_tutor_teacher}}';
        
        // 添加字段
        $columns = [
            'user_id' => $this->integer()->null()->comment('关联用户ID'),
            'is_head_teacher' => $this->tinyInteger(1)->defaultValue(0)->comment('是否可担任班主任 1是0否'),
            'subjects' => $this->string(255)->null()->comment('可教科目，多个用逗号分隔'),
        ];
        
        foreach ($columns as $name => $definition) {
            $schema = Yii::$app->db->schema->getTableSchema($tableName);
            if (!isset($schema->columns[$name])) {
                $this->addColumn($tableName, $name, $definition);
            }
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropColumn('{{%addon_tutor_teacher}}', 'user_id');
        $this->dropColumn('{{%addon_tutor_teacher}}', 'is_head_teacher');
        $this->dropColumn('{{%addon_tutor_teacher}}', 'subjects');
        
        return true;
    }
}
