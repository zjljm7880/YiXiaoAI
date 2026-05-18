<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

define('YII_DEBUG', true);
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';
$config = require __DIR__ . '/../config/web.php';
$app = new yii\web\Application($config);

header('Content-Type: application/json; charset=utf-8');

try {
    // 检查学生
    $student = Yii::$app->db->createCommand(
        'SELECT id, name FROM rf_addon_tutor_student LIMIT 1'
    )->queryOne();
    
    // 获取报告统计
    $totalCount = Yii::$app->db->createCommand(
        'SELECT COUNT(*) FROM rf_addon_tutor_report'
    )->queryScalar();
    
    // 获取最近报告
    $reports = Yii::$app->db->createCommand(
        'SELECT id, user_id, type, report_date, total_questions, correct_count, accuracy_rate, created_at 
         FROM rf_addon_tutor_report 
         ORDER BY created_at DESC LIMIT 10'
    )->queryAll();
    
    // 获取周报统计
    $weeklyCount = Yii::$app->db->createCommand(
        "SELECT COUNT(*) FROM rf_addon_tutor_report WHERE type='weekly'"
    )->queryScalar();
    
    echo json_encode([
        'success' => true,
        'student' => $student,
        'total_count' => $totalCount,
        'weekly_count' => $weeklyCount,
        'recent_reports' => $reports,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
