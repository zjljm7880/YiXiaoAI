<?php

use yii\db\Migration;

/**
 * Class m260422_000002_add_score_to_tutor_task
 */
class m260422_000002_add_score_to_tutor_task extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableName = '{{%addon_tutor_task}}';
        if (!$this->db->getTableSchema($tableName)->getColumn('total_score')) {
            $this->addColumn($tableName, 'total_score', $this->integer()->defaultValue(0)->comment('总分'));
        }
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $tableName = '{{%addon_tutor_task}}';
        if ($this->db->getTableSchema($tableName)->getColumn('total_score')) {
            $this->dropColumn($tableName, 'total_score');
        }
    }
}
