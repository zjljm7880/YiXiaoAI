<?php

use yii\db\Migration;

/**
 * 科目标
 */
class m260419_080100_create_subject extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableOptions = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT="科目表"';
        
        $this->createTable('{{%addon_tutor_subject}}', [
            'id' => $this->primaryKey(),
            'name' => $this->string(50)->notNull()->comment('科目名称'),
            'code' => $this->string(20)->notNull()->unique()->comment('科目代码'),
            'sort' => $this->integer()->defaultValue(0)->comment('排序'),
            'status' => $this->tinyInteger(1)->defaultValue(1)->comment('状态 1启用0禁用'),
            'created_at' => $this->integer()->comment('创建时间'),
        ], $tableOptions);

        // 插入默认科目
        $this->batchInsert('{{%addon_tutor_subject}}', ['name', 'code', 'sort', 'created_at'], [
            ['语文', 'chinese', 1, time()],
            ['数学', 'math', 2, time()],
            ['英语', 'english', 3, time()],
            ['物理', 'physics', 4, time()],
            ['化学', 'chemistry', 5, time()],
            ['生物', 'biology', 6, time()],
            ['历史', 'history', 7, time()],
            ['地理', 'geography', 8, time()],
            ['道德与法治', 'politics', 9, time()],
            ['科学', 'science', 10, time()],
        ]);

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->delete('{{%addon_tutor_subject}}');
        $this->dropTable('{{%addon_tutor_subject}}');
        
        return true;
    }
}
