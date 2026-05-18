<?php

use yii\db\Migration;

/**
 * 作业管理模块增强迁移
 * 
 * 1. 扩展 homework 表：添加班级发布、附件、状态字段
 * 2. 创建 homework_submission 表：学生作业提交
 * 3. 创建 homework_correction_progress 表：批改进度追踪
 */
class m260515_000000_homework_management extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        // ===== 1. 扩展 homework 表 =====
        $table = '{{%addon_tutor_homework}}';
        
        // 检查字段是否已存在
        if (!$this->db->getTableSchema($table, true)->getColumn('publish_mode')) {
            $this->addColumn($table, 'publish_mode', $this->tinyInteger(1)->defaultValue(1)->comment('发布方式: 1=单发 2=班级'));
            $this->addColumn($table, 'attachments', $this->text()->comment('附件列表 JSON'));
            $this->addColumn($table, 'status', $this->tinyInteger(1)->defaultValue(0)->comment('状态: 0=草稿 1=已发布 2=进行中 3=已截止 4=已关闭'));
            $this->addColumn($table, 'published_at', $this->integer()->comment('发布时间'));
            $this->addColumn($table, 'total_submitted', $this->integer()->defaultValue(0)->comment('总提交数'));
            $this->addColumn($table, 'total_corrected', $this->integer()->defaultValue(0)->comment('总批改数'));
        }
        
        // ===== 2. 创建 homework_submission 表 =====
        $submissionTable = '{{%addon_tutor_homework_submission}}';
        if (!$this->db->getTableSchema($submissionTable, true)) {
            $this->createTable($submissionTable, [
                'id' => $this->primaryKey(),
                'homework_id' => $this->integer()->notNull()->comment('作业ID'),
                'student_id' => $this->integer()->notNull()->comment('学生ID'),
                'student_name' => $this->string(50)->comment('学生姓名'),
                'class_id' => $this->integer()->notNull()->comment('班级ID'),
                'submit_images' => $this->text()->comment('提交图片 JSON'),
                'submit_files' => $this->text()->comment('提交文件 JSON'),
                'submit_text' => $this->text()->comment('文字提交内容'),
                'submit_status' => $this->tinyInteger(1)->defaultValue(0)->comment('提交状态: 0=未提交 1=已提交'),
                'submit_at' => $this->integer()->comment('提交时间'),
                'correction_status' => $this->tinyInteger(1)->defaultValue(0)->comment('批改状态: 0=待批改 1=批改中 2=已完成'),
                'correction_progress' => $this->string(50)->defaultValue('0%')->comment('批改进度 如 3/10 或 30%'),
                'total_score' => $this->decimal(10, 2)->comment('总分'),
                'max_score' => $this->decimal(10, 2)->comment('满分'),
                'created_at' => $this->integer()->comment('创建时间'),
                'updated_at' => $this->integer()->comment('更新时间'),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT=\"作业提交表\"');
            
            $this->createIndex('idx_homework', $submissionTable, ['homework_id']);
            $this->createIndex('idx_student', $submissionTable, ['student_id']);
            $this->createIndex('idx_class', $submissionTable, ['class_id']);
            $this->createIndex('idx_submit_status', $submissionTable, ['homework_id', 'submit_status']);
            $this->createIndex('idx_correction_status', $submissionTable, ['homework_id', 'correction_status']);
        }
        
        // ===== 3. 创建 homework_correction_progress 表 =====
        $progressTable = '{{%addon_tutor_homework_correction_progress}}';
        if (!$this->db->getTableSchema($progressTable, true)) {
            $this->createTable($progressTable, [
                'id' => $this->primaryKey(),
                'submission_id' => $this->integer()->notNull()->comment('提交ID'),
                'homework_id' => $this->integer()->notNull()->comment('作业ID'),
                'student_id' => $this->integer()->notNull()->comment('学生ID'),
                'question_num' => $this->integer()->notNull()->comment('题号'),
                'question_type' => $this->string(20)->comment('题型'),
                'student_answer' => $this->text()->comment('学生答案'),
                'correct_answer' => $this->text()->comment('参考答案'),
                'is_correct' => $this->tinyInteger(1)->comment('是否正确: 1是 0否'),
                'score' => $this->decimal(5, 2)->comment('得分'),
                'correction_status' => $this->tinyInteger(1)->defaultValue(0)->comment('批改状态: 0=待批改 1=批改中 2=已完成'),
                'correction_comment' => $this->text()->comment('批改评语'),
                'created_at' => $this->integer()->comment('创建时间'),
                'updated_at' => $this->integer()->comment('更新时间'),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT=\"作业批改进度表\"');
            
            $this->createIndex('idx_submission', $progressTable, ['submission_id']);
            $this->createIndex('idx_homework_student', $progressTable, ['homework_id', 'student_id']);
        }
        
        // ===== 4. 添加 homework_score 汇总表（用于成绩统计） =====
        $scoreTable = '{{%addon_tutor_homework_score}}';
        if (!$this->db->getTableSchema($scoreTable, true)) {
            $this->createTable($scoreTable, [
                'id' => $this->primaryKey(),
                'homework_id' => $this->integer()->notNull()->comment('作业ID'),
                'class_id' => $this->integer()->notNull()->comment('班级ID'),
                'subject_id' => $this->integer()->notNull()->comment('科目ID'),
                'total_students' => $this->integer()->defaultValue(0)->comment('应交人数'),
                'submitted_count' => $this->integer()->defaultValue(0)->comment('已交人数'),
                'corrected_count' => $this->integer()->defaultValue(0)->comment('已批人数'),
                'avg_score' => $this->decimal(10, 2)->comment('平均分'),
                'max_score' => $this->decimal(10, 2)->comment('最高分'),
                'min_score' => $this->decimal(10, 2)->comment('最低分'),
                'median_score' => $this->decimal(10, 2)->comment('中位数'),
                'score_distribution' => $this->text()->comment('分数分布 JSON'),
                'created_at' => $this->integer()->comment('创建时间'),
                'updated_at' => $this->integer()->comment('更新时间'),
            ], 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT=\"作业成绩汇总表\"');
            
            $this->createIndex('idx_homework', $scoreTable, ['homework_id']);
            $this->createIndex('idx_class', $scoreTable, ['class_id']);
        }
        
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable('{{%addon_tutor_homework_score}}');
        $this->dropTable('{{%addon_tutor_homework_correction_progress}}');
        $this->dropTable('{{%addon_tutor_homework_submission}}');
        
        // 删除扩展字段
        $this->dropColumn('{{%addon_tutor_homework}}', 'publish_mode');
        $this->dropColumn('{{%addon_tutor_homework}}', 'attachments');
        $this->dropColumn('{{%addon_tutor_homework}}', 'status');
        $this->dropColumn('{{%addon_tutor_homework}}', 'published_at');
        $this->dropColumn('{{%addon_tutor_homework}}', 'total_submitted');
        $this->dropColumn('{{%addon_tutor_homework}}', 'total_corrected');
        
        return true;
    }
}
