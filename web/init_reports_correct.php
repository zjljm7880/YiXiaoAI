<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require __DIR__ . '/../vendor/autoload.php';
$config = require __DIR__ . '/../config/console.php';
$app = new yii\console\Application($config);
$db = Yii::$app->db;

header('Content-Type: text/plain; charset=utf-8');

echo "=== Creating test data for rf_addon_tutor_report ===\n\n";

// Get a student
$student = $db->createCommand('SELECT id, name FROM rf_addon_tutor_student LIMIT 1')->queryOne();
if (!$student) {
    $db->createCommand()->insert('rf_addon_tutor_student', [
        'merchant_id' => 1,
        'name' => 'Test Student',
        'binding_code' => 'S000001',
        'created_at' => time(),
    ])->execute();
    $studentId = $db->getLastInsertID();
    echo "Created student ID: $studentId\n";
} else {
    $studentId = $student['id'];
    echo "Using existing student ID: $studentId, Name: {$student['name']}\n";
}

// Create test reports with CORRECT field structure
$now = time();
$periods = [1, 2, 3]; // 1=practice, 2=weekly, 3=monthly

echo "\nInserting reports...\n";

for ($i = 0; $i < 15; $i++) {
    $reportType = $periods[$i % 3];
    $accuracy = rand(65, 95);
    $total = rand(10, 30);
    $correct = intval($total * $accuracy / 100);
    $mastered = intval($correct * 0.6);
    $unmastered = $total - $mastered;
    $reportNo = 'RPT' . date('Ymd') . sprintf('%04d', $studentId) . sprintf('%02d', $i);
    
    // Check for duplicates
    $exists = $db->createCommand()
        ->select('id')
        ->from('rf_addon_tutor_report')
        ->where(['report_no' => $reportNo])
        ->queryScalar();
    
    if ($exists) {
        echo "Report $reportNo exists, skipping...\n";
        continue;
    }
    
    $db->createCommand()->insert('rf_addon_tutor_report', [
        'report_no' => $reportNo,
        'student_id' => $studentId,
        'student_name' => $student['name'],
        'teacher_id' => 1,
        'report_type' => $reportType,
        'period_start' => $now - 86400 * 7 * ($i + 1),
        'period_end' => $now - 86400 * 7 * $i,
        'total_mistakes' => rand(1, 5),
        'total_practices' => rand(1, 10),
        'total_correct' => $correct,
        'total_questions' => $total,
        'accuracy' => $accuracy,
        'mastered_count' => $mastered,
        'unmastered_count' => $unmastered,
        'weak_subjects' => json_encode([
            ['subject' => 'math', 'subject_name' => 'Math', 'accuracy' => $accuracy - 15],
            ['subject' => 'chinese', 'subject_name' => 'Chinese', 'accuracy' => $accuracy - 8],
        ], JSON_UNESCAPED_UNICODE),
        'suggestions' => "Keep it up! Focus on weaker topics.",
        'mastery_summary' => "Completed {$total} questions, accuracy {$accuracy}%",
        'send_status' => 0,
        'read_status' => 0,
        'created_at' => $now - $i * 86400,
    ])->execute();
    
    echo "Inserted: {$reportNo} (type={$reportType}) - {$total} questions, {$accuracy}% accuracy\n";
}

echo "\n=== Summary ===\n";

// Get count
$totalCount = $db->createCommand('SELECT COUNT(*) FROM rf_addon_tutor_report')->queryScalar();
echo "Total reports: $totalCount\n";

// Get type breakdown
foreach ($periods as $type) {
    $count = $db->createCommand()
        ->select('COUNT(*)')
        ->from('rf_addon_tutor_report')
        ->where(['report_type' => $type])
        ->queryScalar();
    $typeName = $type == 1 ? 'Practice' : ($type == 2 ? 'Weekly' : 'Monthly');
    echo "{$typeName}: $count\n";
}

echo "\nDone!\n";
