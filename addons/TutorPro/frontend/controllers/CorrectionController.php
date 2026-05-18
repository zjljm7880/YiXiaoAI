<?php

namespace addons\TutorPro\frontend\controllers;

use Yii;
use yii\data\ActiveDataProvider;
use addons\TutorPro\common\models\StudentAnswer;
use addons\TutorPro\common\helpers\ConfigHelper;
use addons\TutorPro\common\services\CorrectionService;

/**
 * 拍照批改控制器（前端）
 *
 * Class CorrectionController
 * @package addons\TutorPro\frontend\controllers
 */
class CorrectionController extends BaseController
{
    /**
     * 首页/拍照入口
     *
     * @return string
     */
    public function actionIndex()
    {
        return $this->render('index');
    }

    /**
     * 上传图片进行批改（API接口）
     *
     * @return string JSON响应
     */
    public function actionUpload()
    {
        if (!Yii::$app->request->isPost) {
            return json_encode(['code' => 1, 'msg' => '请求方法错误']);
        }

        $image = Yii::$app->request->post('image');
        $subject = Yii::$app->request->post('subject', 'math');
        $gradeLevel = (int) Yii::$app->request->post('grade_level', 7);
        $studentName = Yii::$app->request->post('student_name', '');

        if (empty($image)) {
            return json_encode(['code' => 1, 'msg' => '请上传图片']);
        }

        $userId = $this->getUserId();
        if (!$userId) {
            return json_encode(['code' => 1, 'msg' => '请先登录']);
        }

        try {
            $correctionService = new CorrectionService();

            // 将图片数据转为标准格式
            $imageData = [
                'data' => $image, // base64 或 URL
            ];

            // 创建任务（写入数据库 + 推入队列）
            $taskId = $correctionService->createTask(
                $userId,
                uniqid('batch_'),
                $imageData,
                $subject,
                $gradeLevel
            );

            return json_encode([
                'code' => 0,
                'msg' => '任务已提交，正在处理中...',
                'data' => [
                    'task_id' => $taskId,
                    'status' => 'queued',
                ],
            ]);

        } catch (\Exception $e) {
            Yii::error('前端上传失败: ' . $e->getMessage());
            return json_encode(['code' => 1, 'msg' => '上传失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 查询任务状态（前端轮询用）
     *
     * @return string JSON响应
     */
    public function actionQueryStatus()
    {
        if (!Yii::$app->request->isPost) {
            return json_encode(['code' => 1, 'msg' => '请求方法错误']);
        }

        $taskId = Yii::$app->request->post('task_id');
        if (empty($taskId)) {
            return json_encode(['code' => 1, 'msg' => '缺少任务ID']);
        }

        try {
            $correctionService = new CorrectionService();
            $result = $correctionService->getTaskResult($taskId, $this->getUserId());

            if (!$result) {
                return json_encode(['code' => 1, 'msg' => '任务不存在']);
            }

            return json_encode([
                'code' => 0,
                'msg' => '查询成功',
                'data' => [
                    'task_id' => $result['task_id'] ?? '',
                    'status' => $result['status'] ?? 'unknown',
                    'results' => $result['results'] ?? [],
                    'created_at' => $result['created_at'] ?? 0,
                ],
            ]);

        } catch (\Exception $e) {
            Yii::error('查询状态失败: ' . $e->getMessage());
            return json_encode(['code' => 1, 'msg' => '查询失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 批改结果页面（直接访问）
     *
     * @param string $taskId
     * @return string
     */
    public function actionResult($taskId = '')
    {
        if (empty($taskId)) {
            throw new \yii\web\NotFoundHttpException('任务ID不能为空');
        }

        $correctionService = new CorrectionService();
        $result = $correctionService->getTaskResult($taskId, $this->getUserId());

        return $this->render('result', [
            'task_id' => $taskId,
            'result' => $result ?: [],
        ]);
    }

    /**
     * 测试 task_160 修复效果
     * 访问：/correction/test-fix
     */
    public function actionTestFix()
    {
        $taskId = 'task_1778835895_6008';
        $userId = $this->getUserId();
        
        $correctionService = new CorrectionService();
        $result = $correctionService->getTaskResult($taskId, $userId);
        
        if (!$result) {
            return '任务不存在';
        }
        
        $results = $result['results'] ?? [];
        
        $html = '<h2>测试 task_160 修复效果</h2>';
        $html .= '<p>任务ID: ' . $taskId . '</p>';
        $html .= '<p>状态: ' . ($result['status'] ?? 'N/A') . '</p>';
        
        // 检查 slots
        if (isset($results['slots'])) {
            $html .= '<h3>slots (' . count($results['slots']) . ' 个)</h3>';
            $html .= '<table border="1" cellpadding="5">';
            $html .= '<tr><th>索引</th><th>num</th><th>stem</th><th>correct_answer</th><th>student_answer</th><th>预期 correct_answer</th><th>匹配</th></tr>';
            
            $expected = [0 => '780', 1 => '790', 2 => '595', 3 => '630'];
            
            foreach ($results['slots'] as $i => $slot) {
                $num = $slot['num'] ?? $slot['question_id'] ?? $i;
                $stem = mb_substr($slot['stem'] ?? '', 0, 40);
                $correct = $slot['correct_answer'] ?? 'N/A';
                $student = $slot['student_answer'] ?? 'N/A';
                $exp = $expected[$i] ?? 'N/A';
                $match = ($correct === $exp) ? '<span style="color:green">✓</span>' : '<span style="color:red">✗</span>';
                
                $html .= "<tr><td>$i</td><td>$num</td><td>$stem</td><td>$correct</td><td>$student</td><td>$exp</td><td>$match</td></tr>";
            }
            $html .= '</table>';
        }
        
        // 检查 questions (legacy format)
        if (isset($results['questions'])) {
            $html .= '<h3>questions (' . count($results['questions']) . ' 个)</h3>';
            $html .= '<table border="1" cellpadding="5">';
            $html .= '<tr><th>索引</th><th>num</th><th>stem</th><th>correct_answer</th><th>student_answer</th></tr>';
            
            foreach ($results['questions'] as $i => $q) {
                $num = $q['num'] ?? $q['question_id'] ?? $i;
                $stem = mb_substr($q['stem'] ?? '', 0, 40);
                $correct = $q['correct_answer'] ?? 'N/A';
                $student = $q['student_answer'] ?? 'N/A';
                
                $html .= "<tr><td>$i</td><td>$num</td><td>$stem</td><td>$correct</td><td>$student</td></tr>";
            }
            $html .= '</table>';
        }
        
        $html .= '<p><a href="/">返回首页</a></p>';
        
        return $html;
    }
    
    /**
     * 任务166测试页 - 对比基准任务和测试任务
     * 访问：/tutor-pro/correction/test-task-166
     */
    public function actionTestTask166()
    {
        // 两个任务的task_id
        $benchmarkTaskId = 'task_1778835895_6008';  // 基准（正确的）
        $testTaskId = 'task_1778986484_2626';         // 任务166
        
        $correctionService = new CorrectionService();
        $userId = $this->getUserId();
        
        // 获取基准任务结果
        $benchmarkResult = $correctionService->getTaskResult($benchmarkTaskId, $userId);
        
        // 获取测试任务结果
        $testResult = $correctionService->getTaskResult($testTaskId, $userId);
        
        // 渲染专用视图
        return $this->render('task166_test', [
            'benchmark_task_id' => $benchmarkTaskId,
            'test_task_id' => $testTaskId,
            'benchmark_result' => $benchmarkResult,
            'test_result' => $testResult,
        ]);
    }
    
    /**
     * 历史记录
     *
     * @return string
     */
    public function actionHistory()
    {
        $userId = $this->getUserId();

        // 从数据库查询批改任务记录
        try {
            $tableName = 'rf_addon_tutor_task';
            if (!Yii::$app->db->getTableSchema($tableName)) {
                $tableName = '{{%addon_tutor_task}}';
            }

            $tasks = Yii::$app->db->createCommand(
                "SELECT task_id, subject, grade_level, status, created_at, updated_at, error_message
                 FROM $tableName
                 WHERE user_id = :user_id
                 ORDER BY created_at DESC"
            )->bindValue(':user_id', $userId)->queryAll();

        } catch (\Exception $e) {
            Yii::error('查询历史记录失败: ' . $e->getMessage());
            $tasks = [];
        }

        return $this->render('history', [
            'tasks' => $tasks,
        ]);
    }

    /**
     * 调用AI进行批改（异步触发）
     *
     * @param int $id
     * @return mixed
     */
    public function actionProcess($id)
    {
        $model = StudentAnswer::findOne($id);

        if (!$model) {
            return json_encode(['code' => 1, 'msg' => '记录不存在']);
        }

        try {
            $correctionService = new CorrectionService();
            $userId = $this->getUserId();

            // 从数据库读取图片数据
            $imageData = [
                'data' => $model->image_url,
            ];

            // 创建任务并推入队列
            $taskId = $correctionService->createTask(
                $userId,
                'batch_' . $model->id,
                $imageData,
                'math', // 默认数学
                7       // 默认七年级
            );

            return json_encode([
                'code' => 0,
                'msg' => '批改任务已提交',
                'data' => [
                    'task_id' => $taskId,
                ],
            ]);

        } catch (\Exception $e) {
            Yii::error('批改处理失败: ' . $e->getMessage());
            return json_encode(['code' => 1, 'msg' => '批改失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 获取用户ID（从session或cookie）
     */
    protected function getUserId()
    {
        // 优先从session获取
        if (Yii::$app->user && Yii::$app->user->id) {
            return Yii::$app->user->id;
        }

        // 从cookie获取（兼容未登录场景）
        $identity = Yii::$app->request->cookies->getValue('tutor_identity');
        if ($identity) {
            return (int) $identity;
        }

        return 0;
    }

    /**
     * 对比任务166和167
     */
    public function actionCompare166167()
    {
        return $this->render('compare_166_167');
    }
}
