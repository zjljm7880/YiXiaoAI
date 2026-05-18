<?php

namespace addons\TutorPro\migrations;

use yii\db\Migration;

/**
 * Class UnInstaller
 */
class UnInstaller extends Migration
{
    /**
     * @var string
     */
    protected $tableName = '{{%tutor_}}';

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTables();
        
        return true;
    }

    /**
     * 删除表
     */
    protected function dropTables()
    {
        $tables = [
            'question',
            'student_answer',
            'mistake',
            'knowledge',
            'report',
        ];
        
        foreach ($tables as $table) {
            $fullTableName = $this->tableName . $table;
            if (\Yii::$app->db->getTableSchema($fullTableName)) {
                $this->dropTable($fullTableName);
            }
        }
    }
}
