<?php

use yii\db\Migration;

/**
 * 添加 raw_paddle_vl 字段和修正融合数据保存
 */
class m260428_000002_add_paddle_vl_field extends Migration
{
    public function safeUp()
    {
        $tableName = '{{%addon_tutor_task}}';
        
        // 添加 raw_paddle_vl 字段
        if (!$this->db->getTableSchema($tableName)->getColumn('raw_paddle_vl')) {
            $this->addColumn($tableName, 'raw_paddle_vl', 'LONGTEXT COMMENT "PaddleVL文档解析原始数据" AFTER raw_handwriting');
            echo "已添加字段: raw_paddle_vl\n";
        } else {
            echo "字段 raw_paddle_vl 已存在\n";
        }
        
        return true;
    }

    public function safeDown()
    {
        $tableName = '{{%addon_tutor_task}}';
        
        if ($this->db->getTableSchema($tableName)->getColumn('raw_paddle_vl')) {
            $this->dropColumn($tableName, 'raw_paddle_vl');
            echo "已删除字段: raw_paddle_vl\n";
        }
        
        return true;
    }
}
