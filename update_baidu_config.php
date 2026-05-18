<?php
/**
 * 添加百度 API 配置到数据库
 */
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../common/helpers/ConfigHelper.php';
require __DIR__ . '/../common/models/Config.php';

use Yii;

$db = Yii::$app->db;

// 百度 API 配置
$configs = [
    'baidu_api_key' => 'f8QLVzfvDK5qQKM4cFr29r1R',
    'baidu_secret_key' => 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi',
];

$tableName = '{{%addon_tutor_config}}';

foreach ($configs as $key => $value) {
    // 检查是否已存在
    $exists = $db->createCommand("SELECT COUNT(*) FROM $tableName WHERE [[key]] = :key")
        ->bindValue(':key', $key)
        ->queryScalar();
    
    if ($exists > 0) {
        // 更新
        $db->createCommand()->update($tableName, ['value' => $value], ['key' => $key]);
        echo "[更新] $key = $value\n";
    } else {
        // 插入
        $db->createCommand()->insert($tableName, [
            'key' => $key,
            'value' => $value,
            'group' => 'api',
            'name' => ucfirst(str_replace('_', ' ', $key)),
            'description' => '',
            'type' => 'text',
            'extra' => '',
            'created_at' => time(),
            'updated_at' => time(),
        ]);
        echo "[新增] $key = $value\n";
    }
}

echo "\n✅ 百度 API 配置已保存\n";

// 测试连接
require_once __DIR__ . '/../addons/TutorPro/common/services/EduTutorService.php';

$result = \addons\TutorPro\common\services\EduTutorService::testConnection();
echo "\n测试结果:\n";
print_r($result);
