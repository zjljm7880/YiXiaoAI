<?php

namespace addons\TutorPro\api\modules\v1\controllers;

use Yii;
use addons\TutorPro\common\services\OssService;
use addons\TutorPro\common\services\CorrectionService;

/**
 * Class CorrectionController
 * @package addons\TutorPro\api\modules\v1\controllers
 */
class CorrectionController extends \yii\rest\Controller
{
    /**
     * 不用检验Token的Action
     *
     * @return array
     */
    public function exemptTokens()
    {
        return [];
    }

    /**
     * 行为控制
     *
     * @return array
     */
    public function behaviors()
    {
        $behaviors = parent::behaviors();
        // 关闭认证，供前端直接调试
        $behaviors['authenticator']['optional'] = ['index', 'view', 'upload'];
        return $behaviors;
    }

    /**
     * 返回成功
     */
    protected function success($data = [], $message = '操作成功')
    {
        return [
            'code' => 0,
            'message' => $message,
            'data' => $data
        ];
    }

    /**
     * 返回错误
     */
    protected function apiError($message = '操作失败', $code = 400)
    {
        Yii::$app->response->statusCode = $code;
        return [
            'code' => $code,
            'message' => $message,
            'data' => null
        ];
    }

    /**
     * OPTIONS请求处理
     */
    public function actionOptions()
    {
        Yii::$app->response->statusCode = 200;
        return '';
    }

    /**
     * 上传图片发起批改（支持 FormData 文件上传）
     *
     * @return array
     */
    public function actionUpload()
    {
        $ossService = new OssService();
        $correctionService = new CorrectionService();
        $userId = Yii::$app->user->id ?? 0;
        $subject = Yii::$app->request->post('subject', 'math');
        $gradeLevel = Yii::$app->request->post('grade_level', 1);
        $imagePaths = [];

        // 方式1: FormData 文件上传（images[] 多文件）
        $files = $_FILES;
        if (!empty($files['images'])) {
            $isMultiple = is_array($files['images']['name']);
            
            // 确保本地上传目录存在
            $webRoot = Yii::getAlias('@webroot');
            if (empty($webRoot) || strpos($webRoot, '@') === 0) {
                $webRoot = dirname(Yii::getAlias('@app')) . '/web';
            }
            $uploadDir = rtrim($webRoot, '/') . '/uploads/correction';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            if ($isMultiple) {
                $fileCount = count($files['images']['name']);
                for ($i = 0; $i < $fileCount; $i++) {
                    if ($files['images']['error'][$i] === UPLOAD_ERR_OK) {
                        $originalName = $files['images']['name'][$i];
                        $extension = pathinfo($originalName, PATHINFO_EXTENSION);
                        $fileName = 'correction_task_' . time() . '_' . uniqid() . '_' . $i . '.' . $extension;
                        $localPath = $uploadDir . '/' . $fileName;
                        
                        // 保存到本地（队列 worker 需要本地文件）
                        if (move_uploaded_file($files['images']['tmp_name'][$i], $localPath)) {
                            $relativePath = 'uploads/correction/' . $fileName;
                            $imagePaths[] = $relativePath;
                            
                            // 同时上传到 OSS（备份）
                            $ossService->uploadImage($localPath, $originalName);
                        }
                    }
                }
            } else {
                $originalName = $files['images']['name'];
                $extension = pathinfo($originalName, PATHINFO_EXTENSION);
                $fileName = 'correction_task_' . time() . '_' . uniqid() . '.jpg';
                $localPath = $uploadDir . '/' . $fileName;
                
                // 保存到本地（队列 worker 需要本地文件）
                if (move_uploaded_file($files['images']['tmp_name'], $localPath)) {
                    $relativePath = 'uploads/correction/' . $fileName;
                    $imagePaths[] = $relativePath;
                    
                    // 同时上传到 OSS（备份）
                    $ossService->uploadImage($localPath, $originalName);
                }
            }
        }

        // 方式2: image_url 字符串（逗号分隔多图）
        $imageUrlPost = Yii::$app->request->post('image_url');
        if (!empty($imageUrlPost)) {
            $urls = array_filter(array_map('trim', explode(',', $imageUrlPost)));
            // 对于远程 URL，也尝试下载到本地
            foreach ($urls as $url) {
                $imagePaths[] = $url;
            }
        }

        // 方式3: image_urls 数组
        $imageUrlsPost = Yii::$app->request->post('image_urls');
        if (is_array($imageUrlsPost)) {
            $imagePaths = array_merge($imagePaths, array_filter($imageUrlsPost));
        }

        if (empty($imagePaths)) {
            return $this->apiError('请上传图片', 422);
        }

        // 创建 Redis 缓存任务（异步批改）
        $batchId = 'BATCH_' . uniqid() . '_' . time();
        $taskId = $correctionService->createTask($userId, $batchId, $imagePaths, $subject, $gradeLevel);

        return $this->success([
            'task_id' => $taskId,
            'batch_id' => $batchId,
            'status' => 'processing',
            'image_count' => count($imagePaths),
        ], '提交成功');
    }

    /**
     * 查询批改结果
     *
     * @param int $id task_id 或 id
     * @return array
     */
    public function actionView($id)
    {
        $correctionService = new CorrectionService();
        $userId = Yii::$app->user->id ?? 0;

        // 优先从 Redis 缓存读取（实时任务结果）
        $taskData = $correctionService->getTaskResult($id, $userId);
        if ($taskData) {
            $results = $taskData['results'] ?? [];
            $correctCount = 0;
            foreach ($results as $r) {
                if (!empty($r['is_correct'])) $correctCount++;
            }

            return $this->success([
                'task_id' => $taskData['task_id'],
                'status' => $taskData['status'],
                'details' => $results,
                'summary' => [
                    'correct' => $correctCount,
                    'wrong' => count($results) - $correctCount,
                    'total' => count($results),
                ],
            ]);
        }

        return $this->apiError('记录不存在或无权访问', 404);
    }
}
