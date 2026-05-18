<?php

use yii\db\Migration;

/**
 * 班级和学生管理表
 */
class m260418_220000_tutor_class_student extends Migration
{
    /**
     * @var string
     */
    public $tableName = '{{%addon_tutor_class}}';

    /**
     * @var string
     */
    public $studentTableName = '{{%addon_tutor_student}}';

    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        // 班级表
        $this->createTable($this->tableName, [
            'id' => $this->primaryKey()->unsigned(),
            'merchant_id' => $this->integer()->unsigned()->defaultValue(0)->comment('商户ID'),
            'user_id' => $this->integer()->unsigned()->defaultValue(0)->comment('用户ID（创建者）'),
            'name' => $this->string(50)->notNull()->comment('班级名称'),
            'grade' => $this->smallInteger(3)->unsigned()->notNull()->defaultValue(1)->comment('年级'),
            'grade_name' => $this->string(20)->notNull()->defaultValue('一年级')->comment('年级名称'),
            'subject' => $this->string(20)->notNull()->defaultValue('math')->comment('科目'),
            'subject_name' => $this->string(20)->notNull()->defaultValue('数学')->comment('科目名称'),
            'student_count' => $this->integer()->unsigned()->defaultValue(0)->comment('学生人数'),
            'description' => $this->string(255)->defaultValue('')->comment('班级描述'),
            'status' => $this->tinyInteger(1)->defaultValue(1)->comment('状态: 0=禁用, 1=正常'),
            'sort' => $this->integer()->unsigned()->defaultValue(100)->comment('排序'),
            'created_at' => $this->integer()->unsigned()->notNull()->comment('创建时间'),
            'updated_at' => $this->integer()->unsigned()->notNull()->comment('更新时间'),
        ], $this->getDb()->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB COMMENT="班级表"' : null);

        // 班级索引
        $this->createIndex('idx_merchant_user', $this->tableName, ['merchant_id', 'user_id']);
        $this->createIndex('idx_grade_subject', $this->tableName, ['grade', 'subject']);
        $this->createIndex('idx_status', $this->tableName, ['status']);

        // 学生表
        $this->createTable($this->studentTableName, [
            'id' => $this->primaryKey()->unsigned(),
            'merchant_id' => $this->integer()->unsigned()->defaultValue(0)->comment('商户ID'),
            'user_id' => $this->integer()->unsigned()->defaultValue(0)->comment('用户ID（创建者）'),
            'class_id' => $this->integer()->unsigned()->defaultValue(0)->comment('班级ID'),
            'student_no' => $this->string(30)->defaultValue('')->comment('学号'),
            'name' => $this->string(50)->notNull()->comment('学生姓名'),
            'gender' => $this->tinyInteger(1)->defaultValue(0)->comment('性别: 0=未知, 1=男, 2=女'),
            'phone' => $this->string(20)->defaultValue('')->comment('联系电话'),
            'avatar' => $this->string(255)->defaultValue('')->comment('头像'),
            'grade' => $this->smallInteger(3)->unsigned()->notNull()->defaultValue(1)->comment('年级'),
            'grade_name' => $this->string(20)->notNull()->defaultValue('一年级')->comment('年级名称'),
            'subject' => $this->string(20)->notNull()->defaultValue('math')->comment('科目'),
            'subject_name' => $this->string(20)->notNull()->defaultValue('数学')->comment('科目名称'),
            'total_tasks' => $this->integer()->unsigned()->defaultValue(0)->comment('累计批改次数'),
            'total_wrong' => $this->integer()->unsigned()->defaultValue(0)->comment('累计错题数'),
            'status' => $this->tinyInteger(1)->defaultValue(1)->comment('状态: 0=禁用, 1=正常'),
            'sort' => $this->integer()->unsigned()->defaultValue(100)->comment('排序'),
            'created_at' => $this->integer()->unsigned()->notNull()->comment('创建时间'),
            'updated_at' => $this->integer()->unsigned()->notNull()->comment('更新时间'),
        ], $this->getDb()->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB COMMENT="学生表"' : null);

        // 学生索引
        $this->createIndex('idx_class_id', $this->studentTableName, ['class_id']);
        $this->createIndex('idx_user_id', $this->studentTableName, ['user_id']);
        $this->createIndex('idx_student_no', $this->studentTableName, ['student_no']);
        $this->createIndex('idx_grade', $this->studentTableName, ['grade']);
        $this->createIndex('idx_student_status', $this->studentTableName, ['status']);
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropTable($this->studentTableName);
        $this->dropTable($this->tableName);
    }
}
