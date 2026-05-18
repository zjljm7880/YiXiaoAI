<?php

use yii\db\Migration;

/**
 * 新增异步处理相关字段
 *
 * status: 任务状态 (pending/submitting/processing/completed/failed)
 * api_type: 上传类型 (homework/exam/composition)
 * baidu_task_id: 百度返回的task_id
 * submit_status: 提交状态 (pending/success/failed)
 * submit_error: 提交错误信息
 * result_status: 获取结果状态 (pending/success/failed)
 * result_error: 获取结果错误信息
 * retry_count: 重试次数
 * submit_at: 提交时间
 * completed_at: 完成时间
 */
class m260421_000001_add_async_fields_to_tutor_task extends Migration
{
    /**
     * @inheritdoc
     */
    public function safeUp()
    {
        $tableName = '{{%addon_tutor_task}}';
        
        // 检查表是否存在
        if ($this->getDb()->getTableSchema($tableName) === null) {
            // 如果 addon_tutor_task 不存在，检查 rf_addon_tutor_task
            $tableName = 'rf_addon_tutor_task';
            if ($this->getDb()->getTableSchema($tableName) === null) {
                echo "表 {$tableName} 不存在，跳过迁移\n";
                return true;
            }
        }
        
        $columns = [
            'api_type' => $this->string(32)->defaultValue('homework')->comment('上传类型: homework/exam/composition'),
            'baidu_task_id' => $this->string(128)->defaultValue('')->comment('百度API任务ID'),
            'submit_status' => $this->string(32)->defaultValue('pending')->comment('提交状态: pending/success/failed'),
            'submit_error' => $this->text()->null()->comment('提交错误信息'),
            'result_status' => $this->string(32)->defaultValue('pending')->comment('结果状态: pending/success/failed'),
            'result_error' => $this->text()->null()->comment('获取结果错误信息'),
            'retry_count' => $this->integer()->defaultValue(0)->comment('重试次数'),
            'submit_at' => $this->integer()->null()->comment('提交时间戳'),
            'completed_at' => $this->integer()->null()->comment('完成时间戳'),
        ];
        
        foreach ($columns as $column => $definition) {
            if (!$this->getDb()->getTableSchema($tableName)->getColumn($column)) {
                $this->addColumn($tableName, $column, $definition);
                echo "添加字段: {$column}\n";
            } else {
                echo "字段已存在: {$column}，跳过\n";
            }
        }
        
        // 为常用的查询字段添加索引
        try {
            $this->createIndex(
                'idx_status_retry',
                $tableName,
                ['submit_status', 'result_status', 'retry_count']
            );
            $this->createIndex(
                'idx_created_at',
                $tableName,
                'created_at'
            );
        } catch (\Exception $e) {
            echo "索引创建失败: " . $e->getMessage() . "\n";
        }
        
        echo "迁移完成！\n";
        return true;
    }

    /**
     * @inheritdoc
     */
    public function safeDown()
    {
        $tableName = '{{%addon_tutor_task}}';
        
        if ($this->getDb()->getTableSchema($tableName) === null) {
            $tableName = 'rf_addon_tutor_task';
            if ($this->getDb()->getTableSchema($tableName) === null) {
                return true;
            }
        }
        
        $columns = [
            'api_type', 'baidu_task_id', 'submit_status', 'submit_error',
            'result_status', 'result_error', 'retry_count', 'submit_at', 'completed_at'
        ];
        
        foreach ($columns as $column) {
            try {
                $this->dropColumn($tableName, $column);
            } catch (\Exception $e) {
                // 忽略错误
            }
        }
        
        return true;
    }
}
