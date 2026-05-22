<?php

namespace api\modules\v1\controllers\tutor;

use api\controllers\OnAuthController;
use Yii;
use common\helpers\ResultHelper;
use addons\TutorPro\common\services\QianfanService;

/**
 * 教师AI功能 API
 *
 * Class TeacherController
 * @package api\modules\v1\controllers\tutor
 */
class TeacherController extends OnAuthController
{
    public $modelClass = '';

    /**
     * 无需登录验证的方法
     */
    protected $authOptional = [
        'lesson-plan-generate',
        'lesson-plan-upload-material',
        'lesson-plan-generate-ppt',
        'generate-ppt',
        'lesson-plan-refine',
        'lesson-plan-export',
        'lesson-plan-list',
        'lesson-plan-detail',
        'exam-compose',
        'question-generate',
        'questions',
        'question-detail',
        'question-parse',
        'question-update',
        'question-delete',
        'question-batch-delete',
        'exam-save',
        'exam-push',
        'report-view',
        'report-generate',
    ];

    /**
     * 显式声明 REST 动作映射
     * DELETE /teacher/questions/{id}  → actionDelete($id)
     * PUT   /teacher/questions/{id}  → actionUpdate($id)
     * @return array
     */
    public function actions()
    {
        $actions = parent::actions();
        unset($actions['delete'], $actions['update']);
        return $actions;
    }

    /**
     * 自定义路由映射
     * @return array
     */
    public function verbs()
    {
        $verbs = parent::verbs();
        $verbs['lesson-plan-generate'] = ['POST'];
        $verbs['lesson-plan-upload-material'] = ['POST'];
        $verbs['lesson-plan-generate-ppt'] = ['POST'];
        $verbs['lesson-plan-refine'] = ['POST'];
        $verbs['lesson-plan-export'] = ['POST'];
        $verbs['lesson-plan-list'] = ['GET'];
        $verbs['lesson-plan-detail'] = ['GET'];
        $verbs['exam-compose'] = ['POST'];
        $verbs['question-generate'] = ['POST'];
        $verbs['questions'] = ['GET'];
        $verbs['question-detail'] = ['GET'];
        $verbs['question-parse'] = ['POST'];
        $verbs['question-batch-delete'] = ['POST'];
        $verbs['exam-save'] = ['POST'];
        $verbs['exam-push'] = ['POST'];
        $verbs['exam-list'] = ['GET'];
        $verbs['exam-view'] = ['GET'];
        $verbs['exam-delete'] = ['POST'];
        $verbs['report-view'] = ['GET'];
        $verbs['report-generate'] = ['POST'];
        return $verbs;
    }

    /**
     * 删除题目
     * DELETE /v1/teacher/questions/{id}
     */
    public function actionDelete($id)
    {
        $db = Yii::$app->db;
        if ($db->getTableSchema('rf_addon_tutor_question') === null) {
            return ResultHelper::json(404, '题目表不存在');
        }

        $rows = $db->createCommand()
            ->update('rf_addon_tutor_question', [
                'status'     => 'deleted',
                'updated_at' => time(),
            ], ['id' => (int) $id])
            ->execute();

        if ($rows === 0) {
            return ResultHelper::json(404, '题目不存在');
        }

        return ResultHelper::json(200, '删除成功');
    }

    /**
     * 批量删除题目
     *
     * POST /v1/teacher/question/batch-delete
     * Body: { ids: [1, 2, 3] }
     */
    public function actionBatchDelete()
    {
        $post = Yii::$app->request->post();
        $ids = $post['ids'] ?? [];

        if (empty($ids) || !is_array($ids)) {
            return ResultHelper::json(422, '请选择要删除的题目');
        }

        $db = Yii::$app->db;
        if ($db->getTableSchema('rf_addon_tutor_question') === null) {
            return ResultHelper::json(404, '题目表不存在');
        }

        // 转换为整数数组
        $ids = array_map('intval', array_filter($ids));
        if (empty($ids)) {
            return ResultHelper::json(422, '请选择要删除的题目');
        }

        $idsStr = implode(',', $ids);
        $rows = $db->createCommand()->update(
            'rf_addon_tutor_question',
            [
                'status'     => 'deleted',
                'updated_at' => time(),
            ],
            "id IN ($idsStr)"
        )->execute();

        return ResultHelper::json(200, "成功删除 {$rows} 道题目");
    }

    /**
     * 更新题目
     * PUT /v1/teacher/questions/{id}
     */
    public function actionUpdate($id)
    {
        $post = Yii::$app->request->post();

        if (empty($post['question_text'])) {
            return ResultHelper::json(422, '题目内容不能为空');
        }

        $db = Yii::$app->db;
        if ($db->getTableSchema('rf_addon_tutor_question') === null) {
            return ResultHelper::json(404, '题目表不存在');
        }

        $updateData = [
            'question_text'  => trim($post['question_text']),
            'subject'         => trim($post['subject'] ?? ''),
            'grade_level'    => trim($post['grade_level'] ?? ''),
            'question_type'  => trim($post['question_type'] ?? 'choice'),
            'difficulty'     => intval($post['difficulty'] ?? 3),
            'answer'         => trim($post['answer'] ?? ''),
            'analysis'       => trim($post['analysis'] ?? ''),
            'knowledge_points' => !empty($post['knowledge_points']) ? json_encode($post['knowledge_points'], JSON_UNESCAPED_UNICODE) : null,
            'options'        => !empty($post['options']) ? json_encode($post['options'], JSON_UNESCAPED_UNICODE) : null,
            'updated_at'     => time(),
        ];
        if (isset($post['status'])) {
            $updateData['status'] = $post['status'];
        }

        $rows = $db->createCommand()
            ->update('rf_addon_tutor_question', $updateData, ['id' => (int) $id])
            ->execute();

        if ($rows === 0) {
            return ResultHelper::json(404, '题目不存在或无变更');
        }

        return ResultHelper::json(200, '更新成功');
    }

    /**
     * 生成教案（接入千帆大模型）
     *
     * POST /v1/teacher/lesson-plan/generate
     * Body: { topic, extra_text? }
     * 注意：subject 和 gradeLevel 从当前登录教师的资料中获取
     */
    public function actionLessonPlanGenerate()
    {
        $post = Yii::$app->request->post();

        $topic     = trim($post['topic'] ?? '');
        $extraText = trim($post['extra_text'] ?? '');

        if (empty($topic)) {
            return ResultHelper::json(422, '请输入课题名称');
        }

        // 从数据库获取当前登录教师的科目和年级
        $userId = Yii::$app->user->id;
        $teacher = Yii::$app->db->createCommand('
            SELECT t.subjects, t.grade_level, t.name, t.id as teacher_id
            FROM {{%addon_tutor_teacher}} t
            WHERE t.user_id = :userId
            LIMIT 1
        ', [':userId' => $userId])->queryOne();

        if (!$teacher) {
            $subject    = 'math';
            $gradeLevel = '初一';
            $teacherId  = 0;
            Yii::warning("未找到教师资料，使用默认值", __METHOD__);
        } else {
            $subject    = $teacher['subjects'] ?? 'math';
            $gradeLevel = $this->convertGradeToChinese($teacher['grade_level'] ?? '');
            $teacherId  = $teacher['teacher_id'] ?? 0;
            Yii::info("教案生成使用教师资料：subject={$subject}, gradeLevel={$gradeLevel}, teacher={$teacher['name']}", __METHOD__);
        }

        // 优先使用千帆大模型生成
        try {
            $service = new QianfanService();
            $data = $service->generateLessonPlan($topic, $subject, $gradeLevel, 45, $extraText);
            
            // 保存教案到数据库
            $this->saveLessonPlan($teacherId, $topic, $data, $subject, $gradeLevel);
            
            return ResultHelper::json(200, '教案生成成功', $data);
        } catch (\Exception $e) {
            Yii::warning('千帆生成教案失败，降级为模板生成：' . $e->getMessage(), __METHOD__);
        }

        // 降级：使用模板生成
        $data = $this->generateLessonPlanContent($topic, $subject, $gradeLevel, 1, 'basic', $extraText);
        $data['ai_generated'] = false;
        
        // 保存教案到数据库
        $this->saveLessonPlan($teacherId, $topic, $data, $subject, $gradeLevel);
        
        return ResultHelper::json(200, '教案生成成功', $data);
    }

    /**
     * 上传教案参考图片，OCR识别后返回文本
     *
     * POST /v1/teacher/lesson-plan/upload-material
     * FormData: image (图片文件)
     */
    public function actionLessonPlanUploadMaterial()
    {
        $file = \yii\web\UploadedFile::getInstanceByName('image');
        if (!$file) {
            return ResultHelper::json(422, '请上传图片文件');
        }

        // 检查文件类型
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp'];
        if (!in_array($file->type, $allowedTypes)) {
            return ResultHelper::json(422, '仅支持 JPG/PNG/GIF/WEBP/BMP 格式');
        }

        // 读取图片并转为 base64
        $imageData = file_get_contents($file->tempName);
        if ($imageData === false) {
            return ResultHelper::json(500, '读取图片失败');
        }
        $base64Image = base64_encode($imageData);

        // 调用百度 OCR
        $ocrText = '';
        try {
            $ocrText = $this->callBaiduOcr($base64Image);
        } catch (\Exception $e) {
            Yii::warning('OCR识别失败: ' . $e->getMessage(), __METHOD__);
            // OCR失败时，告知前端但不阻断流程
            return ResultHelper::json(200, 'OCR识别失败，请手动输入', [
                'ocr_text'  => '',
                'ocr_error' => $e->getMessage(),
            ]);
        }

        return ResultHelper::json(200, 'ok', [
            'ocr_text' => $ocrText,
        ]);
    }

    /**
     * 调用百度通用文字识别 OCR
     *
     * @param string $base64Image
     * @return string 识别出的文本
     * @throws \Exception
     */
    private function callBaiduOcr(string $base64Image): string
    {
        // 从配置表读取 access_token，或临时获取
        $accessToken = $this->getBaiduAccessToken();

        $url = 'https://aip.baidubce.com/rest/2.0/ocr/v1/general_basic?access_token=' . $accessToken;

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['image' => $base64Image]));
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        $response = curl_exec($ch);
        $errno = curl_errno($ch);
        curl_close($ch);

        if ($errno) {
            throw new \Exception('OCR 请求失败: curl error ' . $errno);
        }

        $result = json_decode($response, true);
        if (isset($result['error_code'])) {
            throw new \Exception('OCR 错误: ' . ($result['error_msg'] ?? 'unknown'));
        }

        // 拼接所有识别行
        $lines = array_column($result['words_result'] ?? [], 'words');
        return implode("\n", $lines);
    }

    /**
     * 获取百度 API Access Token（优先读缓存）
     */
    private function getBaiduAccessToken(): string
    {
        // 先从配置表读
        try {
            $db = Yii::$app->db;
            $row = $db->createCommand(
                "SELECT config_value, updated_at FROM rf_addon_tutor_config WHERE config_key = 'baidu_access_token' LIMIT 1"
            )->queryOne();

            if ($row && !empty($row['config_value'])) {
                // 30天内有效
                if (time() - $row['updated_at'] < 86400 * 30) {
                    return $row['config_value'];
                }
            }
        } catch (\Exception $e) {
            // 忽略
        }

        // 重新获取
        $apiKey    = 'f8QLVzfvDK5qQKM4cFr29r1R';
        $secretKey = 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi';

        $url = "https://aip.baidubce.com/oauth/2.0/token?grant_type=client_credentials&client_id={$apiKey}&client_secret={$secretKey}";
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $response = curl_exec($ch);
        curl_close($ch);

        $data = json_decode($response, true);
        if (empty($data['access_token'])) {
            throw new \Exception('获取百度 access_token 失败');
        }

        $token = $data['access_token'];

        // 写回配置表
        try {
            $db = Yii::$app->db;
            $exists = $db->createCommand(
                "SELECT id FROM rf_addon_tutor_config WHERE config_key = 'baidu_access_token' LIMIT 1"
            )->queryScalar();

            if ($exists) {
                $db->createCommand()->update('rf_addon_tutor_config', [
                    'config_value' => $token,
                    'updated_at'   => time(),
                ], ['config_key' => 'baidu_access_token'])->execute();
            } else {
                $db->createCommand()->insert('rf_addon_tutor_config', [
                    'config_key'   => 'baidu_access_token',
                    'config_value' => $token,
                    'created_at'   => time(),
                    'updated_at'   => time(),
                ])->execute();
            }
        } catch (\Exception $e) {
            // 写缓存失败不阻断
        }

        return $token;
    }

    /**
     * 将数字年级转换为中文年级
     *
     * @param mixed $grade 数字年级或中文年级
     * @return string 中文年级
     */
    private function convertGradeToChinese($grade)
    {
        if (empty($grade)) {
            return '初一';
        }

        // 如果已经是中文，直接返回
        if (is_string($grade) && preg_match('/[一二三四五六七八九十]+/', $grade)) {
            return $grade;
        }

        // 数字年级转换
        $gradeMap = [
            1 => '初一', 2 => '初一', 3 => '初一',
            4 => '初二', 5 => '初二', 6 => '初二',
            7 => '初三', 8 => '初三', 9 => '初三',
            10 => '高一', 11 => '高二', 12 => '高三',
            '1' => '初一', '2' => '初一', '3' => '初一',
            '4' => '初二', '5' => '初二', '6' => '初二',
            '7' => '初三', '8' => '初三', '9' => '初三',
            '10' => '高一', '11' => '高二', '12' => '高三',
        ];

        return $gradeMap[intval($grade)] ?? '初一';
    }

    /**
     * 获取教案列表
     *
     * GET /v1/teacher/lesson-plan/list
     * Query: page, page_size
     */
    public function actionLessonPlanList()
    {
        $page      = max(1, (int) Yii::$app->request->get('page', 1));
        $pageSize  = min(100, max(1, (int) Yii::$app->request->get('page_size', 20)));
        $offset    = ($page - 1) * $pageSize;
        
        // 获取当前教师 ID
        $userId = Yii::$app->user->id;
        $teacher = Yii::$app->db->createCommand('
            SELECT id FROM {{%addon_tutor_teacher}} WHERE user_id = :userId LIMIT 1
        ', [':userId' => $userId])->queryOne();
        
        if (!$teacher) {
            return ResultHelper::json(404, '未找到教师信息');
        }
        
        $teacherId = $teacher['id'];
        $table = '{{%addon_tutor_lesson_plan}}';
        
        // 检查表是否存在
        if (Yii::$app->db->getTableSchema($table) === null) {
            return ResultHelper::json(200, 'ok', [
                'items' => [],
                'total' => 0,
                '_hint' => '教案表未初始化',
            ]);
        }
        
        // 查询总数
        $total = Yii::$app->db->createCommand("
            SELECT COUNT(*) FROM $table WHERE teacher_id = :teacherId AND status = 1
        ", [':teacherId' => $teacherId])->queryScalar();
        
        // 查询列表
        $items = Yii::$app->db->createCommand("
            SELECT id, topic, subject, grade_level, duration, content, created_at
            FROM $table
            WHERE teacher_id = :teacherId AND status = 1
            ORDER BY created_at DESC
            LIMIT :offset, :pageSize
        ", [
            ':teacherId' => $teacherId,
            ':offset' => $offset,
            ':pageSize' => $pageSize,
        ])->queryAll();
        
        // 解析 content JSON
        foreach ($items as &$item) {
            if (!empty($item['content'])) {
                $item['content_data'] = json_decode($item['content'], true);
            }
            $item['created_at_formatted'] = date('Y-m-d H:i:s', $item['created_at']);
        }
        
        return ResultHelper::json(200, 'ok', [
            'items' => $items,
            'total' => (int) $total,
            'page' => $page,
            'page_size' => $pageSize,
        ]);
    }

    /**
     * 获取教案详情
     *
     * GET /v1/teacher/lesson-plan/detail
     * Query: id
     */
    public function actionLessonPlanDetail()
    {
        $id = (int) Yii::$app->request->get('id', 0);
        
        if (!$id) {
            return ResultHelper::json(422, '请提供教案 ID');
        }
        
        // 获取当前教师 ID
        $userId = Yii::$app->user->id;
        $teacher = Yii::$app->db->createCommand('
            SELECT id FROM {{%addon_tutor_teacher}} WHERE user_id = :userId LIMIT 1
        ', [':userId' => $userId])->queryOne();
        
        if (!$teacher) {
            return ResultHelper::json(404, '未找到教师信息');
        }
        
        $teacherId = $teacher['id'];
        $table = '{{%addon_tutor_lesson_plan}}';
        
        // 检查表是否存在
        if (Yii::$app->db->getTableSchema($table) === null) {
            return ResultHelper::json(404, '教案表不存在');
        }
        
        // 查询教案
        $lessonPlan = Yii::$app->db->createCommand("
            SELECT id, topic, subject, grade_level, duration, content, created_at, updated_at
            FROM $table
            WHERE id = :id AND teacher_id = :teacherId AND status = 1
        ", [
            ':id' => $id,
            ':teacherId' => $teacherId,
        ])->queryOne();
        
        if (!$lessonPlan) {
            return ResultHelper::json(404, '教案不存在');
        }
        
        // 解析 content JSON
        $contentData = [];
        if (!empty($lessonPlan['content'])) {
            $contentData = json_decode($lessonPlan['content'], true);
        }
        
        return ResultHelper::json(200, 'ok', [
            'id' => $lessonPlan['id'],
            'topic' => $lessonPlan['topic'],
            'subject' => $lessonPlan['subject'],
            'grade_level' => $lessonPlan['grade_level'],
            'duration' => $lessonPlan['duration'],
            'content' => $contentData,
            'created_at' => date('Y-m-d H:i:s', $lessonPlan['created_at']),
            'updated_at' => date('Y-m-d H:i:s', $lessonPlan['updated_at']),
        ]);
    }

    /**
     * 细化教案片段
     *
     * POST /v1/tutor/lesson-plan/refine
     * Body: { section, index, original, requirement, subject, grade_level }
     */
    public function actionLessonPlanRefine()
    {
        $post = Yii::$app->request->post();
        $section = trim($post['section'] ?? '');
        $index = intval($post['index'] ?? -1);
        $original = $post['original'] ?? '';
        $requirement = trim($post['requirement'] ?? '');
        $subject = $post['subject'] ?? 'math';
        $gradeLevel = $post['grade_level'] ?? '初中';

        if (empty($section) || empty($requirement)) {
            return ResultHelper::json(422, '缺少必要参数');
        }

        $subjectMap = [
            'chinese' => '语文', 'math' => '数学', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;
        $gradeLevel = $this->convertGradeToChinese($gradeLevel);

        try {
            $refined = \addons\TutorPro\common\services\QianfanServiceV2::refineSection(
                $section, $original, $requirement, $subject, $gradeLevel
            );

            if (empty($refined)) {
                return ResultHelper::json(500, '细化失败，请重试');
            }

            return ResultHelper::json(200, 'ok', [
                'section' => $section,
                'index' => $index,
                'original' => $original,
                'refined' => $refined,
            ]);
        } catch (\Exception $e) {
            return ResultHelper::json(500, '细化失败: ' . $e->getMessage());
        }
    }

    /**
     * 导出教案（Word格式）
     *
     * POST /v1/tutor/lesson-plan/export
     * Body: { lesson_plan: JSON string }
     */
    public function actionLessonPlanExport()
    {
        $post = Yii::$app->request->post();

        $lessonPlan = null;
        $lessonPlanJson = $post['lesson_plan'] ?? null;
        if ($lessonPlanJson) {
            $lessonPlan = is_string($lessonPlanJson) ? json_decode($lessonPlanJson, true) : $lessonPlanJson;
        }

        if (!$lessonPlan) {
            $rawBody = Yii::$app->request->getRawBody();
            if ($rawBody) {
                $data = json_decode($rawBody, true);
                $lessonPlan = $data['lesson_plan'] ?? $data;
            }
        }

        if (!$lessonPlan || empty($lessonPlan['title'])) {
            return ResultHelper::json(422, '缺少教案数据');
        }

        // 生成 HTML 并以 Word 格式下载
        $controller = new \addons\TutorPro\api\controllers\LessonPlanController('lesson-plan', Yii::$app);
        $html = $controller->generateWordHtml($lessonPlan);

        $title = $lessonPlan['title'] ?? '教案';
        $filename = '教案_' . $title . '_' . date('YmdHis');

        $response = Yii::$app->response;
        $response->format = \yii\web\Response::FORMAT_RAW;
        $response->headers->set('Content-Type', 'application/ms-word');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . urlencode($filename) . '.doc"');
        $response->headers->set('Cache-Control', 'max-age=0');
        $response->content = $html;

        return $response;
    }

    /**
     * 生成教案PPT
     *
     * POST /v1/teacher/lesson-plan/generate-ppt
     * Body: { lesson_plan: array }
     * subject/gradeLevel 直接从 lesson_plan 数据中读取
     */
    public function actionGeneratePpt()
    {
        $post = Yii::$app->request->post();
        $rawBody = Yii::$app->request->getRawBody();

        $lessonPlan = $post['lesson_plan'] ?? null;
        if (empty($lessonPlan) && $rawBody) {
            $data = json_decode($rawBody, true);
            $lessonPlan = $data['lesson_plan'] ?? $data;
        }

        if (empty($lessonPlan)) {
            return ResultHelper::json(422, '请提供教案数据');
        }

        $topic = $lessonPlan['title'] ?? '教案';
        $filename = 'PPT_' . date('YmdHis') . '_' . uniqid();

        // 百度PPT API需要较长等待时间
        set_time_limit(300);

        try {
            $pptxFile = $this->buildPptx($lessonPlan, $filename);

            if (!$pptxFile || !file_exists($pptxFile)) {
                return ResultHelper::json(500, 'PPT生成失败');
            }

            // 移动到 web/uploads/ppt 目录
            $uploadDir = Yii::getAlias('@webroot') . '/uploads/ppt';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $safeName = $filename . '.pptx';
            $destPath = $uploadDir . '/' . $safeName;
            copy($pptxFile, $destPath);
            unlink($pptxFile);

            $downloadUrl = Yii::$app->request->getHostInfo() . '/api/uploads/ppt/' . $safeName;

            return ResultHelper::json(200, 'PPT生成成功', [
                'download_url' => $downloadUrl,
                'file_name' => $safeName,
            ]);

        } catch (\Exception $e) {
            Yii::error('PPT生成异常: ' . $e->getMessage(), __METHOD__);
            return ResultHelper::json(500, 'PPT生成失败: ' . $e->getMessage());
        }
    }

    /**
     * 生成 PPTX 文件（PHP 原生 XML/ZIP 方式）
     */
    protected function buildPptx($lessonPlan, $filename)
    {
        try {
            return \addons\TutorPro\common\services\PptGeneratorService::generate($lessonPlan, $filename);
        } catch (\Exception $e) {
            Yii::error('PPT生成失败: ' . $e->getMessage(), __METHOD__);
            return false;
        }
    }

    protected function removeDir($dir)
    {
        if (!is_dir($dir)) return;
        $items = array_diff(scandir($dir), ['.', '..']);
        foreach ($items as $item) {
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }

    /**
     *
     * POST /v1/teacher/exam/compose
     * Body: { subject, gradeLevel, examName, totalQuestions, difficulty: {easy, medium, hard}, knowledgePoints: [], questionTypes: [] }
     */
    public function actionExamCompose()
    {
        $post = Yii::$app->request->post();

        $subject       = $post['subject'] ?? null;
        $gradeLevel    = $post['gradeLevel'] ?? null;
        $examName      = trim($post['examName'] ?? '');
        $totalQuestions = intval($post['totalQuestions'] ?? 20);
        $difficulty    = $post['difficulty'] ?? ['easy' => 30, 'medium' => 50, 'hard' => 20];
        $knowledgePoints = $post['knowledgePoints'] ?? [];
        $questionTypes  = $post['questionTypes'] ?? ['choice', 'fill', 'solve'];

        if (empty($subject) || empty($gradeLevel)) {
            return ResultHelper::json(422, '请选择科目和年级');
        }

        $data = $this->generateExamContent($subject, $gradeLevel, $examName, $totalQuestions, $difficulty, $knowledgePoints, $questionTypes);

        return ResultHelper::json(200, '组卷成功', $data);
    }

    /**
     * 获取题目列表
     *
     * GET /v1/teacher/questions
     * Query: page, page_size, keyword, subject, grade_level
     */
    public function actionQuestions()
    {
        $page      = max(1, (int) Yii::$app->request->get('page', 1));
        $pageSize  = min(100, max(1, (int) Yii::$app->request->get('page_size', 20)));
        $offset    = ($page - 1) * $pageSize;
        $keyword   = trim(Yii::$app->request->get('keyword', ''));
        $subject   = trim(Yii::$app->request->get('subject', ''));
        $gradeLevel = trim(Yii::$app->request->get('grade_level', ''));

        // 从 rf_addon_tutor_question 表查询（表不存在时返回空）
        $db = Yii::$app->db;
        $tableExists = $db->getTableSchema('rf_addon_tutor_question') !== null;

        if (!$tableExists) {
            // 表未创建时返回模拟数据（供前端调试）
            return ResultHelper::json(200, 'ok', [
                'items' => $this->getMockQuestions($keyword, $subject, $gradeLevel, $pageSize),
                'total' => 3,
                '_hint' => '题目表未初始化，请执行 SQL 创建 rf_addon_tutor_question 表',
            ]);
        }

        $where = ['AND', ['status' => 'active']];
        $params = [];

        if ($keyword !== '') {
            $where[] = ['LIKE', 'question_text', $keyword];
        }
        if ($subject !== '') {
            $where[] = ['subject' => $subject];
        }
        if ($gradeLevel !== '') {
            $where[] = ['grade_level' => $gradeLevel];
        }

        $rows = $db->createCommand("
            SELECT id, subject, grade_level AS gradeLevel, question_text AS questionText,
                   question_type AS questionType, difficulty, answer, analysis,
                   knowledge_points AS knowledgePoints, options, status, created_at
            FROM rf_addon_tutor_question
            WHERE " . ($keyword !== '' ? 'question_text LIKE :kw AND ' : '') . "
                  " . ($subject !== '' ? 'subject = :sub AND ' : '') . "
                  " . ($gradeLevel !== '' ? 'grade_level = :grade AND ' : '') . "
                  status = 'active'
            ORDER BY id DESC
            LIMIT :limit OFFSET :offset
        ", array_merge(
            $keyword !== '' ? [':kw' => "%{$keyword}%"] : [],
            $subject !== '' ? [':sub' => $subject] : [],
            $gradeLevel !== '' ? [':grade' => $gradeLevel] : [],
            [':limit' => $pageSize, ':offset' => $offset]
        ))->queryAll();

        $total = (int) $db->createCommand("
            SELECT COUNT(*) FROM rf_addon_tutor_question
            WHERE " . ($keyword !== '' ? 'question_text LIKE :kw AND ' : '') . "
                  " . ($subject !== '' ? 'subject = :sub AND ' : '') . "
                  " . ($gradeLevel !== '' ? 'grade_level = :grade AND ' : '') . "
                  status = 'active'
        ", array_merge(
            $keyword !== '' ? [':kw' => "%{$keyword}%"] : [],
            $subject !== '' ? [':sub' => $subject] : [],
            $gradeLevel !== '' ? [':grade' => $gradeLevel] : []
        ))->queryScalar();

        // 转换数据格式以匹配前端
        $items = array_map(function ($row) {
            $createdAt = $row['created_at'];
            // created_at 为 int 时间戳时转为可读格式
            if (is_numeric($createdAt) && strlen((string)$createdAt) >= 10) {
                $createdAt = date('Y-m-d H:i:s', (int)$createdAt);
            }
            return [
                'id'             => (int) $row['id'],
                'question_text'  => $row['questionText'],
                'subject'        => $row['subject'],
                'grade_level'    => $row['gradeLevel'],
                'question_type'  => $row['questionType'] ?? 'choice',
                'difficulty'     => (int) ($row['difficulty'] ?? 3),
                'answer'         => $row['answer'] ?? '',
                'analysis'       => $row['analysis'] ?? '',
                'knowledge_points' => is_string($row['knowledgePoints']) ? json_decode($row['knowledgePoints'], true) : ($row['knowledgePoints'] ?? []),
                'options'        => is_string($row['options']) ? json_decode($row['options'], true) : ($row['options'] ?? null),
                'status'         => $row['status'] ?? 'active',
                'created_at'     => $createdAt,
            ];
        }, $rows);

        return ResultHelper::json(200, 'ok', [
            'items' => $items,
            'total' => (int) $total,
        ]);
    }

    /**
     * 获取题目详情
     *
     * GET /v1/teacher/question/detail?id={id}
     */
    public function actionQuestionDetail()
    {
        $id = (int) Yii::$app->request->get('id', 0);

        if ($id <= 0) {
            return ResultHelper::json(422, '请提供题目ID');
        }

        $db = Yii::$app->db;
        if ($db->getTableSchema('rf_addon_tutor_question') === null) {
            return ResultHelper::json(404, '题目表不存在');
        }

        $row = $db->createCommand("
            SELECT id, subject, grade_level AS gradeLevel, question_text AS questionText,
                   question_type AS questionType, difficulty, answer, analysis,
                   knowledge_points AS knowledgePoints, options, status, created_at
            FROM rf_addon_tutor_question
            WHERE id = :id
            LIMIT 1
        ", [':id' => $id])->queryOne();

        if (!$row) {
            return ResultHelper::json(404, '题目不存在');
        }

        $createdAt = $row['created_at'];
        if (is_numeric($createdAt) && strlen((string)$createdAt) >= 10) {
            $createdAt = date('Y-m-d H:i:s', (int)$createdAt);
        }

        $result = [
            'id'             => (int) $row['id'],
            'question_text'  => $row['questionText'],
            'subject'        => $row['subject'],
            'grade_level'    => $row['gradeLevel'],
            'question_type'  => $row['questionType'] ?? 'choice',
            'difficulty'     => (int) ($row['difficulty'] ?? 3),
            'answer'         => $row['answer'] ?? '',
            'analysis'       => $row['analysis'] ?? '',
            'knowledge_points' => is_string($row['knowledgePoints']) ? json_decode($row['knowledgePoints'], true) : ($row['knowledgePoints'] ?? []),
            'options'        => is_string($row['options']) ? json_decode($row['options'], true) : ($row['options'] ?? null),
            'status'         => $row['status'] ?? 'active',
            'created_at'     => $createdAt,
        ];

        return ResultHelper::json(200, 'ok', $result);
    }

    /**
     * 解析文档生成题目（文件上传）
     *
     * POST /v1/teacher/question/parse
     * FormData: file (docx/pdf/图片), mode (single/batch), subject, grade_level
     */
    public function actionQuestionParse()
    {
        $files = \yii\web\UploadedFile::getInstancesByName('file');

        if (empty($files)) {
            $singleFile = \yii\web\UploadedFile::getInstanceByName('file');
            if ($singleFile) {
                $files = [$singleFile];
            }
        }

        $post       = Yii::$app->request->post();
        $mode       = $post['mode'] ?? 'single';
        $subject    = trim($post['subject'] ?? 'math');
        $gradeLevel = trim($post['grade_level'] ?? '');

        if (empty($files)) {
            return ResultHelper::json(422, '请上传文件');
        }

        // 模拟AI解析文档生成题目（真实场景调用OCR+LLM服务）
        $questions = $this->generateQuestionsFromDoc($files[0], $subject, $gradeLevel, $mode);

        return ResultHelper::json(200, '解析成功', [
            'questions' => $questions,
            'count'     => count($questions),
        ]);
    }

    // ============================================================
    // 私有辅助方法
    // ============================================================

    /**
     * 生成教案内容（模拟AI）
     */
    private function generateLessonPlanContent($topic, $subject, $gradeLevel, $duration, $studentLevel, $customObjectives)
    {
        $subjectMap = [
            'chinese'  => '语文',
            'math'     => '数学',
            'english'  => '英语',
            'physics'  => '物理',
            'chemistry' => '化学',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;

        $levelLabels = [
            'basic'        => '基础',
            'intermediate' => '中等',
            'advanced'     => '提高',
        ];
        $levelLabel = $levelLabels[$studentLevel] ?? '基础';

        // 根据科目生成不同内容
        if ($subject === 'math') {
            $objectives = $customObjectives
                ? explode("\n", $customObjectives)
                : [
                    "理解{$topic}的基本概念",
                    "掌握{$topic}的解题方法",
                    "能够运用{$topic}解决实际问题",
                ];
            $contents = [
                ['title' => '情境导入', 'description' => "通过生活中的实际问题引入{$topic}，激发学生学习兴趣。"],
                ['title' => '知识讲解', 'description' => "系统讲解{$topic}的定义、定理和公式，渗透数学思想方法。"],
                ['title' => '例题演示', 'description' => "选取2-3道典型例题，展示解题思路和规范书写格式。"],
                ['title' => '课堂练习', 'description' => "学生独立完成练习题，教师巡视指导，及时纠错。"],
                ['title' => '归纳小结', 'description' => "回顾本节核心知识点，构建知识框架图。"],
            ];
            $exercises = [
                "基础题：练习{$topic}基本运算 3-5 题",
                "提高题：综合运用{$topic}解决问题 2 题",
            ];
            $homework = [
                "完成课后习题 P" . rand(30, 80) . " 第 1-8 题",
                "整理本节笔记并完成知识框图",
            ];
        } elseif ($subject === 'chinese') {
            $objectives = $customObjectives
                ? explode("\n", $customObjectives)
                : [
                    "准确理解{$topic}的主题和情感",
                    "掌握{$topic}的写作特点和表达方式",
                    "能够有感情地朗读课文并背诵精彩段落",
                ];
            $contents = [
                ['title' => '导入新课', 'description' => "播放与{$topic}相关的音频或视频，创设情境，引入课题。"],
                ['title' => '初读感知', 'description' => "学生自由朗读课文，圈画生字词，感知文章大意。"],
                ['title' => '精读品析', 'description' => "抓住重点段落和关键语句，体会作者情感，品味语言特色。"],
                ['title' => '拓展延伸', 'description' => "联系生活实际，引导学生进行读写迁移训练。"],
                ['title' => '课堂小结', 'description' => "梳理本课所学，完成学习卡片。"],
            ];
            $exercises = [
                "有感情地朗读课文，思考课后习题",
                "摘抄课文中你喜欢的优美语句",
            ];
            $homework = [
                "完成课后练习题",
                "撰写一篇与{$topic}主题相关的小短文",
            ];
        } else {
            $objectives = $customObjectives
                ? explode("\n", $customObjectives)
                : [
                    "掌握{$topic}的基础知识和基本技能",
                    "能够运用所学知识进行分析和应用",
                ];
            $contents = [
                ['title' => '问题导入', 'description' => "提出与{$topic}相关的问题，引发思考。"],
                ['title' => '新知探究', 'description' => "教师讲解与学生探究相结合，突破重难点。"],
                ['title' => '实践应用', 'description' => "通过练习和实验巩固所学知识。"],
                ['title' => '总结提升', 'description' => "梳理知识点，形成知识网络。"],
            ];
            $exercises = ["完成练习册 P" . rand(10, 30) . " 相关习题"];
            $homework = ["复习本节内容，预习下节内容"];
        }

        return [
            'title'      => "{$subjectName} - {$topic} 教案",
            'subject'    => $subjectName,
            'gradeLevel' => $gradeLevel,
            'duration'   => $duration,
            'level'      => $levelLabel,
            'objectives' => $objectives,
            'contents'   => $contents,
            'exercises'  => $exercises,
            'homework'   => $homework,
        ];
    }

    /**
     * 生成试卷内容（模拟AI）
     */
    private function generateExamContent($subject, $gradeLevel, $examName, $totalQuestions, $difficulty, $knowledgePoints, $questionTypes)
    {
        $subjectMap = [
            'chinese'  => '语文',
            'math'     => '数学',
            'english'  => '英语',
            'physics'  => '物理',
            'chemistry' => '化学',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;
        $name = $examName ?: "{$gradeLevel}{$subjectName}单元测试";

        $sections = [];
        $totalScore = 0;

        // 选择题
        if (in_array('choice', $questionTypes)) {
            $choiceCount = max(1, round($totalQuestions * 0.3));
            $choiceScore = $choiceCount * 3;
            $totalScore += $choiceScore;
            $questions = [];
            for ($i = 0; $i < $choiceCount; $i++) {
                $questions[] = [
                    'type'   => 'choice',
                    'text'   => $this->getMockQuestionText($subject, 'choice', $i),
                    'answer' => chr(65 + rand(0, 3)),
                    'choices' => $this->getMockChoices($subject),
                ];
            }
            $sections[] = [
                'title'    => '一、选择题',
                'score'    => $choiceScore,
                'questions'=> $questions,
            ];
        }

        // 填空题
        if (in_array('fill', $questionTypes)) {
            $fillCount = max(1, round($totalQuestions * 0.25));
            $fillScore = $fillCount * 4;
            $totalScore += $fillScore;
            $questions = [];
            for ($i = 0; $i < $fillCount; $i++) {
                $questions[] = [
                    'type'  => 'fill',
                    'text'  => $this->getMockQuestionText($subject, 'fill', $i),
                    'answer'=> $this->getMockFillAnswer($subject),
                ];
            }
            $sections[] = [
                'title'    => '二、填空题',
                'score'    => $fillScore,
                'questions'=> $questions,
            ];
        }

        // 判断题
        if (in_array('judge', $questionTypes)) {
            $judgeCount = max(1, round($totalQuestions * 0.15));
            $judgeScore = $judgeCount * 2;
            $totalScore += $judgeScore;
            $questions = [];
            for ($i = 0; $i < $judgeCount; $i++) {
                $questions[] = [
                    'type'  => 'judge',
                    'text'  => $this->getMockQuestionText($subject, 'judge', $i),
                    'answer'=> rand(0, 1) ? '正确' : '错误',
                ];
            }
            $sections[] = [
                'title'    => '三、判断题',
                'score'    => $judgeScore,
                'questions'=> $questions,
            ];
        }

        // 解答题
        if (in_array('solve', $questionTypes)) {
            $solveCount = max(1, round($totalQuestions * 0.3));
            $solveScore = $totalQuestions * 4 - array_sum(array_column(array_filter($sections, fn($s) => $s['title'] !== '三、判断题'), 'score'));
            $solveScore = max($solveScore, 20);
            $totalScore += $solveScore;
            $questions = [];
            for ($i = 0; $i < $solveCount; $i++) {
                $questions[] = [
                    'type'  => 'solve',
                    'text'  => $this->getMockQuestionText($subject, 'solve', $i),
                    'answer'=> $this->getMockSolveAnswer($subject),
                ];
            }
            $sections[] = [
                'title'    => '四、解答题',
                'score'    => $solveScore,
                'questions'=> $questions,
            ];
        }

        // 确保总分合理
        $totalScore = max($totalScore, 100);

        return [
            'name'        => $name,
            'subject'     => $subjectName,
            'gradeLevel'  => $gradeLevel,
            'totalScore'  => $totalScore,
            'difficulty'  => $difficulty,
            'sections'    => $sections,
        ];
    }

    /**
     * 生成模拟题目文本
     */
    private function getMockQuestionText($subject, $type, $index)
    {
        $texts = [
            'math' => [
                'choice' => [
                    "下列哪个是二元一次方程？",
                    "若 x² - 5x + 6 = 0，则 x 的值为？",
                    "点 P(3, -2) 到 x 轴的距离是？",
                    "已知正比例函数 y = kx，k > 0，则该函数图像在第几象限？",
                ],
                'fill' => [
                    "方程 x² - 9 = 0 的解为 x = ______。",
                    "等腰三角形两腰相等，两 ______ 也相等。",
                    "函数 y = 2x + 1 的图像与 y 轴交于点 (0, ______)。",
                ],
                'judge' => [
                    "所有的偶数都是合数。",
                    "两点之间线段最短。",
                    "垂直于同一条直线的两条直线互相平行。",
                ],
                'solve' => [
                    "解方程：x² - 5x + 6 = 0",
                    "已知关于 x 的方程 x² - (k+1)x + k = 0 有两个相等的实数根，求 k 的值。",
                    "某班级购买甲、乙两种奖品，已知甲种奖品每件10元，乙种奖品每件8元，共购买20件，用去170元。问甲、乙两种奖品各买了几件？",
                ],
            ],
            'chinese' => [
                'choice' => [
                    "《背影》作者是？",
                    "下列词语中没有错别字的一项是？",
                ],
                'fill' => [
                    "春风又______江南岸，明月何时照我还。",
                ],
                'judge' => [
                    "《骆驼祥子》是鲁迅的作品。",
                ],
                'solve' => [
                    "阅读短文，回答问题。",
                ],
            ],
        ];

        $subjectTexts = $texts[$subject] ?? $texts['math'];
        $typeTexts = $subjectTexts[$type] ?? $subjectTexts['choice'];
        return $typeTexts[$index % count($typeTexts)];
    }

    /**
     * 生成选择题选项
     */
    private function getMockChoices($subject)
    {
        if ($subject === 'math') {
            return ['A. x+1=0', 'B. x²+1=0', 'C. x+y=1', 'D. x³=8'];
        }
        return ['A. 选项一', 'B. 选项二', 'C. 选项三', 'D. 选项四'];
    }

    /**
     * 生成填空题答案
     */
    private function getMockFillAnswer($subject)
    {
        $answers = [
            'math'     => rand(1, 10),
            'chinese'  => '绿',
            'english'  => 'usually',
        ];
        return (string) ($answers[$subject] ?? '答案');
    }

    /**
     * 生成解答题答案
     */
    private function getMockSolveAnswer($subject)
    {
        return "解：\n（1）\n（2）\n答：……";
    }

    /**
     * 模拟从文档生成题目
     */
    private function generateQuestionsFromDoc($file, $subject, $gradeLevel, $mode)
    {
        // 模拟AI从文档中解析出题目
        $questions = [];
        $count = $mode === 'batch' ? rand(5, 10) : rand(2, 5);

        for ($i = 0; $i < $count; $i++) {
            $questions[] = [
                'id'           => 'q_' . time() . '_' . $i,
                'question_text' => "【生成题目】根据文档内容，第 " . ($i + 1) . " 题：" . $this->getMockQuestionText($subject, 'choice', $i),
                'subject'       => $subject,
                'grade_level'   => $gradeLevel,
                'question_type' => ['choice', 'fill', 'solve'][rand(0, 2)],
                'difficulty'    => rand(1, 5),
                'answer'        => '',
                'knowledge_points' => [],
            ];
        }

        return $questions;
    }

    /**
     * 返回模拟题目列表（表未创建时使用）
     */
    private function getMockQuestions($keyword, $subject, $gradeLevel, $limit)
    {
        $mockList = [
            [
                'id'            => 1,
                'question_text' => '计算：1 + 2 + 3 + ... + 100 = ?',
                'subject'       => 'math',
                'grade_level'   => 7,
                'question_type' => 'solve',
                'difficulty'    => 2,
                'answer'        => '5050',
                'analysis'      => '等差数列求和公式：(首项+末项)×项数÷2',
                'knowledge_points' => ['等差数列', '求和公式'],
                'status'        => 'active',
                'created_at'    => date('Y-m-d H:i:s'),
            ],
            [
                'id'            => 2,
                'question_text' => '阅读理解：阅读下列短文，回答问题...',
                'subject'       => 'chinese',
                'grade_level'   => 8,
                'question_type' => 'choice',
                'difficulty'    => 3,
                'answer'        => 'A',
                'analysis'      => '从文章第2段可知...',
                'knowledge_points' => ['阅读理解', '概括中心'],
                'status'        => 'active',
                'created_at'    => date('Y-m-d H:i:s'),
            ],
            [
                'id'            => 3,
                'question_text' => '完形填空：Once upon a time, there was a...',
                'subject'       => 'english',
                'grade_level'   => 9,
                'question_type' => 'fill',
                'difficulty'    => 4,
                'answer'        => 'beautiful',
                'analysis'      => '根据上下文语境...',
                'knowledge_points' => ['完形填空', '词汇辨析'],
                'status'        => 'active',
                'created_at'    => date('Y-m-d H:i:s'),
            ],
        ];

        // 简单过滤
        $result = $mockList;
        if ($keyword !== '') {
            $result = array_filter($result, fn($q) => stripos($q['question_text'], $keyword) !== false);
        }
        if ($subject !== '') {
            $result = array_filter($result, fn($q) => $q['subject'] === $subject);
        }

        return array_slice(array_values($result), 0, $limit);
    }

    /**
     * 保存教案到数据库
     *
     * @param int $teacherId 教师 ID
     * @param string $topic 课题名称
     * @param array $data 教案数据
     * @param string $subject 科目
     * @param string $gradeLevel 年级
     * @return int 教案 ID
     */
    private function saveLessonPlan($teacherId, $topic, $data, $subject, $gradeLevel)
    {
        try {
            Yii::info("saveLessonPlan 开始: teacherId={$teacherId}, topic={$topic}", __METHOD__);
            $db = Yii::$app->db;
            $tableName = $db->tablePrefix . 'addon_tutor_lesson_plan';
            Yii::info("saveLessonPlan 表名: {$tableName}", __METHOD__);
            
            // 检查表是否存在
            $schema = $db->getTableSchema($tableName);
            if ($schema === null) {
                Yii::warning('教案表不存在，跳过保存', __METHOD__);
                return 0;
            }
            
            // 构建教案内容 JSON
            $content = [
                'title' => $data['title'] ?? ($subject . '-' . $topic . ' 教案'),
                'subject' => $data['subject'] ?? $subject,
                'gradeLevel' => $data['gradeLevel'] ?? $gradeLevel,
                'duration' => $data['duration'] ?? 1,
                'objectives' => $data['objectives'] ?? [],
                'contents' => $data['contents'] ?? [],
                'exercises' => $data['exercises'] ?? [],
                'homework' => $data['homework'] ?? [],
                'ai_generated' => $data['ai_generated'] ?? true,
                'created_at' => date('Y-m-d H:i:s'),
            ];
            
            $now = time();
            
            // 检查是否已存在相同课题的教案（同一教师、相同课题）
            $existing = $db->createCommand("
                SELECT id FROM $tableName 
                WHERE teacher_id = :teacherId AND topic = :topic AND status = 1 
                ORDER BY created_at DESC LIMIT 1
            ", [':teacherId' => $teacherId, ':topic' => $topic])->queryScalar();
            
            if ($existing) {
                // 更新现有教案
                $db->createCommand()->update($tableName, [
                    'content' => json_encode($content, JSON_UNESCAPED_UNICODE),
                    'subject' => $subject,
                    'grade_level' => $gradeLevel,
                    'updated_at' => $now,
                ], ['id' => $existing])->execute();
                
                Yii::info("更新教案：id={$existing}, topic={$topic}", __METHOD__);
                return (int) $existing;
            } else {
                // 插入新教案
                $id = $db->createCommand()->insert($tableName, [
                    'teacher_id' => $teacherId,
                    'topic' => $topic,
                    'subject' => $subject,
                    'grade_level' => $gradeLevel,
                    'duration' => $content['duration'],
                    'content' => json_encode($content, JSON_UNESCAPED_UNICODE),
                    'status' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->getInsertID();
                
                Yii::info("插入教案：id={$id}, topic={$topic}", __METHOD__);
                return $id;
            }
            
        } catch (\Exception $e) {
            Yii::error('保存教案失败：' . $e->getMessage(), __METHOD__);
            return 0;
        }
    }

    /**
     * AI生成题目
     *
     * POST /v1/teacher/question/generate
     * Body: { subject, grade_level, chapter, count, difficulty }
     */
    public function actionQuestionGenerate()
    {
        $post = Yii::$app->request->post();
        
        $subject     = trim($post['subject'] ?? '');
        $gradeLevel  = trim($post['grade_level'] ?? '');
        $chapter     = trim($post['chapter'] ?? '');
        $count       = max(1, min(50, intval($post['count'] ?? 10)));
        $difficulty  = max(1, min(5, intval($post['difficulty'] ?? 3)));
        
        if (empty($subject) || empty($gradeLevel)) {
            return ResultHelper::json(422, '请选择科目和年级');
        }
        
        // 调用 AI 生成题目（使用百度千帆）
        try {
            $result = \addons\TutorPro\common\services\QianfanServiceV2::generateQuestions($subject, $gradeLevel, $count, $difficulty, $chapter);
        } catch (\Exception $e) {
            Yii::error('千帆生成题目失败: ' . $e->getMessage(), __METHOD__);
            return ResultHelper::json(500, 'AI 生成题目失败：' . $e->getMessage());
        }
        
        // 调试：写入文件
        file_put_contents('/tmp/question-generate-debug.log', date('Y-m-d H:i:s') . " subject=$subject gradeLevel=$gradeLevel\n", FILE_APPEND);
        file_put_contents('/tmp/question-generate-debug.log', "result type=" . gettype($result) . " count=" . (is_array($result) ? count($result) : 'N/A') . "\n", FILE_APPEND);
        file_put_contents('/tmp/question-generate-debug.log', "result keys=" . (is_array($result) ? implode(',', array_keys($result)) : 'N/A') . "\n", FILE_APPEND);
        if (is_array($result) && isset($result['questions'])) {
            file_put_contents('/tmp/question-generate-debug.log', "questions count=" . count($result['questions']) . "\n", FILE_APPEND);
            file_put_contents('/tmp/question-generate-debug.log', "first question keys=" . implode(',', array_keys($result['questions'][0] ?? [])) . "\n", FILE_APPEND);
        }
        file_put_contents('/tmp/question-generate-debug.log', "---\n", FILE_APPEND);
        
        // 检查 AI 是否返回了有效结果
        if (empty($result)) {
            Yii::error('AI 生成题目返回空结果，subject=' . $subject . ', gradeLevel=' . $gradeLevel . ', chapter=' . $chapter, __METHOD__);
            return ResultHelper::json(500, 'AI 生成题目失败，请检查 API 配置或稍后重试');
        }
        
        $questions = $result['questions'] ?? [];
        Yii::info('AI 返回的 questions 数组长度: ' . count($questions), __METHOD__);
        Yii::info('AI 返回的 questions 内容: ' . json_encode($questions, JSON_UNESCAPED_UNICODE), __METHOD__);
        
        // 如果 AI 返回了 questions 但为空，说明 AI 没有生成任何题目
        if (empty($questions) && isset($result['questions'])) {
            Yii::warning('AI 返回了空 questions 数组，原始返回: ' . json_encode($result, JSON_UNESCAPED_UNICODE), __METHOD__);
            return ResultHelper::json(500, 'AI 未生成任何题目，请检查知识点设置或重试');
        }
        
        // 验证和修复题目
        $validQuestions = [];
        $duplicateCount = 0;
        $invalidCount = 0;
        
        // 获取现有题目文本用于去重
        $existingTexts = \addons\TutorPro\common\models\Question::find()->select('question_text')->asArray()->column();
        
        foreach ($questions as $qData) {
            $type = $qData['type'] ?? 'choice';
            $text = $qData['text'] ?? $qData['stem'] ?? $qData['title'] ?? '';
            $answer = $qData['answer'] ?? '';
            
            Yii::info('处理题目: type=' . $type . ', text=' . mb_substr($text, 0, 50) . ', answer=' . $answer, __METHOD__);
            
            // 过滤：题干为空或太短的题目
            if (empty($text) || mb_strlen($text) < 3) {
                $invalidCount++;
                Yii::info('跳过：题干为空或太短', __METHOD__);
                continue;
            }
            
            // 过滤：选择题必须有4个选项
            if ($type === 'choice') {
                $options = $qData['options'] ?? null;
                if (empty($options) || !is_array($options) || count($options) !== 4) {
                    if (is_array($options) && count($options) > 0) {
                        $defaultOptions = [
                            ['id' => 'A', 'label' => 'A', 'content' => '选项A'],
                            ['id' => 'B', 'label' => 'B', 'content' => '选项B'],
                            ['id' => 'C', 'label' => 'C', 'content' => '选项C'],
                            ['id' => 'D', 'label' => 'D', 'content' => '选项D'],
                        ];
                        foreach ($options as $opt) {
                            if (isset($opt['id']) && isset($defaultOptions[$opt['id']])) {
                                $defaultOptions[$opt['id']] = $opt;
                            }
                        }
                        $options = array_values($defaultOptions);
                    } else {
                        $invalidCount++;
                        continue;
                    }
                }
            }
            
            // 去重检查
            $normalizedText = trim(mb_ereg_replace('[\s]+', ' ', $text));
            $isDuplicate = false;
            foreach ($existingTexts as $existingText) {
                $normalizedExisting = trim(mb_ereg_replace('[\s]+', ' ', $existingText));
                if (similar_text($normalizedText, $normalizedExisting, $percent) && $percent > 90) {
                    $isDuplicate = true;
                    break;
                }
            }
            if ($isDuplicate) {
                $duplicateCount++;
                continue;
            }
            
            $validQuestions[] = [
                'question_text' => $text,
                'question_type' => $type,
                'difficulty'    => $qData['difficulty'] ?? $difficulty,
                'answer'        => $answer,
                'analysis'      => $qData['analysis'] ?? '略',
                'knowledge_points' => [$chapter ?: $subject],
                'options'       => $options ?? null,
            ];
            
            $existingTexts[] = $text;
        }
        
        Yii::info('过滤完成: valid=' . count($validQuestions) . ', duplicate=' . $duplicateCount . ', invalid=' . $invalidCount, __METHOD__);
        
        // 调试：写入文件
        file_put_contents('/tmp/question-generate-debug.log', "validCount=" . count($validQuestions) . " duplicate=$duplicateCount invalid=$invalidCount\n", FILE_APPEND);
        file_put_contents('/tmp/question-generate-debug.log', "validQuestions keys=" . (count($validQuestions) > 0 ? implode(',', array_keys($validQuestions[0])) : 'empty') . "\n", FILE_APPEND);
        
        // 保存题目到数据库
        $db = Yii::$app->db;
        $tableExists = $db->getTableSchema('rf_addon_tutor_question') !== null;
        
        $savedCount = 0;
        $insertErrors = [];
        if ($tableExists) {
            foreach ($validQuestions as $q) {
                $cmd = $db->createCommand()->insert('rf_addon_tutor_question', [
                    'question_text'   => $q['question_text'],
                    'subject'        => $subject,
                    'grade_level'    => $gradeLevel,
                    'question_type'  => $q['question_type'],
                    'difficulty'     => $q['difficulty'],
                    'answer'         => $q['answer'],
                    'analysis'       => $q['analysis'] ?: '略',
                    'knowledge_points' => json_encode($q['knowledge_points'], JSON_UNESCAPED_UNICODE),
                    'options'        => !empty($q['options']) ? json_encode($q['options'], JSON_UNESCAPED_UNICODE) : null,
                ]);
                $success = $cmd->execute();
                if ($success) {
                    $savedCount++;
                } else {
                    $lastErr = $db->getLastInsertID();
                    $insertErrors[] = 'Failed to insert: ' . mb_substr($q['question_text'], 0, 50);
                    Yii::error('题目插入失败: ' . mb_substr($q['question_text'], 0, 50) . ', SQL: ' . $cmd->sql, __METHOD__);
                }
            }
        }
        if (!empty($insertErrors)) {
            Yii::error('题目插入错误汇总: ' . json_encode($insertErrors, JSON_UNESCAPED_UNICODE), __METHOD__);
        }
        
        // 调试：写入保存结果
        file_put_contents('/tmp/question-generate-debug.log', "savedCount=$savedCount\n", FILE_APPEND);
        file_put_contents('/tmp/question-generate-debug.log', "count returned=" . ($savedCount ?: count($validQuestions)) . "\n", FILE_APPEND);
        file_put_contents('/tmp/question-generate-debug.log', "---\n", FILE_APPEND);
        
        // 返回成功结果
        return ResultHelper::json(200, '生成成功', [
            'count' => $savedCount ?: count($validQuestions),
            'questions' => $validQuestions
        ]);
    }
    
    /**
     * 生成模拟题目（按科目和年级）
     */
    private function generateMockQuestionsForGrade($subject, $gradeLevel, $chapter, $count, $difficulty)
    {
        $questions = [];
        
        $typeCounts = [
            'choice' => max(1, intval($count * 0.3)),
            'fill'    => max(1, intval($count * 0.3)),
            'solve'   => $count - intval($count * 0.3) - intval($count * 0.3),
        ];
        
        // 生成选择题
        for ($i = 0; $i < $typeCounts['choice']; $i++) {
            $questions[] = [
                'question_text' => $this->genQuestionText($subject, 'choice', $chapter, $i),
                'question_type' => 'choice',
                'difficulty'    => $difficulty,
                'answer'        => chr(65 + rand(0, 3)),
                'analysis'      => '略',
                'knowledge_points' => [$chapter ?: $subject],
            ];
        }
        
        // 生成填空题
        for ($i = 0; $i < $typeCounts['fill']; $i++) {
            $questions[] = [
                'question_text' => $this->genQuestionText($subject, 'fill', $chapter, $i),
                'question_type' => 'fill',
                'difficulty'    => $difficulty,
                'answer'        => '答案',
                'analysis'      => '略',
                'knowledge_points' => [$chapter ?: $subject],
            ];
        }
        
        // 生成解答题
        for ($i = 0; $i < $typeCounts['solve']; $i++) {
            $questions[] = [
                'question_text' => $this->genQuestionText($subject, 'solve', $chapter, $i),
                'question_type' => 'solve',
                'difficulty'    => $difficulty,
                'answer'        => '略',
                'analysis'      => '略',
                'knowledge_points' => [$chapter ?: $subject],
            ];
        }
        
        return $questions;
    }
    
    /**
     * 生成题目文本
     */
    private function genQuestionText($subject, $type, $chapter, $index)
    {
        $chapterName = $chapter ?: '本章节';
        
        if ($subject === 'math') {
            if ($type === 'choice') {
                $texts = [
                    "下列哪个是{$chapterName}的基本概念？",
                    "若 x = " . ($index + 2) . "，则 2x + 1 = ？",
                    "下列哪个图形是{$chapterName}？",
                ];
                return $texts[$index % count($texts)];
            } elseif ($type === 'fill') {
                return "{$chapterName}中，x + " . ($index + 1) . " = 10，则 x = ______。";
            } else {
                return "计算：（" . ($index + 1) . " + 2) × 3 = ?";
            }
        } elseif ($subject === 'chinese') {
            if ($type === 'choice') {
                return "《{$chapterName}》的作者是？";
            } elseif ($type === 'fill') {
                return "《{$chapterName}》中，'______，______'。";
            } else {
                return "阅读理解：关于《{$chapterName}》...";
            }
        } elseif ($subject === 'english') {
            if ($type === 'choice') {
                return "What is the correct translation of '{$chapterName}'?";
            } elseif ($type === 'fill') {
                return "Fill in the blank: I ______ (be) a student.";
            } else {
                return "Translate: {$chapterName}";
            }
        } else {
            return "【{$type}】{$chapterName} 第 " . ($index + 1) . " 题";
        }
    }

    /**
     * 保存试卷
     *
     * POST /v1/teacher/exam-save
     * Body: { name, subject, grade_level, questions, student_ids }
     */
    public function actionExamSave()
    {
        $post = Yii::$app->request->post();

        $name       = trim($post['name'] ?? '');
        $subject    = trim($post['subject'] ?? '');
        $gradeLevel = trim($post['grade_level'] ?? '');
        $questions  = $post['questions'] ?? [];
        $studentIds = $post['student_ids'] ?? [];

        if (empty($name)) {
            return ResultHelper::json(422, '请输入试卷名称');
        }
        if (empty($questions)) {
            return ResultHelper::json(422, '试卷题目不能为空');
        }

        $db = Yii::$app->db;
        $tableName = $db->tablePrefix . 'addon_tutor_exam';

        // 检查表是否存在
        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(500, '试卷表不存在，请先执行SQL初始化');
        }

        $teacherId = $this->getTeacherId();
        $now = time();

        // 插入试卷
        $db->createCommand()->insert($tableName, [
            'teacher_id'     => $teacherId,
            'name'           => $name,
            'subject'        => $subject,
            'grade_level'    => $gradeLevel,
            'questions'      => json_encode($questions, JSON_UNESCAPED_UNICODE),
            'question_count' => count($questions),
            'status'         => 1,
            'created_at'     => $now,
            'updated_at'     => $now,
        ])->execute();

        $examId = $db->getLastInsertID();

        return ResultHelper::json(200, '试卷保存成功', [
            'exam_id'        => (int) $examId,
            'question_count' => count($questions),
        ]);
    }

    /**
     * 推送试卷给学生
     *
     * POST /v1/teacher/exam-push
     * Body: { exam_id, student_ids }
     */
    public function actionExamPush()
    {
        $post = Yii::$app->request->post();

        $examId     = intval($post['exam_id'] ?? 0);
        $studentIds = $post['student_ids'] ?? [];

        if ($examId <= 0) {
            return ResultHelper::json(422, '请提供试卷ID');
        }
        if (empty($studentIds) || !is_array($studentIds)) {
            return ResultHelper::json(422, '请选择要推送的学生');
        }

        $db = Yii::$app->db;
        $recordTable = $db->tablePrefix . 'addon_tutor_exam_record';

        // 检查表是否存在
        if ($db->getTableSchema($recordTable) === null) {
            return ResultHelper::json(500, '推送记录表不存在，请先执行SQL初始化');
        }

        $now = time();
        $pushedCount = 0;

        foreach ($studentIds as $studentId) {
            $studentId = intval($studentId);
            if ($studentId <= 0) continue;

            // 检查是否已推送过（避免重复）
            $exists = $db->createCommand("
                SELECT id FROM $recordTable 
                WHERE exam_id = :examId AND student_id = :studentId 
                LIMIT 1
            ", [':examId' => $examId, ':studentId' => $studentId])->queryScalar();

            if (!$exists) {
                $db->createCommand()->insert($recordTable, [
                    'exam_id'     => $examId,
                    'student_id'  => $studentId,
                    'status'      => 'pending',
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ])->execute();
                $pushedCount++;
            }
        }

        return ResultHelper::json(200, '推送成功', [
            'pushed_count' => $pushedCount,
        ]);
    }

    /**
     * 获取试卷列表
     *
     * GET /v1/teacher/exam/list
     * Query: page, page_size
     */
    public function actionExamList()
    {
        $page     = max(1, (int) Yii::$app->request->get('page', 1));
        $pageSize = min(100, max(1, (int) Yii::$app->request->get('page_size', 20)));
        $offset   = ($page - 1) * $pageSize;

        $db = Yii::$app->db;
        $tableName = $db->tablePrefix . 'addon_tutor_exam';

        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(200, 'ok', [
                'items' => [],
                'total' => 0,
            ]);
        }

        $teacherId = $this->getTeacherId();

        $rows = $db->createCommand("
            SELECT id, name, subject, grade_level, question_count, status,
                   questions,
                   FROM_UNIXTIME(created_at, '%Y-%m-%d %H:%i') AS created_at,
                   FROM_UNIXTIME(updated_at, '%Y-%m-%d %H:%i') AS updated_at
            FROM $tableName
            WHERE teacher_id = :teacherId
            ORDER BY id DESC
            LIMIT :limit OFFSET :offset
        ", [':teacherId' => $teacherId, ':limit' => $pageSize, ':offset' => $offset])->queryAll();

        // 解析 questions JSON 字段
        foreach ($rows as &$row) {
            if (!empty($row['questions']) && is_string($row['questions'])) {
                $row['questions'] = json_decode($row['questions'], true) ?: [];
            }
        }
        unset($row);

        $total = (int) $db->createCommand("
            SELECT COUNT(*) FROM $tableName WHERE teacher_id = :teacherId
        ", [':teacherId' => $teacherId])->queryScalar();

        // 查询每张试卷的推送记录数
        $recordTable = $db->tablePrefix . 'addon_tutor_exam_record';
        if ($db->getTableSchema($recordTable) !== null) {
            foreach ($rows as &$row) {
                $pushedCount = (int) $db->createCommand("
                    SELECT COUNT(*) FROM $recordTable WHERE exam_id = :examId
                ", [':examId' => $row['id']])->queryScalar();
                $row['pushed_count'] = $pushedCount;
            }
            unset($row);
        }

        return ResultHelper::json(200, 'ok', [
            'items' => $rows,
            'total' => $total,
        ]);
    }

    /**
     * 删除试卷
     *
     * POST /v1/teacher/exam/delete
     * Body: { id }
     */
    public function actionExamDelete()
    {
        $post = Yii::$app->request->post();
        $examId = intval($post['id'] ?? 0);

        if ($examId <= 0) {
            return ResultHelper::json(422, '请提供试卷ID');
        }

        $db = Yii::$app->db;
        $tableName = $db->tablePrefix . 'addon_tutor_exam';

        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(500, '试卷表不存在');
        }

        $teacherId = $this->getTeacherId();

        $db->createCommand("
            DELETE FROM $tableName WHERE id = :examId AND teacher_id = :teacherId
        ", [':examId' => $examId, ':teacherId' => $teacherId])->execute();

        return ResultHelper::json(200, '删除成功');
    }

    /**
     * 获取试卷详情（含完整题目内容）
     *
     * GET /v1/teacher/exam/view?id=1
     */
    public function actionExamView()
    {
        $examId = (int) Yii::$app->request->get('id', 0);

        if ($examId <= 0) {
            return ResultHelper::json(422, '请提供试卷ID');
        }

        $db = Yii::$app->db;
        $tableName = $db->tablePrefix . 'addon_tutor_exam';

        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(500, '试卷表不存在');
        }

        $teacherId = $this->getTeacherId();

        $row = $db->createCommand("
            SELECT id, name, subject, grade_level, question_count, status, questions,
                   FROM_UNIXTIME(created_at, '%Y-%m-%d %H:%i') AS created_at,
                   FROM_UNIXTIME(updated_at, '%Y-%m-%d %H:%i') AS updated_at
            FROM $tableName
            WHERE id = :examId AND teacher_id = :teacherId
            LIMIT 1
        ", [':examId' => $examId, ':teacherId' => $teacherId])->queryOne();

        if (!$row) {
            return ResultHelper::json(404, '试卷不存在');
        }

        // 解析 questions JSON
        if (!empty($row['questions']) && is_string($row['questions'])) {
            $row['questions'] = json_decode($row['questions'], true) ?: [];
        }

        return ResultHelper::json(200, 'ok', $row);
    }

    /**
     * 获取当前教师ID
     */
    private function getTeacherId()
    {
        $userId = Yii::$app->user->id;
        $teacher = Yii::$app->db->createCommand('
            SELECT id FROM {{%addon_tutor_teacher}} WHERE user_id = :userId LIMIT 1
        ', [':userId' => $userId])->queryOne();
        return $teacher ? $teacher['id'] : 0;
    }

    /**
     * 查看学生报告
     *
     * GET /v1/teacher/report-view
     * Query: student_id
     */
    public function actionReportView()
    {
        $studentId = (int) Yii::$app->request->get('student_id', 0);
        
        if ($studentId <= 0) {
            return ResultHelper::json(422, '请提供学生ID');
        }
        
        $db = Yii::$app->db;
        
        // 1. 统计批改次数
        $correctionTable = '{{%addon_tutor_correction}}';
        $totalCorrections = 0;
        if ($db->getTableSchema($correctionTable) !== null) {
            $totalCorrections = (int) $db->createCommand("
                SELECT COUNT(*) FROM {$correctionTable} 
                WHERE student_id = :studentId AND status = 'completed'
            ", [':studentId' => $studentId])->queryScalar();
        }
        
        // 2. 计算正确率
        $accuracy = 0;
        if ($totalCorrections > 0 && $db->getTableSchema($correctionTable) !== null) {
            $avgScore = $db->createCommand("
                SELECT AVG(score) FROM {$correctionTable} 
                WHERE student_id = :studentId AND status = 'completed' AND score > 0
            ", [':studentId' => $studentId])->queryScalar();
            if ($avgScore) {
                $accuracy = round($avgScore, 2);
            }
        }
        
        // 3. 统计错题数量
        $mistakeTable = '{{%addon_tutor_mistake}}';
        $mistakeCount = 0;
        if ($db->getTableSchema($mistakeTable) !== null) {
            $mistakeCount = (int) $db->createCommand("
                SELECT COUNT(*) FROM {$mistakeTable} 
                WHERE student_id = :studentId
            ", [':studentId' => $studentId])->queryScalar();
        }
        
        // 4. 获取薄弱知识点
        $weakPoints = [];
        if ($db->getTableSchema($mistakeTable) !== null) {
            $weakPoints = $db->createCommand("
                SELECT DISTINCT knowledge_point
                FROM {$mistakeTable} 
                WHERE student_id = :studentId AND knowledge_point != ''
                LIMIT 10
            ", [':studentId' => $studentId])->queryColumn();
        }
        
        // 5. 检查是否已有AI分析报告
        $aiAnalysis = null;
        $hasReport = false;
        $reportTable = '{{%addon_tutor_report}}';
        if ($db->getTableSchema($reportTable) !== null) {
            $report = $db->createCommand("
                SELECT analysis_data, created_at FROM {$reportTable}
                WHERE student_id = :studentId
                ORDER BY created_at DESC
                LIMIT 1
            ", [':studentId' => $studentId])->queryOne();
            if ($report) {
                $aiAnalysis = json_decode($report['analysis_data'], true);
                $hasReport = true;
            }
        }

        return ResultHelper::json(200, 'ok', [
            'total_corrections' => $totalCorrections,
            'accuracy' => $accuracy,
            'mistake_count' => $mistakeCount,
            'weak_points' => $weakPoints,
            'ai_analysis' => $aiAnalysis,
            'has_data' => ($totalCorrections > 0 || $mistakeCount > 0),
            'has_report' => $hasReport,
        ]);
    }

    /**
     * 生成学生报告（AI分析）
     *
     * POST /v1/teacher/report-generate
     * Body: { student_id }
     */
    public function actionReportGenerate()
    {
        $post = Yii::$app->request->post();
        $studentId = (int) ($post['student_id'] ?? 0);
        
        if ($studentId <= 0) {
            return ResultHelper::json(422, '请提供学生ID');
        }
        
        $db = Yii::$app->db;
        
        // 获取学生的错题数据
        $mistakeTable = '{{%addon_tutor_mistake}}';
        $mistakes = [];
        if ($db->getTableSchema($mistakeTable) !== null) {
            $mistakes = $db->createCommand("
                SELECT question, wrong_answer, correct_answer, knowledge_point, created_at
                FROM {$mistakeTable} 
                WHERE student_id = :studentId
                ORDER BY created_at DESC
                LIMIT 50
            ", [':studentId' => $studentId])->queryAll();
        }
        
        if (empty($mistakes)) {
            return ResultHelper::json(404, '该学生暂无错题数据，无法生成报告');
        }
        
        // 调用百度AI进行错题分析
        try {
            $qianfan = new QianfanService();
            $analysis = $qianfan->analyzeMistakes($mistakes);
        } catch (\Exception $e) {
            // 如果AI调用失败，使用基础分析
            $analysis = $this->generateBasicAnalysis($mistakes);
        }
        
        // 确保报告表存在
        $reportTable = '{{%addon_tutor_report}}';
        if ($db->getTableSchema($reportTable) === null) {
            $db->createCommand()->createTable($reportTable, [
                'id' => 'pk',
                'student_id' => 'integer NOT NULL',
                'analysis_data' => 'text',
                'created_at' => 'integer NOT NULL',
            ])->execute();
        }
        
        // 保存报告
        $now = time();
        $db->createCommand()->insert($reportTable, [
            'student_id' => $studentId,
            'analysis_data' => json_encode($analysis, JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
        ])->execute();
        
        return ResultHelper::json(200, '报告生成成功', [
            'analysis' => $analysis,
        ]);
    }

    /**
     * 基础分析（AI不可用时的备选方案）
     */
    private function generateBasicAnalysis($mistakes)
    {
        // 统计错误类型
        $errorTypes = [];
        $weakSubjects = [];
        $knowledgePoints = [];
        
        foreach ($mistakes as $m) {
            $kp = $m['knowledge_point'] ?? '';
            if ($kp && !in_array($kp, $knowledgePoints)) {
                $knowledgePoints[] = $kp;
            }
        }
        
        return [
            'summary' => '根据错题数据分析，该学生在以下知识点需要加强：' . implode('、', array_slice($knowledgePoints, 0, 3)),
            'error_types' => [],
            'weak_subjects' => [],
            'improvement_suggestions' => [
                '建议针对薄弱知识点进行专项练习',
                '定期复习错题，巩固基础知识',
            ],
        ];
    }
}
