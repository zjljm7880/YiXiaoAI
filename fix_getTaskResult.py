#!/usr/bin/env python3
"""
fix_getTaskResult.py
精确替换 CorrectionService::getTaskResultFromDb() 方法体，
强制使用 Task 模型 + getResultData()
"""
import re, sys

f = '/Users/liujiaming/sites/localhost/WWW/YiXiaoAi/addons/TutorPro/common/services/CorrectionService.php'
with open(f, 'r', encoding='utf-8') as fp:
    content = fp.read()

# 定位 getTaskResultFromDb 方法
pattern = r'(    /\*\*\n     \* 从数据库获取任务结果\n     \*/\n    protected function getTaskResultFromDb\(\$taskId, \$userId\)\n    \{)(.+?)(    /\*\*\n     \* 更新任务状态)'
m = re.search(pattern, content, re.DOTALL)
if not m:
    print('ERROR: could not find getTaskResultFromDb method')
    sys.exit(1)

old_body = m.group(2)
print(f'Found method, body length: {len(old_body)}')

# 检查是否已经是新版本
if 'Task::findOne' in old_body:
    print('OK: already patched (Task::findOne found)')
    sys.exit(0)

# 新版本方法体
new_body = """
        try {
            // 使用 Task 模型（以便调用 getResultData()）
            $task = \\addons\\TutorPro\\common\\models\\Task::findOne([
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
                'created_at'    => $task->created_at,
            ];
            
        } catch (\\Exception $e) {
            \\Yii::warning('数据库查询失败: ' . $e->getMessage());
            return null;
        }
    """

new_content = content[:m.start()] + m.group(1) + new_body + content[m.end():]
with open(f, 'w', encoding='utf-8') as fp:
    fp.write(new_content)

print('OK: getTaskResultFromDb() patched successfully')
print('--> Now uses Task::findOne() + getResultData()')
