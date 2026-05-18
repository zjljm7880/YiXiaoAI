<?php

use yii\db\Migration;

/**
 * 添加原始API数据保存字段
 */
class m260422_000001_add_raw_api_data_to_task extends Migration
{
    public function safeUp()
    {
        $tableName = '{{%addon_tutor_task}}';
        
        // 检查表是否存在
        $schema = $this->db->getTableSchema($tableName);
        if ($schema === null) {
            echo "表 {$tableName} 不存在，跳过迁移\n";
            return true;
        }
        
        $columns = $schema->columnNames;
        
        if (!in_array('raw_paper_cut', $columns)) {
            $this->addColumn($tableName, 'raw_paper_cut', 'LONGTEXT COMMENT "题目切割API原始返回" AFTER `completed_at`');
            echo "已添加字段: raw_paper_cut\n";
        } else {
            echo "字段 raw_paper_cut 已存在\n";
        }
        
        if (!in_array('raw_correct', $columns)) {
            $this->addColumn($tableName, 'raw_correct', 'LONGTEXT COMMENT "批改API原始返回" AFTER `raw_paper_cut`');
            echo "已添加字段: raw_correct\n";
        } else {
            echo "字段 raw_correct 已存在\n";
        }
        
        if (!in_array('raw_handwriting', $columns)) {
            $this->addColumn($tableName, 'raw_handwriting', 'LONGTEXT COMMENT "手写识别API原始返回" AFTER `raw_correct`');
            echo "已添加字段: raw_handwriting\n";
        } else {
            echo "字段 raw_handwriting 已存在\n";
        }
        
        if (!in_array('raw_doc_analysis', $columns)) {
            $this->addColumn($tableName, 'raw_doc_analysis', 'LONGTEXT COMMENT "文档分析API原始返回" AFTER `raw_handwriting`');
            echo "已添加字段: raw_doc_analysis\n";
        } else {
            echo "字段 raw_doc_analysis 已存在\n";
        }
        
        echo "Migration completed: Added raw_api_data fields\n";
    }

    public function safeDown()
    {
        $tableName = '{{%addon_tutor_task}}';
        
        $schema = $this->db->getTableSchema($tableName);
        if ($schema === null) {
            echo "表 {$tableName} 不存在，跳过回滚\n";
            return true;
        }
        
        $columns = $schema->columnNames;
        
        if (in_array('raw_handwriting', $columns)) {
            $this->dropColumn($tableName, 'raw_handwriting');
        }
        
        if (in_array('raw_correct', $columns)) {
            $this->dropColumn($tableName, 'raw_correct');
        }
        
        if (in_array('raw_paper_cut', $columns)) {
            $this->dropColumn($tableName, 'raw_paper_cut');
        }
        
        if (in_array('raw_doc_analysis', $columns)) {
            $this->dropColumn($tableName, 'raw_doc_analysis');
        }
        
        echo "Migration reverted\n";
    }
}
