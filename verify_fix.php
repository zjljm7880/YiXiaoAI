<?php
require '/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/vendor/autoload.php';

// 初始化 Yii2 应用（需要访问 DB 等）
// 直接构建 Task 对象并调用 getResultData()
$Task = new \addons\TutorPro\common\models\Task();
$result = $Task->getResultData();

// 但这样不行，因为需要先从 DB 加载 task 160
// 改用直接 DB 查询，然后手动调用转换逻辑

$pdo = new PDO("mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4", "root", "root");
$taskId = "task_1778835895_6008";
$stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_task WHERE task_id = ? OR id = ?");
$stmt->execute([$taskId, 160]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    echo "Task not found\n";
    exit(1);
}

echo "Task ID: " . $row['task_id'] . "\n";
echo "standard_result length: " . strlen($row['standard_result'] ?? "") . "\n\n";

// 模拟 Task 对象
class FakeTask {
    public $standard_result;
    public $results;
    public function getResultData() {
        // 复制 Task::getResultData() 的逻辑
        if (!empty($this->standard_result)) {
            $standardData = json_decode($this->standard_result, true);
            if (!empty($standardData)) {
                if (!empty($standardData['slots'])) {
                    return $this->convertStandardToLegacy($standardData);
                }
                if (!empty($standardData['questions'])) {
                    return $this->convertStandardV2ToLegacy($standardData);
                }
            }
        }
        return json_decode($this->results, true) ?? [];
    }
}

// 不行，convertStandardV2ToLegacy 是 private 的
// 直接通过 Task 模型加载
require '/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/vendor/yiisoft/yii2/Yii.php';

// 最简单的方法：直接通过 SQL 看 results 字段（getResultData() 的结果会存入 results）
// 先看看 updated_at 是不是最新的
echo "updated_at: " . date('Y-m-d H:i:s', $row['updated_at']) . "\n";
echo "now: " . date('Y-m-d H:i:s') . "\n\n";

// 手动触发一次 getResultData() 并更新 DB
// 通过 Yii2 的 Task 模型
$config = require '/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/common/config/main.php';
// 太复杂了，直接看 results 字段里的内容

$results = json_decode($row['results'], true);
if ($results && isset($results['questions'])) {
    echo "=== Results (questions) ===\n";
    foreach ($results['questions'] as $i => $q) {
        $num = $q['num'] ?? 'N/A';
        $sa = $q['student_answer'] ?? 'N/A';
        $ca = $q['correct_answer'] ?? 'N/A';
        $ic = $q['is_correct'] ?? 'N/A';
        $stem = mb_substr($q['stem'] ?? '', 0, 40);
        echo "Q$num: stem=$stem\n";
        echo "  SA=$sa, CA=$ca, is_correct=$ic\n\n";
    }
} else {
    echo "No questions in results\n";
}
