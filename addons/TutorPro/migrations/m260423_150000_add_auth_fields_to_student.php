<?php

use yii\db\Migration;

class m260423_150000_add_auth_fields_to_student extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableName = '{{%addon_tutor_student}}';
        
        // 检查表是否存在
        $schema = $this->db->getTableSchema($tableName);
        if (!$schema) {
            echo "表 {$tableName} 不存在，跳过迁移\n";
            return true;
        }
        
        if (!$schema->getColumn('username')) {
            $this->addColumn($tableName, 'username', $this->string(50)->null()->comment('登录用户名')->after('user_id'));
        }
        
        if (!$schema->getColumn('password_hash')) {
            $this->addColumn($tableName, 'password_hash', $this->string(255)->null()->comment('密码哈希')->after('username'));
        }
        
        if (!$schema->getColumn('bind_code')) {
            $this->addColumn($tableName, 'bind_code', $this->string(20)->null()->comment('绑定码')->after('password_hash'));
        }
        
        echo "已添加学生认证字段\n";
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $tableName = '{{%addon_tutor_student}}';
        
        $schema = $this->db->getTableSchema($tableName);
        if (!$schema) {
            return true;
        }
        
        if ($schema->getColumn('bind_code')) {
            $this->dropColumn($tableName, 'bind_code');
        }
        if ($schema->getColumn('password_hash')) {
            $this->dropColumn($tableName, 'password_hash');
        }
        if ($schema->getColumn('username')) {
            $this->dropColumn($tableName, 'username');
        }
        
        echo "已移除学生认证字段\n";
    }
}
