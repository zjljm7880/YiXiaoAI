<?php

use yii\db\Migration;

/**
 * 创建错题表
 */
class m260420_231000_create_tutor_mistake extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableName = '{{%addon_tutor_mistake}}';
        
        // 检查表是否已存在
        if ($this->db->getTableSchema($tableName) !== null) {
            echo "表 {$tableName} 已存在，跳过创建。\n";
            return true;
        }
        
        $this->createTable($tableName, [
            'id' => $this->primaryKey(),
            'task_id' => $this->string(64)->notNull()->comment('关联的批改任务ID'),
            'user_id' => $this->integer()->notNull()->defaultValue(0)->comment('用户ID'),
            'student_id' => $this->integer()->notNull()->defaultValue(0)->comment('学生ID'),
            'student_name' => $this->string(100)->defaultValue('')->comment('学生姓名'),
            'subject' => $this->string(50)->defaultValue('math')->comment('科目'),
            'grade_level' => $this->integer()->defaultValue(1)->comment('年级'),
            'question_id' => $this->string(100)->notNull()->comment('题目ID'),
            'question_content' => $this->text()->comment('题目内容'),
            'student_answer' => $this->string(500)->defaultValue('')->comment('学生答案'),
            'correct_answer' => $this->string(500)->defaultValue('')->comment('正确答案'),
            'reason' => $this->text()->comment('解题思路/错误原因'),
            'image_url' => $this->string(500)->defaultValue('')->comment('裁剪图片URL'),
            'location' => $this->text()->comment('题目位置信息'),
            'mistake_count' => $this->integer()->defaultValue(1)->comment('错误次数'),
            'mastered' => $this->tinyInteger(1)->defaultValue(0)->comment('是否已掌握'),
            'notes' => $this->text()->comment('老师备注'),
            'created_at' => $this->integer()->comment('创建时间'),
            'updated_at' => $this->integer()->comment('更新时间'),
        ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="错题表"');
        
        // 创建索引
        $this->createIndex('idx_student', $tableName, ['student_id']);
        $this->createIndex('idx_task', $tableName, ['task_id']);
        $this->createIndex('idx_subject', $tableName, ['subject']);
        $this->createIndex('idx_mastered', $tableName, ['mastered']);
        
        echo "表 {$tableName} 创建成功。\n";
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $tableName = '{{%addon_tutor_mistake}}';
        if ($this->db->getTableSchema($tableName) !== null) {
            $this->dropTable($tableName);
            echo "表 {$tableName} 已删除。\n";
        }
        return true;
    }
}
