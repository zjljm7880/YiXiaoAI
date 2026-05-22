<?php

namespace addons\TutorPro\api\controllers;

use Yii;
use yii\web\Response;
use addons\TutorPro\common\services\QianfanServiceV2;
use addons\TutorPro\common\services\PptGeneratorService;

/**
 * 教师端教案控制器
 */
class LessonPlanController extends BaseController
{
    protected $authMethods = ['generate', 'export'];
    
    /**
     * 生成教案
     */
    public function actionGenerate()
    {
        $request = Yii::$app->request;
        
        $topic = $request->post('topic');        // 课题名称
        $subject = $request->post('subject', 'math');   // 科目
        $gradeLevel = $request->post('grade_level', '');  // 年级（为空则自动获取）
        $duration = $request->post('duration', 1);    // 课时
        $studentLevel = $request->post('student_level', 'intermediate'); // 学生水平
        $objectives = $request->post('objectives', ''); // 教学目标
        
        if (!$topic) {
            return $this->error('请输入课题名称');
        }
        
        // 如果未传年级，自动从当前教师的班级获取
        if (empty($gradeLevel)) {
            $teacherId = Yii::$app->user->id;
            $class = Yii::$app->db->createCommand(
                'SELECT grade FROM rf_addon_tutor_class WHERE teacher_id = :tid LIMIT 1',
                [':tid' => $teacherId]
            )->queryOne();
            if ($class && $class['grade'] > 0) {
                $gradeMap = [
                    1=>'一年级', 2=>'二年级', 3=>'三年级', 4=>'四年级',
                    5=>'五年级', 6=>'六年级',
                    7=>'初一', 8=>'初二', 9=>'初三',
                    10=>'高一', 11=>'高二', 12=>'高三',
                ];
                $gradeLevel = $gradeMap[$class['grade']] ?? '初一';
            } else {
                $gradeLevel = '初一'; // 兜底
            }
        }
        
        // 调用AI生成教案
        $aligenieService = new \addons\TutorPro\common\services\AligenieService();
        
        try {
            $result = $aligenieService->generateLessonPlan($topic, $subject, $gradeLevel, $duration);
            
            // 格式化返回
            $lessonPlan = [
                'title' => $topic,
                'subject' => $subject,
                'grade_level' => $gradeLevel,
                'duration' => $duration,
                'objectives' => $result['objectives'] ?? [],
                'contents' => $result['contents'] ?? [],
                'exercises' => $result['exercises'] ?? [],
                'homework' => $result['homework'] ?? []
            ];
            
            return $this->success($lessonPlan, '生成成功');
        } catch (\Exception $e) {
            // 使用默认模板
            $lessonPlan = $this->getDefaultLessonPlan($topic, $subject, $gradeLevel, $duration);
            return $this->success($lessonPlan, '使用默认模板生成');
        }
    }
    
    /**
     * 获取默认教案模板
     */
    protected function getDefaultLessonPlan($topic, $subject, $gradeLevel, $duration)
    {
        return [
            'title' => $topic,
            'subject' => $subject,
            'grade_level' => $gradeLevel,
            'duration' => $duration,
            'objectives' => [
                '理解' . $topic . '的基本概念',
                '掌握' . $topic . '的解题方法',
                '能够运用所学知识解决实际问题'
            ],
            'contents' => [
                [
                    'title' => '导入',
                    'description' => '通过生活实例引入' . $topic . '的概念，激发学生学习兴趣'
                ],
                [
                    'title' => '新授',
                    'description' => '讲解' . $topic . '的核心知识点，配合例题演示'
                ],
                [
                    'title' => '练习',
                    'description' => '学生在课堂练习中巩固所学知识，教师及时点评'
                ],
                [
                    'title' => '小结',
                    'description' => '回顾本节重点内容，布置课后作业'
                ]
            ],
            'exercises' => [
                '基础练习题 1-5 题',
                '提高练习题 1-3 题'
            ],
            'homework' => [
                '完成课后习题',
                '整理本节笔记'
            ]
        ];
    }
    /**
     * 细化教案片段
     */
    public function actionRefine()
    {
        $request = Yii::$app->request;
        $section = $request->post('section', '');
        $index = intval($request->post('index', -1));
        $original = $request->post('original', '');
        $requirement = $request->post('requirement', '');
        $subject = $request->post('subject', 'math');
        $gradeLevel = $request->post('grade_level', '初中');

        if (empty($section) || empty($requirement)) {
            return $this->error('缺少必要参数');
        }

        if (!QianfanServiceV2::isConfigured()) {
            return $this->error('AI服务未配置');
        }

        try {
            $refined = QianfanServiceV2::refineSection($section, $original, $requirement, $subject, $gradeLevel);

            if (empty($refined)) {
                return $this->error('细化失败，请重试');
            }

            return $this->success([
                'section' => $section,
                'index' => $index,
                'original' => $original,
                'refined' => $refined,
            ]);
        } catch (\Exception $e) {
            return $this->error('细化失败: ' . $e->getMessage());
        }
    }

/**     * 导出教案（Word/PPT）
     */
    public function actionExport()
    {
        // 清除OPcache，确保代码更新生效
        if (function_exists('opcache_reset')) {
            opcache_reset();
        }
        
        $request = Yii::$app->request;
        $format = $request->get('format', 'docx'); // docx 或 pptx
        
        // 支持多种数据输入格式
        $lessonPlan = null;
        
        // 方式1: 从 POST 参数 'lesson_plan' 读取（表单方式）
        $lessonPlanJson = $request->post('lesson_plan');
        if ($lessonPlanJson) {
            $lessonPlan = json_decode($lessonPlanJson, true);
        }
        
        // 方式2: 从原始请求体读取 JSON（直接发送JSON）
        if (!$lessonPlan) {
            $rawBody = $request->getRawBody();
            if ($rawBody) {
                $data = json_decode($rawBody, true);
                if (is_array($data)) {
                    // 如果直接发送整个教案对象
                    if (isset($data['title'])) {
                        $lessonPlan = $data;
                    }
                    // 如果发送 {lesson_plan: {...}}
                    elseif (isset($data['lesson_plan'])) {
                        $lessonPlan = $data['lesson_plan'];
                    }
                }
            }
        }
        
        if (!$lessonPlan) {
            return $this->error('缺少教案数据');
        }
        
        $title = $lessonPlan['title'] ?? '未命名';
        $filename = '教案_' . $title . '_' . date('YmdHis');
        
        if ($format === 'docx') {
            return $this->exportToWord($lessonPlan, $filename);
        } elseif ($format === 'pptx') {
            return $this->exportToPpt($lessonPlan, $filename);
        } else {
            return $this->error('不支持的导出格式');
        }
    }
    
    /**
     * 导出为Word文档
     */
    protected function exportToWord($lessonPlan, $filename)
    {
        // 生成HTML内容
        $html = $this->generateWordHtml($lessonPlan);
        
        // 设置响应
        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;
        $response->headers->set('Content-Type', 'application/ms-word');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . urlencode($filename) . '.doc"');
        $response->headers->set('Cache-Control', 'max-age=0');
        $response->headers->set('X-Debug-File', 'LessonPlanController-v2');
        $response->content = $html;
        
        return $response;
    }
    
    /**
     * 生成Word HTML内容
     */
    public function generateWordHtml($lessonPlan)
    {
        $title = $lessonPlan['title'] ?? '教案';
        $subject = $lessonPlan['subject'] ?? '';
        // 支持两种字段名：gradeLevel (前端) 和 grade_level (后端)
        $gradeLevel = $lessonPlan['gradeLevel'] ?? ($lessonPlan['grade_level'] ?? '');
        $duration = $lessonPlan['duration'] ?? 1;
        // 支持多种字段名
        $objectives = $lessonPlan['objectives'] ?? ($lessonPlan['teaching_objectives'] ?? []);
        $contents = $lessonPlan['contents'] ?? ($lessonPlan['teaching_process'] ?? []);
        $exercises = $lessonPlan['exercises'] ?? ($lessonPlan['exercises'] ?? []);
        $homework = $lessonPlan['homework'] ?? ($lessonPlan['homework'] ?? []);
        
        // 科目映射
        $subjectMap = [
            'math' => '数学',
            'chinese' => '语文',
            'english' => '英语',
            'physics' => '物理',
            'chemistry' => '化学',
            'biology' => '生物',
            '政治' => '政治',
            'history' => '历史',
            'geography' => '地理',
        ];
        // 强制转换subject为小写，确保映射成功
        $subjectKey = strtolower(trim($subject));
        $subjectName = $subjectMap[$subjectKey] ?? $subject;
        
        // 调试输出
        $html = "<!-- Debug: subject='$subject', subjectKey='$subjectKey', subjectName='$subjectName' -->\n";
        $html .= '<head><meta charset="UTF-8"><title>' . htmlspecialchars($title) . '</title>';
        $html .= '<style>body{font-family:"Microsoft YaHei",Arial,sans-serif;line-height:1.6;margin:2cm;}';
        $html .= 'h1{text-align:center;color:#2c3e50;border-bottom:2px solid #3498db;padding-bottom:10px;}';
        $html .= 'h2{color:#34495e;border-left:4px solid #3498db;padding-left:10px;margin-top:20px;}';
        $html .= 'h3{color:#7f8c8d;margin-top:15px;}';
        $html .= 'p{margin:8px 0;}';
        $html .= 'ul{margin:5px 0;}';
        $html .= 'li{margin:5px 0;}';
        $html .= '.meta{background:#ecf0f1;padding:10px;border-radius:5px;margin-bottom:20px;}';
        $html .= '</style></head><body>';
        
        // 标题
        $html .= '<h1>' . htmlspecialchars($title) . '</h1>';
        
        // 元信息
        $html .= '<div class="meta">';
        $html .= '<p><strong>科目：</strong>' . htmlspecialchars($subjectName) . '</p>';
        $html .= '<p><strong>年级：</strong>' . htmlspecialchars($gradeLevel) . '</p>';
        $html .= '<p><strong>课时：</strong>' . htmlspecialchars($duration) . '课时</p>';
        $html .= '</div>';
        
        // 教学目标
        if (!empty($objectives)) {
            $html .= '<h2>一、教学目标</h2><ul>';
            foreach ($objectives as $obj) {
                $html .= '<li>' . htmlspecialchars($obj) . '</li>';
            }
            $html .= '</ul>';
        }
        
        // 教学内容
        if (!empty($contents)) {
            $html .= '<h2>二、教学内容</h2>';
            foreach ($contents as $index => $content) {
                $sectionTitle = is_array($content) ? ($content['title'] ?? '环节' . ($index + 1)) : '环节' . ($index + 1);
                $sectionDesc = is_array($content) ? ($content['description'] ?? '') : '';
                
                $html .= '<h3>' . ($index + 1) . '. ' . htmlspecialchars($sectionTitle) . '</h3>';
                $html .= '<p>' . nl2br(htmlspecialchars($sectionDesc)) . '</p>';
            }
        }
        
        // 课堂练习
        if (!empty($exercises)) {
            $html .= '<h2>三、课堂练习</h2><ul>';
            foreach ($exercises as $ex) {
                $html .= '<li>' . nl2br(htmlspecialchars($ex)) . '</li>';
            }
            $html .= '</ul>';
        }
        
        // 课后作业
        if (!empty($homework)) {
            $html .= '<h2>四、课后作业</h2><ul>';
            foreach ($homework as $hw) {
                $html .= '<li>' . nl2br(htmlspecialchars($hw)) . '</li>';
            }
            $html .= '</ul>';
        }
        
        $html .= '</body></html>';
        
        return $html;
    }
    
    /**
     * 导出为PowerPoint演示文稿
     */
    protected function exportToPpt($lessonPlan, $filename)
    {
        try {
            $pptxFile = PptGeneratorService::generate($lessonPlan, $filename);
        } catch (\Exception $e) {
            return $this->error('PPT生成失败: ' . $e->getMessage());
        }

        if (file_exists($pptxFile)) {
            return Yii::$app->response->sendFile($pptxFile, $filename . '.pptx')->on(Response::EVENT_AFTER_SEND, function() use ($pptxFile) {
                unlink($pptxFile);
            });
        } else {
            return $this->error('PPT生成失败');
        }
    }

    /**
     * 生成PPTX文件（使用 PHPPresentation）
     */
    public function generatePptx($lessonPlan, $filename)
    {
        try {
            return PptGeneratorService::generate($lessonPlan, $filename);
        } catch (\Exception $e) {
            return false;
        }
    }
}

