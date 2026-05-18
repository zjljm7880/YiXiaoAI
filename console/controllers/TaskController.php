<?php
/**
 * TaskController - 任务管理命令
 */

namespace console\controllers;

use Yii;
use yii\console\Controller;

class TaskController extends Controller
{
    /**
     * 重置任务并重新入队
     * 用法：php yii task/reset-and-retry <task_id>
     */
    public function actionResetAndRetry($taskId)
    {
        $db = Yii::$app->db;
        
        // 1. 查询任务是否存在
        $task = $db->createCommand('SELECT id, task_id FROM rf_addon_tutor_task WHERE task_id = :tid')
            ->bindValue(':tid', $taskId)
            ->queryOne();
        
        if (!$task) {
            $this->stderr("任务不存在：{$taskId}\n");
            return 1;
        }
        
        // 2. 重置状态
        $db->createCommand()->update('rf_addon_tutor_task', [
            'submit_status' => 'pending',
            'result_status' => 'pending',
            'status' => 1,
            'submit_error' => null,
            'result_error' => null,
            'results' => null,
            'standard_result' => null,
            'raw_correct' => null,
            'retry_count' => 0,
            'updated_at' => time(),
        ], ['task_id' => $taskId])->execute();
        
        $this->stdout("✅ 任务 {$taskId} 已重置为 pending 状态\n");
        
        // 3. 重新入队
        Yii::$app->queue->push(new \addons\TutorPro\common\jobs\ProcessCorrectionJob(['taskId' => $taskId]));
        $this->stdout("✅ 任务已重新入队！请等待 10-30 秒后查看结果。\n");
        
        return 0;
    }
}
