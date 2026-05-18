<?php
/**
 * 修改 Correctionservice::getTaskResultFromDb()
 * 改用 Task 模型 + getResultData()
 */
$f = '/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/addons/TutorPro/common/services/Correctionservice.php';
$content = file_get_contents($f);

$old = <<<'PHP'
    protected function getTaskResultFromDb($taskId, $userId)
    {
        try {
            // 查询 rf_tutor_task 表
            $task = Yii::$app->db->createCommand(
                "SELECT * FROM rf_addon_tutor_task WHERE task_id = '" . addslashes($taskId) . "' AND user_id = " . intval($userId)
            )->queryOne();
            
            if (!$task) {
                return null;
            }
            
            return [
                'task_id'      => $task['task_id'],
                'user_id'      => $task['user_id'],
                'status'       => $task['status'] ?? 'completed',
                'results'      => $task['results'] ? json_decode($task['results'], true) : [],
                'created_at'   => strtotime($task['created_at']),
            ];
        } catch (\Exception $e) {
            Yii::warning('数据库查询失败: ' . $e->getMessage());
            return null;
        }
    }
PHP;

$new = <<<'PHP'
    protected function getTaskResultFromDb($taskId, $userId)
    {
        try {
            // 使用 Task 模型（以便调用 getResultData()）
            $task = \addons\TutorPro\common\models\Task::findOne([
                'task_id' => $taskId,
                'user_id' => $userId,
            ]);
            
            if (!$task) {
                return null;
            }
            
            // 调用 getResultData() 获取标准化结果（会触发 convertStandardV2ToLegacy()）
            $results = $task->getResultData();
            
            return [
                'task_id'      => $task->task_id,
                'user_id'      => $task->user_id,
                'status'       => $task->result_status ? : 'completed',
                'results'      => $results,
                'created_at'   => $task->created_at,
            ];
        } catch (\Exception $e) {
            Yii::warning('数据库查询失败: ' . $e->getMessage());
            return null;
        }
    }
PHP;

if (strpos($content, $old) === false) {
    echo "ERROR: old code not found (getTaskResultFromDb)\n";
    // 尝试宽松匹配
    if (strpos($content, 'protected function getTaskResultFromDb(') === false) {
        echo "ERROR: method getTaskResultFromDb not found at all\n";
        exit(1);
    }
    echo "Method found but code changed, trying replacement...\n";
    // 文件可能被修改过，直接重写整个方法
    exit(1);
}

$newContent = str_replace($old, $new, $content);
if ($newContent === $content) {
    echo "ERROR: replacement failed\n";
    exit(1);
}

file_put_contents($f, $newContent);
echo "OK: getTaskResultFromDb() 已修改，现在调用 Task::getResultData()\n";
