<?php

use yii\db\Migration;

/**
 * 创建题目表 rf_tutor_question
 */
class m260425_090000_create_question_table extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableName = '{{%tutor_question}}';
        
        // 检查表是否已存在
        if ($this->db->getTableSchema($tableName)) {
            echo "表 $tableName 已存在，跳过...\n";
            return true;
        }
        
        $this->createTable($tableName, [
            'id' => $this->primaryKey()->unsigned()->comment('ID'),
            'subject' => $this->string(20)->notNull()->defaultValue('')->comment('科目'),
            'grade_level' => $this->string(20)->notNull()->defaultValue('')->comment('年级'),
            'chapter_id' => $this->integer()->unsigned()->defaultValue(0)->comment('章节ID'),
            'knowledge_point_id' => $this->integer()->unsigned()->defaultValue(0)->comment('知识点ID'),
            'difficulty' => $this->tinyInteger(1)->unsigned()->defaultValue(1)->comment('难度1-5'),
            'question_text' => $this->text()->notNull()->comment('题目文本'),
            'answer' => $this->text()->comment('答案'),
            'solution' => $this->text()->comment('解析'),
            'source' => $this->string(100)->defaultValue('')->comment('来源'),
            'status' => $this->tinyInteger(1)->unsigned()->defaultValue(1)->comment('状态'),
            'created_at' => $this->integer()->unsigned()->defaultValue(0)->comment('创建时间'),
            'updated_at' => $this->integer()->unsigned()->defaultValue(0)->comment('更新时间'),
        ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT=\'题目表\'');
        
        $this->createIndex('idx_subject_grade', $tableName, ['subject', 'grade_level']);
        
        echo "表 $tableName 创建成功\n";
        
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $tableName = '{{%tutor_question}}';
        
        if (!$this->db->getTableSchema($tableName)) {
            echo "表 $tableName 不存在，跳过...\n";
            return true;
        }
        
        $this->dropTable($tableName);
        
        echo "表 $tableName 已删除\n";
        
        return true;
    }
}
