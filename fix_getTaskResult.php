<?php
/**
 * 修改 Correctionservice::getTaskResultFromDb()
 * 改用 Task 模型 + getResultData()
 */

$f = '/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/addons/TutorPro/common/services/Correctionservice.php';
$content = file_get_contents($f);

// 找到 getTaskResultFromDb 方法的开始
$startTag = '    protected function getTaskResultFromDb($taskId, $userId)';
$startPos = strpos($content, $startTag);
if ($startPos === false) {
    echo "ERROR: getTaskResultFromDb start not found\n";
    // 尝试宽松搜索
    if (preg_match('/protected\s+function\s+getTaskResultFromDb\s*\(/i', $content, $m, PREG_OFFSET_CAPTURE)) {
        $startPos = $m[0];
        echo "Found method at position $startPos (using regex)\n";
    } else {
        exit(1);
    }
}

// 找到这个方法的结束（下一个 protected/private/public function 或文件结束）
$remaining = substr($content, $startPos);
// 搜索方法体结束的位置：下一个 function 或文件结束
$endPatterns = ['/^[[:space:]]*(public|protected|private)\s+function\s+/im'];
$endPos = false;
foreach ($endPatterns as $p) {
    if (preg_match($p, $remaining, $m, PREG_OFFSET_CAPTURE, 50)) {
        if ($endPos === false || $m[0] < $endPos) {
            $endPos = $m[0];
        }
    }
}
if ($endPos === false) {
    $endPos = strlen($remaining);
}
$endPos = $startPos + $endPos;

echo "Method getTaskResultFromDb found: positions $startPos - $endPos\n";

// 新版本的方法
$newMethod = '    protected function getTaskResultFromDb($taskId, $userId)
    {
        try {
            // 使用 Task 模型（以便调用 getResultData()）
            $task = \addons\TutorPro\common\models\Task::findOne([
                \'task_id\' => $taskId,
                \'user_id\' => $userId,
            ]);
            
            if (!$task) {
                // 尝试用 id 查询
                $task = \addons\TutorPro\common\models\Task::findOne([
                    \'id\' => $taskId,
                    \'user_id\' => $userId,
                ]);
            }
            
            if (!$task) {
                return null;
            }
            
            // 调用 getResultData() 获取标准化结果（会触发 convertStandardV2ToLegacy()）
            $results = $task->getResultData();
            
            return [
                \'task_id\'      => $task->task_id,
                \'user_id\'      => $task->user_id,
                \'status\'        => $task->result_status ? : \'completed\',
                \'results\'       => $results,
                \'created_at\'    => $task->created_at,
            ];
            
        } catch (\Exception $e) {
            \Yii::warning(\'数据库查询失败: \' . $e->getMessage());
            return null;
        }
    }
';

// 替换旧方法
$newContent = substr($content, 0, $startPos) . $newMethod . substr($content, $endPos);
file_put_contents($f, $newContent);
echo "OK: getTaskResultFromDb() 已重新写入（使用 Task 模型 + getResultData()）\n";
