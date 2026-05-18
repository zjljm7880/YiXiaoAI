<?php

use yii\db\Migration;

/**
 * 初始化所有学生的用户名和默认密码
 * 
 * 使用方法：
 * cd H:\phpstudy_pro\WWW\YiXiaoAi
 * php yii migrate --migrationPath=@addons/TutorPro/migrations/init_student_auth.php
 * 
 * 或者直接执行SQL（推荐）：
 * php yii tutor-pro/init-student-passwords
 */
class m260429_160000_init_student_auth extends Migration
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
            echo "表 {$tableName} 不存在，跳过\n";
            return true;
        }
        
        // 确保字段存在
        if (!$schema->getColumn('username')) {
            $this->addColumn($tableName, 'username', $this->string(50)->null()->comment('登录用户名')->after('user_id'));
        }
        
        if (!$schema->getColumn('password_hash')) {
            $this->addColumn($tableName, 'password_hash', $this->string(255)->null()->comment('密码哈希')->after('username'));
        }
        
        if (!$schema->getColumn('bind_code')) {
            $this->addColumn($tableName, 'bind_code', $this->string(20)->null()->comment('绑定码')->after('password_hash'));
        }
        
        // 生成默认密码哈希（123456）
        $defaultPasswordHash = Yii::$app->security->generatePasswordHash('123456');
        
        // 获取所有学生
        $students = $this->db->createCommand("SELECT id, name, username, password_hash, bind_code FROM {$tableName} WHERE status = 1")->queryAll();
        
        $updated = 0;
        $inserted = 0;
        
        foreach ($students as $student) {
            $needUpdate = false;
            $setParts = [];
            $params = [];
            
            // 设置用户名（使用学生姓名）
            if (empty($student['username']) || $student['username'] === null) {
                $setParts[] = 'username = :username_' . $student['id'];
                $params[':username_' . $student['id']] = $student['name'];
                $needUpdate = true;
            }
            
            // 设置默认密码
            if (empty($student['password_hash']) || $student['password_hash'] === null) {
                $setParts[] = 'password_hash = :password_hash';
                $params[':password_hash'] = $defaultPasswordHash;
                $needUpdate = true;
            }
            
            // 生成绑定码
            if (empty($student['bind_code']) || $student['bind_code'] === null) {
                $bindCode = str_pad(mt_rand(100000, 999999), 6, '0', STR_PAD_LEFT);
                $setParts[] = 'bind_code = :bind_code_' . $student['id'];
                $params[':bind_code_' . $student['id']] = $bindCode;
                $needUpdate = true;
            }
            
            if ($needUpdate) {
                $params[':id'] = $student['id'];
                $sql = "UPDATE {$tableName} SET " . implode(', ', $setParts) . " WHERE id = :id";
                $this->db->createCommand($sql)->bindValues($params)->execute();
                $updated++;
            }
            
            $inserted++;
        }
        
        echo "初始化完成！\n";
        echo "- 共处理 {$inserted} 名学生\n";
        echo "- 更新 {$updated} 名学生\n";
        echo "- 默认密码：123456\n";
        echo "- 用户名：学生姓名\n";
        
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        echo "m260429_160000_init_student_auth cannot be reverted.\n";
        return false;
    }
}
