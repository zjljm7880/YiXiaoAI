<?php

namespace addons\TutorPro\api\controllers;

use Yii;
use yii\data\ActiveDataProvider;
use addons\TutorPro\common\models\Question;
use addons\TutorPro\common\models\StudentAnswer;
use addons\TutorPro\common\services\CorrectionService;
use addons\TutorPro\common\services\OssService;

/**
 * 拍照批改控制器
 */
class CorrectionController extends BaseController
{
    protected $authMethods = ['upload', 'result', 'batch'];

    /**
     * 上传图片并触发批改
     */
    public function actionUpload()
    {
        $request = Yii::$app->request;

        // 调试日志
        Yii::info('========== 开始处理上传请求 ==========', __METHOD__);
        Yii::info('$_FILES: ' . json_encode($_FILES), __METHOD__);

        // 获取上传的图片
        $files = $_FILES['images'] ?? null;
        if (!$files && isset($_FILES['images'])) {
            $files = ['name' => [$_FILES['images']['name']], 'tmp_name' => [$_FILES['images']['tmp_name']]];
        }

        if (empty($files)) {
            Yii::error('文件为空，$_FILES: ' . json_encode($_FILES), __METHOD__);
            return $this->error('请上传图片');
        }

        $subject = $request->post('subject', 'math');
        $gradeLevel = $request->post('grade_level', 7);
        $userId = Yii::$app->user->id ?? 0;

        // 生成批次ID
        $batchId = 'T' . time() . rand(1000, 9999);

        // 尝试上传图片到OSS，如果OSS未配置则使用本地存储或Base64
        $imageData = []; // 存储图片数据（URL或Base64）

        $ossService = new OssService();
        $ossConfigured = $ossService->isConfigured();
        Yii::info("OSS配置状态: " . ($ossConfigured ? '已配置' : '未配置'), __METHOD__);

        if (is_array($files['name'])) {
            foreach ($files['name'] as $i => $name) {
                $tmpFile = $files['tmp_name'][$i];
                Yii::info("处理文件 $i: $name, tmp: $tmpFile", __METHOD__);

                if ($ossConfigured) {
                    // OSS已配置，上传到OSS
                    $url = $ossService->uploadImage($tmpFile, $name);
                    if ($url) {
                        $imageData[] = ['type' => 'url', 'data' => $url, 'local_path' => $tmpFile];
                    }
                } else {
                    // OSS未配置，保存到本地目录 + 转为Base64
                    if (file_exists($tmpFile)) {
                        $content = file_get_contents($tmpFile);
                        $size = strlen($content);
                        Yii::info("文件大小: $size bytes", __METHOD__);

                        if ($content) {
                            // 保存到本地目录 web/uploads/correction/
                            $extension = pathinfo($name, PATHINFO_EXTENSION) ?: 'jpg';
                            $localFileName = 'correction_task_' . time() . '_' . $i . '.' . $extension;
                            $webroot = Yii::getAlias('@webroot');
                            if (empty($webroot) || strpos($webroot, '@') === 0) {
                                $webroot = '/Users/liujiaming/Sites/localhost/www/YiXiaoAi/web';
                            }
                            $saveDir = rtrim($webroot, '/') . '/uploads/correction';
                            if (!is_dir($saveDir)) {
                                mkdir($saveDir, 0777, true);
                            }
                            $localPath = $saveDir . '/' . $localFileName;
                            file_put_contents($localPath, $content);
                            Yii::info("图片已保存到: $localPath", __METHOD__);

                            // 同时生成 Base64（用于 API 调用）
                            $mimeType = $extension === 'png' ? 'image/png' : 'image/jpeg';
                            $base64 = 'data:' . $mimeType . ';base64,' . base64_encode($content);
                            $imageData[] = [
                                'type' => 'base64',
                                'data' => $base64,
                                'local_path' => $localPath,  // 使用保存后的本地路径，不是临时文件
                            ];
                            Yii::info("Base64长度: " . strlen($base64), __METHOD__);
                        }
                    } else {
                        Yii::error("临时文件不存在: $tmpFile", __METHOD__);
                    }
                }
            }
        } else {
            $tmpFile = $files['tmp_name'];
            $name = $files['name'];

            if ($ossConfigured) {
                $url = $ossService->uploadImage($tmpFile, $name);
                if ($url) {
                    $imageData[] = ['type' => 'url', 'data' => $url, 'local_path' => $tmpFile];
                }
            } else {
                if (file_exists($tmpFile)) {
                    $content = file_get_contents($tmpFile);
                    if ($content) {
                        // 保存到本地目录 web/uploads/correction/
                        $extension = pathinfo($name, PATHINFO_EXTENSION) ?: 'jpg';
                        $localFileName = 'correction_task_' . time() . '_0.' . $extension;
                        $webroot = Yii::getAlias('@webroot');
                        if (empty($webroot) || strpos($webroot, '@') === 0) {
                            $webroot = '/Users/liujiaming/Sites/localhost/www/YiXiaoAi/web';
                        }
                        $saveDir = rtrim($webroot, '/') . '/uploads/correction';
                        if (!is_dir($saveDir)) {
                            mkdir($saveDir, 0777, true);
                        }
                        $localPath = $saveDir . '/' . $localFileName;
                        file_put_contents($localPath, $content);
                        Yii::info("图片已保存到: $localPath", __METHOD__);

                        // 同时生成 Base64（用于 API 调用）
                        $mimeType = $extension === 'png' ? 'image/png' : 'image/jpeg';
                        $base64 = 'data:' . $mimeType . ';base64,' . base64_encode($content);
                        $imageData[] = [
                            'type' => 'base64',
                            'data' => $base64,
                            'local_path' => $localPath,  // 使用保存后的本地路径，不是临时文件
                        ];
                    }
                }
            }
        }

        if (empty($imageData)) {
            Yii::error('图片数据为空', __METHOD__);
            return $this->error('图片上传失败');
        }

        // 调用批改服务
        $correctionService = new CorrectionService();
        $taskId = $correctionService->createTask($userId, $batchId, $imageData, $subject, $gradeLevel);

        Yii::info("任务创建成功: $taskId", __METHOD__);

        // 返回任务ID和状态，前端轮询查询结果
        return $this->success([
            'task_id' => $taskId,
            'batch_id' => $batchId,
            'status' => 'queued',
            'images_count' => count($imageData),
            'message' => '任务已提交，正在处理中...',
        ]);
    }

    /**
     * 查询批改结果
     */
    public function actionResult()
    {
        $taskId = Yii::$app->request->get('task_id');

        if (!$taskId) {
            return $this->error('缺少task_id参数');
        }

        $correctionService = new CorrectionService();
        $result = $correctionService->getTaskResult($taskId, Yii::$app->user->id);

        if (!$result) {
            return $this->error('任务不存在或无权访问');
        }

        return $this->success([
            'task_id' => $result['task_id'],
            'status' => $result['status'],
            'results' => $result['results'] ?? [],
            'created_at' => $result['created_at']
        ]);
    }

    /**
     * 批量批改（教师端）
     */
    public function actionBatch()
    {
        $request = Yii::$app->request;

        // 验证教师权限
        $user = Yii::$app->user->identity;
        if ($user->type != 1) { // 假设 type=1 为教师
            return $this->error('仅教师可以使用批量批改功能');
        }

        $files = $_FILES['images'] ?? null;
        if (empty($files)) {
            return $this->error('请上传图片');
        }

        $mode = $request->post('mode', 'single'); // single 或 batch

        // 上传到OSS
        $ossService = new OssService();
        $imageUrls = [];

        if (is_array($files['name'])) {
            foreach ($files['name'] as $i => $name) {
                $tmpFile = $files['tmp_name'][$i];
                $url = $ossService->uploadImage($tmpFile, $name);
                if ($url) {
                    $imageUrls[] = $url;
                }
            }
        }

        if (empty($imageUrls)) {
            return $this->error('图片上传失败');
        }

        // 创建批量批改任务
        $correctionService = new CorrectionService();
        $batchId = 'B' . time() . rand(1000, 9999);
        $taskId = $correctionService->createBatchTask(Yii::$app->user->id, $batchId, $imageUrls);

        return $this->success([
            'batch_id' => $batchId,
            'task_id' => $taskId,
            'status' => 'queued',
            'estimated_time' => count($imageUrls) * 5 . '秒',
            'callback_url' => Yii::$app->request->hostInfo . '/api/tutor-pro/correction/callback'
        ]);
    }
}
