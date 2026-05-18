<?php

namespace api\modules\v1\controllers\tutor;

use Yii;
use yii\web\Controller;
use common\helpers\ResultHelper;
use addons\TutorPro\common\services\QianfanService;
use addons\TutorPro\common\models\LessonPlan;

/**
 * 教案生成控制器
 */
class LessonPlanController extends Controller
{
    /**
     * 允许无需登录的方法
     */
    public $enableCsrfValidation = false;

    /**
     * 生成教案
     */
    public function actionGenerate()
    {
        $request = Yii::$app->request;

        $topic = $request->post('topic', '');
        $subject = $request->post('subject', 'math');
        $gradeLevel = $request->post('grade_level', '初一');
        $duration = $request->post('duration', 1);
        $extraText = $request->post('extra_text', '');

        if (!$topic) {
            return ResultHelper::json(422, '请输入课题名称');
        }

        // 获取当前教师 ID
        $teacherId = Yii::$app->user->id ?? 0;
        
        // 如果未登录，使用默认教师 ID（管理员账号）
        if ($teacherId <= 0) {
            $teacherId = 1;
        }

        $qianfanService = new QianfanService();

        try {
            // 调用百度千帆生成教案
            $result = $qianfanService->generateLessonPlan($topic, $subject, $gradeLevel, $duration, $extraText);

            // 确保返回格式统一
            $lessonPlan = [
                'title' => $result['title'] ?? $topic,
                'subject' => $result['subject'] ?? $subject,
                'gradeLevel' => $result['gradeLevel'] ?? $gradeLevel,
                'duration' => $result['duration'] ?? $duration,
                'objectives' => $result['objectives'] ?? [],
                'contents' => $result['contents'] ?? [],
                'exercises' => $result['exercises'] ?? [],
                'homework' => $result['homework'] ?? [],
                'ai_generated' => true,
            ];

            // 保存到数据库
            if ($teacherId > 0) {
                $model = new LessonPlan();
                $model->teacher_id = $teacherId;
                $model->topic = $topic;
                $model->subject = $subject;
                $model->grade_level = $gradeLevel;
                $model->duration = $duration;
                $model->content = json_encode($lessonPlan, JSON_UNESCAPED_UNICODE);
                $model->status = 1;
                $model->created_at = time();
                $model->updated_at = time();
                $model->save(false);
                $lessonPlan['id'] = $model->id;
            }

            return ResultHelper::json(200, '生成成功', $lessonPlan);
        } catch (\Exception $e) {
            Yii::error('教案生成失败: ' . $e->getMessage(), __METHOD__);
            // 降级：返回默认模板
            $lessonPlan = $this->getDefaultLessonPlan($topic, $subject, $gradeLevel, $duration);
            return ResultHelper::json(200, '使用默认模板生成', $lessonPlan);
        }
    }

    /**
     * 上传教案参考图片（OCR 识别）
     */
    public function actionUploadMaterial()
    {
        $request = Yii::$app->request;

        // 支持 base64 上传
        $base64Data = $request->post('image_base64', '');
        if ($base64Data) {
            return $this->handleBase64Upload($base64Data);
        }

        // 支持 multipart 上传
        $file = $request->post('image');
        if ($file) {
            return $this->handleFileUpload($file);
        }

        return ResultHelper::json(422, '请上传图片');
    }

    /**
     * 处理 base64 图片上传
     */
    protected function handleBase64Upload($base64Data)
    {
        // 移除 data URI 前缀
        if (preg_match('/^data:image\/(\w+);base64,/', $base64Data, $typeMatches)) {
            $extension = $typeMatches[1];
            $base64Data = substr($base64Data, strpos($base64Data, ',') + 1);
        } else {
            return ResultHelper::json(422, '无效的图片格式');
        }

        $imageData = base64_decode($base64Data);
        if ($imageData === false) {
            return ResultHelper::json(422, '图片 base64 解码失败');
        }

        // 调用 OCR 识别
        $qianfanService = new QianfanService();
        try {
            $ocrText = $qianfanService->recognizeText($base64Data);
            return ResultHelper::json(200, 'success', ['ocr_text' => $ocrText], '识别成功');
        } catch (\Exception $e) {
            Yii::error('OCR 识别失败: ' . $e->getMessage(), __METHOD__);
            return ResultHelper::json(422, '识别失败: ' . $e->getMessage());
        }
    }

    /**
     * 处理文件上传
     */
    protected function handleFileUpload($file)
    {
        // TODO: 实现文件上传到 OSS + 本地
        return ResultHelper::json(200, 'success', ['ocr_text' => ''], '图片上传成功');
    }

    /**
     * 获取教案列表
     */
    public function actionList()
    {
        $request = Yii::$app->request;
        $page = $request->get('page', 1);
        $pageSize = $request->get('page_size', 20);

        $teacherId = Yii::$app->user->id ?? 0;
        
        // 如果未登录，使用默认教师 ID（管理员账号）
        if ($teacherId <= 0) {
            $teacherId = 1;
        }

        $query = LessonPlan::find()
            ->where(['teacher_id' => $teacherId, 'status' => 1])
            ->orderBy(['created_at' => SORT_DESC]);

        $total = $query->count();
        $items = $query->offset(($page - 1) * $pageSize)
            ->limit($pageSize)
            ->all();

        $result = [];
        foreach ($items as $item) {
            $content = json_decode($item->content, true) ?: [];
            $result[] = [
                'id' => $item->id,
                'topic' => $item->topic,
                'subject' => $item->subject,
                'grade_level' => $item->grade_level,
                'duration' => $item->duration,
                'content_data' => $content,
                'created_at' => $item->created_at,
                'created_at_formatted' => date('Y-m-d H:i', $item->created_at),
            ];
        }

        return ResultHelper::json(200, 'success', [
            'items' => $result,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
        ], '获取成功');
    }

    /**
     * 获取教案详情
     */
    public function actionDetail()
    {
        $request = Yii::$app->request;
        $id = $request->get('id', 0);

        if (!$id) {
            return ResultHelper::json(422, '缺少教案 ID');
        }

        $teacherId = Yii::$app->user->id ?? 0;

        $model = LessonPlan::find()
            ->where(['id' => $id, 'teacher_id' => $teacherId, 'status' => 1])
            ->one();

        if (!$model) {
            return ResultHelper::json(422, '教案不存在');
        }

        $content = json_decode($model->content, true) ?: [];
        $content['id'] = $model->id;
        $content['topic'] = $model->topic;
        $content['subject'] = $model->subject;
        $content['grade_level'] = $model->grade_level;
        $content['duration'] = $model->duration;
        $content['created_at'] = $model->created_at;
        $content['updated_at'] = $model->updated_at;

        return ResultHelper::json(200, '获取成功', $content);
    }

    /**
     * 删除教案
     */
    public function actionDelete()
    {
        $request = Yii::$app->request;
        $id = $request->post('id', 0);

        if (!$id) {
            return ResultHelper::json(422, '缺少教案 ID');
        }

        $teacherId = Yii::$app->user->id ?? 0;

        $model = LessonPlan::find()
            ->where(['id' => $id, 'teacher_id' => $teacherId])
            ->one();

        if (!$model) {
            return ResultHelper::json(422, '教案不存在');
        }

        // 软删除：修改状态为 0
        $model->status = 0;
        $model->updated_at = time();
        $model->save(false);

        return ResultHelper::json(200, '删除成功', null);
    }

    /**
     * 导出教案为 Word 或 PPT
     */
    public function actionExport()
    {
        $request = Yii::$app->request;
        $format = $request->get('format', 'docx'); // docx 或 pptx
        
        // 尝试从 POST 获取教案数据（支持 form data 和 JSON）
        $lessonPlan = $request->post('lesson_plan', '');
        
        // 如果 lesson_plan 是字符串（JSON格式），则解码
        if (is_string($lessonPlan) && !empty($lessonPlan)) {
            $decoded = json_decode($lessonPlan, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $lessonPlan = $decoded;
            }
        }
        
        // 如果还是没有数据，尝试从 raw POST 获取 JSON
        if (empty($lessonPlan) || !is_array($lessonPlan)) {
            $rawInput = file_get_contents('php://input');
            if (!empty($rawInput)) {
                $decoded = json_decode($rawInput, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    // 支持两种格式：直接发送教案对象，或 {lesson_plan: {...}}
                    if (isset($decoded['title'])) {
                        $lessonPlan = $decoded;
                    } elseif (isset($decoded['lesson_plan'])) {
                        $lessonPlan = $decoded['lesson_plan'];
                    }
                }
            }
        }
        
        if (empty($lessonPlan) || !is_array($lessonPlan)) {
            return ResultHelper::json(422, '缺少教案数据');
        }
        
        $title = $lessonPlan['title'] ?? '未命名';
        $filename = '教案_' . $title . '_' . date('YmdHis');
        
        if ($format === 'pptx') {
            return $this->exportToPpt($lessonPlan, $filename);
        } else {
            return $this->exportToWord($lessonPlan, $filename);
        }
    }
    
    /**
     * 导出为Word文档
     */
    protected function exportToWord($lessonPlan, $filename)
    {
        $html = $this->generateWordHtml($lessonPlan);
        
        header('Content-Type: application/vnd.ms-word');
        header('Content-Disposition: attachment; filename="' . urlencode($filename) . '.doc"');
        header('Cache-Control: max-age=0');
        echo $html;
        exit;
    }
    
    /**
     * 生成 Word HTML 格式
     */
    protected function generateWordHtml($plan)
    {
        $title = $plan['title'] ?? '教案';
        $subject = $plan['subject'] ?? '';
        $gradeLevel = $plan['gradeLevel'] ?? ($plan['grade_level'] ?? '');
        $duration = $plan['duration'] ?? '';
        
        // 科目映射：英文 -> 中文
        $subjectMap = [
            'math' => '数学', 'chinese' => '语文', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;
        
        $html = '<html xmlns:o="urn:schemas-microsoft-com:office:office"
              xmlns:w="urn:schemas-microsoft-com:office:word"
              xmlns="http://www.w3.org/TR/REC-html40">
<head>
<meta charset="utf-8">
<style>
  @page { margin: 2.54cm; }
  body { font-family: "SimSun", "宋体", serif; font-size: 12pt; line-height: 1.8; }
  h1 { text-align: center; font-size: 22pt; font-weight: bold; margin: 12pt 0; }
  h2 { font-size: 16pt; font-weight: bold; margin: 18pt 0 8pt 0; border-bottom: 1px solid #333; padding-bottom: 4pt; }
  h3 { font-size: 14pt; font-weight: bold; margin: 12pt 0 6pt 0; }
  p { margin: 4pt 0; text-indent: 2em; }
  ul { margin: 4pt 0; padding-left: 2em; }
  li { margin: 2pt 0; }
  table { width: 100%; border-collapse: collapse; margin: 8pt 0; }
  td, th { border: 1px solid #333; padding: 6pt 10pt; text-align: left; vertical-align: top; }
  th { background-color: #f0f0f0; font-weight: bold; }
</style>
</head>
<body>';
        
        // 标题
        $html .= '<h1>' . htmlspecialchars($title) . '</h1>';
        
        // 基本信息
        $html .= '<table><tr>';
        $html .= '<th>科目</th><td>' . htmlspecialchars($subjectName) . '</td>';
        $html .= '<th>年级</th><td>' . htmlspecialchars($gradeLevel) . '</td>';
        $html .= '<th>课时</th><td>' . htmlspecialchars($duration) . ' 课时</td>';
        $html .= '</tr></table>';
        
        // 教学目标
        if (!empty($plan['objectives'])) {
            $html .= '<h2>一、教学目标</h2><ul>';
            foreach ($plan['objectives'] as $obj) {
                $html .= '<li>' . htmlspecialchars($obj) . '</li>';
            }
            $html .= '</ul>';
        }
        
        // 教学重难点
        if (!empty($plan['key_points'])) {
            $html .= '<h2>二、教学重难点</h2>';
            if (!empty($plan['key_points']['key'])) {
                $html .= '<p><strong>重点：</strong>' . htmlspecialchars($plan['key_points']['key']) . '</p>';
            }
            if (!empty($plan['key_points']['difficult'])) {
                $html .= '<p><strong>难点：</strong>' . htmlspecialchars($plan['key_points']['difficult']) . '</p>';
            }
        }
        
        // 教学内容
        if (!empty($plan['contents'])) {
            $html .= '<h2>三、教学过程</h2>';
            foreach ($plan['contents'] as $idx => $content) {
                $html .= '<h3>' . htmlspecialchars($content['title'] ?? '环节 ' . ($idx + 1)) . '</h3>';
                $html .= '<p>' . nl2br(htmlspecialchars($content['description'] ?? '')) . '</p>';
            }
        }
        
        // 课堂练习
        if (!empty($plan['exercises'])) {
            $html .= '<h2>四、课堂练习</h2><ul>';
            foreach ($plan['exercises'] as $ex) {
                $html .= '<li>' . htmlspecialchars($ex) . '</li>';
            }
            $html .= '</ul>';
        }
        
        // 课后作业
        if (!empty($plan['homework'])) {
            $html .= '<h2>五、课后作业</h2><ul>';
            foreach ($plan['homework'] as $hw) {
                $html .= '<li>' . htmlspecialchars($hw) . '</li>';
            }
            $html .= '</ul>';
        }
        
        $html .= '</body></html>';
        return $html;
    }
    
    /**
     * 导出为PPT演示文稿
     */
    protected function exportToPpt($lessonPlan, $filename)
    {
        $pptxFile = $this->generatePptx($lessonPlan, $filename);
        
        if (file_exists($pptxFile)) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.presentationml.presentation');
            header('Content-Disposition: attachment; filename="' . urlencode($filename) . '.pptx"');
            header('Content-Length: ' . filesize($pptxFile));
            header('Cache-Control: max-age=0');
            readfile($pptxFile);
            unlink($pptxFile); // 发送后删除临时文件
            exit;
        } else {
            return ResultHelper::json(500, 'PPT生成失败');
        }
    }
    
    /**
     * 生成PPTX文件（OpenXML格式）
     */
    protected function generatePptx($lessonPlan, $filename)
    {
        $title = $lessonPlan['title'] ?? '教案';
        $subject = $lessonPlan['subject'] ?? '';
        $gradeLevel = $lessonPlan['gradeLevel'] ?? ($lessonPlan['grade_level'] ?? '');
        
        // 科目映射
        $subjectMap = [
            'math' => '数学', 'chinese' => '语文', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;
        
        // 创建临时目录
        $tempDir = sys_get_temp_dir() . '/pptx_' . uniqid();
        mkdir($tempDir, 0777, true);
        
        // 创建必要的子目录
        $dirs = [
            $tempDir . '/_rels',
            $tempDir . '/ppt',
            $tempDir . '/ppt/slides',
            $tempDir . '/ppt/slides/_rels',
            $tempDir . '/ppt/_rels',
        ];
        
        foreach ($dirs as $dir) {
            mkdir($dir, 0777, true);
        }
        
        // 1. [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/>
<Override PartName="/ppt/slides/slide1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>
</Types>';
        file_put_contents($tempDir . '/[Content_Types].xml', $contentTypes);
        
        // 2. _rels/.rels
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="ppt/presentation.xml"/>
</Relationships>';
        file_put_contents($tempDir . '/_rels/.rels', $rels);
        
        // 3. ppt/presentation.xml
        $presentation = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<p:presentation xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">
<p:sldIdLst>
<p:sldId id="256" r:id="rId1"/>
</p:sldIdLst>
<p:sldSz cx="9144000" cy="6858000"/>
</p:presentation>';
        file_put_contents($tempDir . '/ppt/presentation.xml', $presentation);
        
        // 4. ppt/_rels/presentation.xml.rels
        $presRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="slides/slide1.xml"/>
</Relationships>';
        file_put_contents($tempDir . '/ppt/_rels/presentation.xml.rels', $presRels);
        
        // 5. 生成幻灯片1：封面
        $slide1 = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<p:sld xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">
<p:cSld>
<p:spTree>
<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>
<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></a:xfrm></p:grpSpPr>
<p:sp>
<p:nvSpPr><p:cNvPr id="2" name="Title"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr><p:nvPr><p:ph type="ctrTitle"/></p:nvPr></p:nvSpPr>
<p:spPr/>
<p:txBody><a:bodyPr/><a:lstStyle/><a:p><a:r><a:t>' . htmlspecialchars($title) . '</a:t></a:r></a:p></p:txBody>
</p:sp>
<p:sp>
<p:nvSpPr><p:cNvPr id="3" name="Subtitle"/><p:cNvSpPr/><p:nvPr><p:ph type="subTitle"/></p:nvPr></p:nvSpPr>
<p:spPr/>
<p:txBody><a:bodyPr/><a:lstStyle/><a:p><a:r><a:t>' . htmlspecialchars($subjectName . ' - ' . $gradeLevel) . '</a:t></a:r></a:p></p:txBody>
</p:sp>
</p:spTree>
</p:cSld>
</p:sld>';
        file_put_contents($tempDir . '/ppt/slides/slide1.xml', $slide1);
        
        // 打包成ZIP
        $zipFile = sys_get_temp_dir() . '/' . $filename . '.pptx';
        $this->zipDirectory($tempDir, $zipFile);
        
        // 清理临时目录
        $this->removeDirectory($tempDir);
        
        return $zipFile;
    }
    
    /**
     * 递归删除目录
     */
    protected function removeDirectory($dir)
    {
        $title = $plan['title'] ?? '教案';
        $subject = $plan['subject'] ?? '';
        $gradeLevel = $plan['gradeLevel'] ?? ($plan['grade_level'] ?? '');
        $duration = $plan['duration'] ?? '';
        
        // 科目映射：英文 -> 中文
        $subjectMap = [
            'math' => '数学', 'chinese' => '语文', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;

        $html = '<html xmlns:o="urn:schemas-microsoft-com:office:office"
              xmlns:w="urn:schemas-microsoft-com:office:word"
              xmlns="http://www.w3.org/TR/REC-html40">
<head>
<meta charset="utf-8">
<style>
  @page { margin: 2.54cm; }
  body { font-family: "SimSun", "宋体", serif; font-size: 12pt; line-height: 1.8; }
  h1 { text-align: center; font-size: 22pt; font-weight: bold; margin: 12pt 0; }
  h2 { font-size: 16pt; font-weight: bold; margin: 18pt 0 8pt 0; border-bottom: 1px solid #333; padding-bottom: 4pt; }
  h3 { font-size: 14pt; font-weight: bold; margin: 12pt 0 6pt 0; }
  p { margin: 4pt 0; text-indent: 2em; }
  ul { margin: 4pt 0; padding-left: 2em; }
  li { margin: 2pt 0; }
  table { width: 100%; border-collapse: collapse; margin: 8pt 0; }
  td, th { border: 1px solid #333; padding: 6pt 10pt; text-align: left; vertical-align: top; }
  th { background-color: #f0f0f0; font-weight: bold; }
</style>
</head>
<body>';

        // 标题
        $html .= '<h1>' . htmlspecialchars($title) . '</h1>';

        // 基本信息
        $html .= '<table><tr>';
        $html .= '<th>科目</th><td>' . htmlspecialchars($subjectName) . '</td>';
        $html .= '<th>年级</th><td>' . htmlspecialchars($gradeLevel) . '</td>';
        $html .= '<th>课时</th><td>' . htmlspecialchars($duration) . ' 课时</td>';
        $html .= '</tr></table>';

        // 教学目标
        if (!empty($plan['objectives'])) {
            $html .= '<h2>一、教学目标</h2><ul>';
            foreach ($plan['objectives'] as $obj) {
                $html .= '<li>' . htmlspecialchars($obj) . '</li>';
            }
            $html .= '</ul>';
        }

        // 教学重难点
        if (!empty($plan['key_points'])) {
            $html .= '<h2>二、教学重难点</h2>';
            if (!empty($plan['key_points']['key'])) {
                $html .= '<p><strong>重点：</strong>' . htmlspecialchars($plan['key_points']['key']) . '</p>';
            }
            if (!empty($plan['key_points']['difficult'])) {
                $html .= '<p><strong>难点：</strong>' . htmlspecialchars($plan['key_points']['difficult']) . '</p>';
            }
        }

        // 教学内容
        if (!empty($plan['contents'])) {
            $html .= '<h2>三、教学过程</h2>';
            foreach ($plan['contents'] as $idx => $content) {
                $html .= '<h3>' . htmlspecialchars($content['title'] ?? '环节 ' . ($idx + 1)) . '</h3>';
                $html .= '<p>' . nl2br(htmlspecialchars($content['description'] ?? '')) . '</p>';
            }
        }

        // 课堂练习
        if (!empty($plan['exercises'])) {
            $html .= '<h2>四、课堂练习</h2><ul>';
            foreach ($plan['exercises'] as $ex) {
                $html .= '<li>' . htmlspecialchars($ex) . '</li>';
            }
            $html .= '</ul>';
        }

        // 课后作业
        if (!empty($plan['homework'])) {
            $html .= '<h2>五、课后作业</h2><ul>';
            foreach ($plan['homework'] as $hw) {
                $html .= '<li>' . htmlspecialchars($hw) . '</li>';
            }
            $html .= '</ul>';
        }

        $html .= '</body></html>';
        return $html;
    }

    /**
     * 生成 PPT
     */
    public function actionGeneratePpt()
    {
        $request = Yii::$app->request;
        $lessonPlan = $request->post('lesson_plan', []);

        if (!$lessonPlan) {
            return ResultHelper::json(422, '缺少教案数据');
        }

        // TODO: 实现 PPT 生成逻辑
        // 目前返回占位 URL
        return ResultHelper::json(200, 'success', [
            'download_url' => '/api/v1/tutor/lesson-plan/download?format=docx',
            'filename' => '教案_' . ($lessonPlan['title'] ?? '未命名') . '.docx',
        ], 'PPT 生成成功');
    }

    /**
     * 获取默认教案模板（降级用）
     */
    protected function getDefaultLessonPlan($topic, $subject, $gradeLevel, $duration)
    {
        $subjectMap = [
            'chinese' => '语文', 'math' => '数学', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        $subjectName = $subjectMap[$subject] ?? $subject;

        return [
            'title' => "{$subjectName}-{$topic} 教案",
            'subject' => $subjectName,
            'gradeLevel' => $gradeLevel,
            'duration' => $duration,
            'objectives' => [
                "理解{$topic}的基本概念",
                "掌握{$topic}的解题方法",
                "能够运用所学知识解决实际问题"
            ],
            'contents' => [
                [
                    'title' => '导入',
                    'description' => "通过生活实例引入{$topic}的概念，激发学生学习兴趣"
                ],
                [
                    'title' => '新授',
                    'description' => "讲解{$topic}的核心知识点，配合例题演示"
                ],
                [
                    'title' => '练习',
                    'description' => "学生在课堂练习中巩固所学知识，教师及时点评"
                ],
                [
                    'title' => '小结',
                    'description' => "回顾本节重点内容，布置课后作业"
                ]
            ],
            'exercises' => [
                '基础练习题 1-5 题',
                '提高练习题 1-3 题'
            ],
            'homework' => [
                '完成课后习题',
                '整理本节笔记'
            ],
            'ai_generated' => false,
        ];
    }

    // ============================================================
    // Helper methods
    // ============================================================

    protected function success($data = null, $message = 'success')
    {
        return json_encode([
            'code' => 0,
            'msg' => $message,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE);
    }

    protected function error($message = 'error', $code = 1)
    {
        return json_encode([
            'code' => $code,
            'msg' => $message,
            'data' => null,
        ], JSON_UNESCAPED_UNICODE);
    }
    
    /**
     * 打包目录为ZIP
     */
    protected function zipDirectory($source, $destination)
    {
        if (!extension_loaded('zip')) {
            return false;
        }
        
        $zip = new \ZipArchive();
        if (!$zip->open($destination, \ZipArchive::CREATE | \ZipArchive::OVERWRITE)) {
            return false;
        }
        
        $source = str_replace('\\', '/', realpath($source));
        
        if (is_dir($source) === true) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($source),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            
            foreach ($files as $file) {
                $file = str_replace('\\', '/', $file);
                
                $fileName = basename($file);
                if ($fileName === '.' || $fileName === '..') {
                    continue;
                }
                
                $file = realpath($file);
                $file = str_replace('\\', '/', $file);
                $relativePath = str_replace($source . '/', '', $file);
                
                if (is_dir($file) === true) {
                    $zip->addEmptyDir($relativePath);
                } else if (is_file($file) === true) {
                    $zip->addFile($file, $relativePath);
                }
            }
        }
        
        return $zip->close();
    }
}
