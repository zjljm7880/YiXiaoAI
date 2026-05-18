<?php
require __DIR__ . '/../vendor/autoload.php';
$config = require __DIR__ . '/../config/console.php';
$app = new yii\console\Application($config);
$db = Yii::$app->db;

// 获取学生
$student = $db->createCommand('SELECT id, name FROM rf_addon_tutor_student LIMIT 1')->queryOne();
if (!$student) {
    $db->createCommand()->insert('rf_addon_tutor_student', [
        'merchant_id' => 1,
        'name' => '测试学生',
        'binding_code' => 'S000001',
        'created_at' => time(),
    ])->execute();
    $studentId = $db->getLastInsertID();
} else {
    $studentId = $student['id'];
}

// 创建报告数据
$now = time();
$periods = ['daily', 'weekly', 'monthly'];

for ($i = 0; $i < 15; $i++) {
    $type = $periods[$i % 3];
    $accuracy = rand(70, 95);
    $total = rand(10, 30);
    $correct = intval($total * $accuracy / 100);
    $reportDate = date('Y-m-d', $now - $i * 86400 * ($i % 3 + 1));
    
    // 检查重复
    $exists = $db->createCommand()
        ->select('id')
        ->from('rf_addon_tutor_report')
        ->where(['user_id' => $studentId, 'type' => $type, 'report_date' => $reportDate])
        ->queryScalar();
    
    if (!$exists) {
        $db->createCommand()->insert('rf_addon_tutor_report', [
            'user_id' => $studentId,
            'type' => $type,
            'report_date' => $reportDate,
            'total_questions' => $total,
            'correct_count' => $correct,
            'accuracy_rate' => $accuracy,
            'summary_data' => json_encode([
                'weak_subjects' => [
                    ['subject' => '数学', 'subject_name' => '数学', 'accuracy' => $accuracy - 20],
                    ['subject' => '语文', 'subject_name' => '语文', 'accuracy' => $accuracy - 10],
                ],
                'suggestions' => '继续保持，加强练习',
            ]),
            'created_at' => $now - $i * 86400,
        ]);
    }
}

// 输出结果到文件
file_put_contents(__DIR__ . '/reports_result.txt', date('Y-m-d H:i:s') . " - Data initialized\n");
echo "Student ID: $studentId\n";
echo "Reports created!\n";
