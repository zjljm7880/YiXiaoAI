<?php

use yii\db\Migration;

/**
 * 数据融合字段迁移
 *
 * 新增字段用于存储标准化融合后的JSON数据
 *
 * @author TutorPro
 */
class m260428_000001_add_fusion_fields_to_tutor_task extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableName = '{{%addon_tutor_task}}';

        // 检查表是否存在
        if ($this->db->getTableSchema($tableName, true) === null) {
            echo "表 {$tableName} 不存在，跳过迁移\n";
            return true;
        }

        // 检查字段是否已存在
        $schema = $this->db->getTableSchema($tableName, true);
        $columns = $schema->columnNames;

        // 新增字段列表
        $newFields = [
            'standard_result' => 'MEDIUMTEXT COMMENT "标准化融合结果JSON（slots数组）"',
            'slot_count' => 'INT(11) DEFAULT 0 COMMENT "槽位/小题数量"',
            'fusion_status' => 'VARCHAR(32) DEFAULT "pending" COMMENT "融合状态：pending/processing/completed/failed"',
            'fusion_error' => 'TEXT COMMENT "融合错误信息"',
            'api_success_flags' => 'VARCHAR(128) DEFAULT "" COMMENT "各API成功标志：paddle_vl,paper_cut,correct,doc_analysis,qianfan"',
        ];

        foreach ($newFields as $field => $definition) {
            if (!in_array($field, $columns)) {
                $this->addColumn($tableName, $field, $definition);
                echo "已添加字段: {$field}\n";
            } else {
                echo "字段已存在: {$field}，跳过\n";
            }
        }

        // 添加索引
        $this->createIndex(
            'idx_fusion_status',
            $tableName,
            'fusion_status'
        );

        $this->createIndex(
            'idx_slot_count',
            $tableName,
            'slot_count'
        );

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $tableName = '{{%addon_tutor_task}}';

        // 检查表是否存在
        if ($this->db->getTableSchema($tableName, true) === null) {
            echo "表 {$tableName} 不存在，跳过回滚\n";
            return true;
        }

        // 删除字段
        $fields = ['standard_result', 'slot_count', 'fusion_status', 'fusion_error', 'api_success_flags'];
        $schema = $this->db->getTableSchema($tableName, true);
        $columns = $schema->columnNames;

        foreach ($fields as $field) {
            if (in_array($field, $columns)) {
                $this->dropColumn($tableName, $field);
                echo "已删除字段: {$field}\n";
            }
        }

        // 删除索引
        $this->dropIndex('idx_fusion_status', $tableName);
        $this->dropIndex('idx_slot_count', $tableName);

        return true;
    }
}
