<?php

namespace addons\TutorPro\migrations;

use yii\db\Migration;

/**
 * Class Installer
 */
class Installer extends Migration
{
    /**
     * @var string
     */
    protected $tableName = '{{%tutor_}}';

    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTables();
        $this->insertInitData();
        
        return true;
    }

    /**
     * 创建表
     *
     * @return bool
     */
    protected function createTables()
    {
        // 题目表
        if (!\Yii::$app->db->getTableSchema($this->tableName . 'question')) {
            $this->createTable($this->tableName . 'question', [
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
            
            $this->createIndex('idx_subject_grade', $this->tableName . 'question', ['subject', 'grade_level']);
        }

        // 学生作答记录表
        if (!\Yii::$app->db->getTableSchema($this->tableName . 'student_answer')) {
            $this->createTable($this->tableName . 'student_answer', [
                'id' => $this->primaryKey()->unsigned()->comment('ID'),
                'user_id' => $this->integer()->unsigned()->notNull()->comment('用户ID'),
                'question_id' => $this->integer()->unsigned()->defaultValue(0)->comment('题目ID'),
                'batch_id' => $this->string(32)->defaultValue('')->comment('批次ID'),
                'image_url' => $this->string(500)->defaultValue('')->comment('作答图片'),
                'student_answer_text' => $this->text()->comment('学生答案'),
                'is_correct' => $this->tinyInteger(1)->unsigned()->defaultValue(0)->comment('是否正确'),
                'confidence' => $this->decimal(5,4)->defaultValue(0)->comment('置信度'),
                'result' => $this->json()->comment('批改结果JSON'),
                'status' => $this->tinyInteger(1)->unsigned()->defaultValue(0)->comment('状态'),
                'submitted_at' => $this->integer()->unsigned()->defaultValue(0)->comment('提交时间'),
                'created_at' => $this->integer()->unsigned()->defaultValue(0)->comment('创建时间'),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT=\'学生作答记录表\'');
            
            $this->createIndex('idx_user_time', $this->tableName . 'student_answer', ['user_id', 'submitted_at']);
        }

        // 错题记录表
        if (!\Yii::$app->db->getTableSchema($this->tableName . 'mistake')) {
            $this->createTable($this->tableName . 'mistake', [
                'id' => $this->primaryKey()->unsigned()->comment('ID'),
                'user_id' => $this->integer()->unsigned()->notNull()->comment('用户ID'),
                'question_id' => $this->integer()->unsigned()->notNull()->comment('题目ID'),
                'answer_id' => $this->integer()->unsigned()->defaultValue(0)->comment('作答记录ID'),
                'mistake_type' => $this->string(20)->defaultValue('other')->comment('错误类型'),
                'is_mastered' => $this->tinyInteger(1)->unsigned()->defaultValue(0)->comment('是否已掌握'),
                'mastery_updated_at' => $this->integer()->unsigned()->defaultValue(0)->comment('掌握更新时间'),
                'review_count' => $this->smallInteger(3)->unsigned()->defaultValue(0)->comment('复习次数'),
                'next_review_at' => $this->integer()->unsigned()->defaultValue(0)->comment('下次复习时间'),
                'created_at' => $this->integer()->unsigned()->defaultValue(0)->comment('创建时间'),
                'updated_at' => $this->integer()->unsigned()->defaultValue(0)->comment('更新时间'),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT=\'错题记录表\'');
            
            $this->createIndex('idx_user_mastered', $this->tableName . 'mistake', ['user_id', 'is_mastered']);
            $this->createIndex('idx_next_review', $this->tableName . 'mistake', ['next_review_at']);
        }

        // 知识点表
        if (!\Yii::$app->db->getTableSchema($this->tableName . 'knowledge')) {
            $this->createTable($this->tableName . 'knowledge', [
                'id' => $this->primaryKey()->unsigned()->comment('ID'),
                'parent_id' => $this->integer()->unsigned()->defaultValue(0)->comment('父级ID'),
                'subject' => $this->string(20)->notNull()->comment('科目'),
                'name' => $this->string(100)->notNull()->comment('知识点名称'),
                'code' => $this->string(50)->defaultValue('')->comment('编码'),
                'level' => $this->tinyInteger(2)->unsigned()->defaultValue(1)->comment('层级'),
                'sort' => $this->smallInteger(3)->unsigned()->defaultValue(0)->comment('排序'),
                'status' => $this->tinyInteger(1)->unsigned()->defaultValue(1)->comment('状态'),
                'created_at' => $this->integer()->unsigned()->defaultValue(0)->comment('创建时间'),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT=\'知识点表\'');
            
            $this->createIndex('idx_subject', $this->tableName . 'knowledge', ['subject']);
        }

        // 学习报告表
        if (!\Yii::$app->db->getTableSchema($this->tableName . 'report')) {
            $this->createTable($this->tableName . 'report', [
                'id' => $this->primaryKey()->unsigned()->comment('ID'),
                'user_id' => $this->integer()->unsigned()->notNull()->comment('用户ID'),
                'report_type' => $this->string(20)->notNull()->comment('报告类型'),
                'summary_data' => $this->json()->comment('汇总数据JSON'),
                'shared_to_parent' => $this->tinyInteger(1)->unsigned()->defaultValue(0)->comment('是否分享给家长'),
                'generated_at' => $this->integer()->unsigned()->defaultValue(0)->comment('生成时间'),
                'created_at' => $this->integer()->unsigned()->defaultValue(0)->comment('创建时间'),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT=\'学习报告表\'');
            
            $this->createIndex('idx_user_type', $this->tableName . 'report', ['user_id', 'report_type']);
        }

        return true;
    }

    /**
     * 初始化数据
     */
    protected function insertInitData()
    {
        // 可以在这里插入初始化数据
    }
}
