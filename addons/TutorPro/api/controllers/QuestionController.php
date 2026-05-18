<?php

namespace addons\TutorPro\api\controllers;

use Yii;
use yii\data\ActiveDataProvider;
use addons\TutorPro\common\models\Question;
use addons\TutorPro\common\services\AligenieService;

/**
 * 教师端题目管理控制器
 */
class QuestionController extends BaseController
{
    protected $authMethods = ['list', 'create', 'parse', 'generate'];

    /**
     * 题目列表
     */
    public function actionList()
    {
        $request = Yii::$app->request;
        $page = $request->get('page', 1);
        $pageSize = $request->get('page_size', 20);
        $subject = $request->get('subject');
        $gradeLevel = $request->get('grade_level');
        $keyword = $request->get('keyword');

        $query = Question::find();

        if ($subject) {
            $query->andWhere(['subject' => $subject]);
        }

        if ($gradeLevel) {
            $query->andWhere(['grade_level' => $gradeLevel]);
        }

        if ($keyword) {
            $query->andWhere(['like', 'question_text', $keyword]);
        }

        $total = $query->count();
        $items = $query
            ->orderBy(['id' => SORT_DESC])
            ->offset(($page - 1) * $pageSize)
            ->limit($pageSize)
            ->asArray()
            ->all();

        // 标准化返回格式，添加 type 别名和 options
        $formattedItems = array_map(function ($q) {
            $q['type'] = $q['question_type'] ?? 'choice';
            $q['options'] = $q['options'] ?? null;
            return $q;
        }, $items);

        return $this->success([
            'items' => $formattedItems,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize
        ]);
    }

    /**
     * 创建题目
     */
    public function actionCreate()
    {
        $request = Yii::$app->request;
        $data = $request->post();

        $model = new Question();
        $model->load($data, '');
        
        // 兼容 type 别名
        if (!empty($data['type']) && empty($data['question_type'])) {
            $model->question_type = $data['type'];
        }
        
        // 处理 options 字段
        if (!empty($data['options']) && is_array($data['options'])) {
            $model->options = json_encode($data['options'], JSON_UNESCAPED_UNICODE);
        }

        if ($model->save()) {
            return $this->success(['id' => $model->id], '创建成功');
        }

        return $this->error('创建失败: ' . json_encode($model->getErrors()));
    }

    /**
     * 批量导入题目（解析文档）
     */
    public function actionParse()
    {
        $request = Yii::$app->request;
        $subject = $request->post('subject', 'math');
        $gradeLevel = $request->post('grade_level', 7);
        $mode = $request->post('mode', 'single'); // single 或 batch

        // 获取上传的文件
        $file = $_FILES['file'] ?? null;
        if (!$file) {
            return $this->error('请上传文件');
        }

        // 解析文件（这里简化处理，实际应该调用OCR或文档解析）
        $ossService = new \addons\TutorPro\common\services\OssService();
        $uploadService = new \addons\TutorPro\common\services\UploadService();

        $fileUrl = $ossService->uploadImage($file['tmp_name'], $file['name']);

        if (!$fileUrl) {
            return $this->error('文件上传失败');
        }

        // 调用AI解析
        $aligenieService = new AligenieService();
        $text = $aligenieService->recognizeText($fileUrl);

        // 解析为题目（这里简化处理）
        $questions = $this->parseTextToQuestions($text, $subject, $gradeLevel);

        // 保存题目
        $savedIds = [];
        foreach ($questions as $qData) {
            $model = new Question();
            $model->subject = $subject;
            $model->grade_level = $gradeLevel;
            $model->question_text = $qData['question_text'];
            $model->answer = $qData['answer'];
            $model->solution = $qData['solution'] ?? '';
            $model->difficulty = $qData['difficulty'] ?? 3;
            $model->created_at = time();

            if ($model->save()) {
                $savedIds[] = $model->id;
            }
        }

        return $this->success([
            'total' => count($questions),
            'saved' => count($savedIds),
            'ids' => $savedIds
        ], '解析完成');
    }

    /**
     * AI生成题目
     */
    public function actionGenerate()
    {
        $request = Yii::$app->request;
        $subject = $request->post('subject', 'math');
        $gradeLevel = $request->post('grade_level', 7);
        $chapter = $request->post('chapter', '');
        $count = $request->post('count', 10);
        $difficulty = $request->post('difficulty', 3);

        $aligenieService = new AligenieService();

        try {
            $result = $aligenieService->generateExam($subject, $gradeLevel, $count, $difficulty, $chapter);

            $questions = $result['questions'] ?? [];
            $savedIds = [];
            $duplicateCount = 0;
            $invalidCount = 0;

            // 获取现有题目文本用于去重
            $existingTexts = Question::find()->select('question_text')->asArray()->column();

            foreach ($questions as $qData) {
                // 验证题目类型和必要字段
                $type = $qData['type'] ?? 'choice';
                $text = $qData['text'] ?? $qData['stem'] ?? '';
                $answer = $qData['answer'] ?? '';

                // 过滤：题干为空或太短的题目
                if (empty($text) || mb_strlen($text) < 3) {
                    $invalidCount++;
                    continue;
                }

                // 过滤：选择题必须有4个选项
                if ($type === 'choice') {
                    $options = $qData['options'] ?? null;
                    if (empty($options) || !is_array($options) || count($options) !== 4) {
                        // 尝试修复：如果选项不足4个，补充默认选项
                        if (is_array($options) && count($options) > 0) {
                            $defaultOptions = [
                                ['id' => 'A', 'label' => 'A', 'content' => '选项A'],
                                ['id' => 'B', 'label' => 'B', 'content' => '选项B'],
                                ['id' => 'C', 'label' => 'C', 'content' => '选项C'],
                                ['id' => 'D', 'label' => 'D', 'content' => '选项D'],
                            ];
                            // 保留已有选项，补充缺失的
                            foreach ($options as $opt) {
                                if (isset($opt['id']) && isset($defaultOptions[$opt['id']])) {
                                    $defaultOptions[$opt['id']] = $opt;
                                }
                            }
                            $options = array_values($defaultOptions);
                        } else {
                            // 完全没有选项，跳过此题
                            $invalidCount++;
                            continue;
                        }
                    }
                }

                // 去重检查
                $normalizedText = trim(mb_ereg_replace('[\s]+', ' ', $text));
                foreach ($existingTexts as $existingText) {
                    $normalizedExisting = trim(mb_ereg_replace('[\s]+', ' ', $existingText));
                    if (similar_text($normalizedText, $normalizedExisting, $percent) && $percent > 90) {
                        $duplicateCount++;
                        continue 2;
                    }
                }

                $model = new Question();
                $model->subject = $subject;
                $model->grade_level = $gradeLevel;
                $model->chapter = $chapter;
                $model->question_text = $text;
                $model->answer = $answer;
                $model->difficulty = $qData['difficulty'] ?? $difficulty;
                $model->question_type = $type;
                // 保存选项数据
                if (!empty($qData['options']) && is_array($qData['options'])) {
                    $model->options = json_encode($qData['options'], JSON_UNESCAPED_UNICODE);
                }
                $model->source = 'AI生成';
                $model->created_at = time();

                if ($model->save()) {
                    $savedIds[] = $model->id;
                    $existingTexts[] = $text;
                }
            }

            $msg = '生成完成';
            if ($duplicateCount > 0) {
                $msg .= "（跳过{$duplicateCount}道重复题目）";
            }
            if ($invalidCount > 0) {
                $msg .= "（过滤{$invalidCount}道无效题目）";
            }

            return $this->success([
                'generated' => count($questions),
                'saved' => count($savedIds),
                'duplicate' => $duplicateCount,
                'invalid' => $invalidCount,
                'ids' => $savedIds
            ], $msg);
        } catch (\Exception $e) {
            return $this->error('生成失败: ' . $e->getMessage());
        }
    }

    /**
     * 更新题目
     */
    public function actionUpdate()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        $data = $request->post();

        $model = Question::findOne($id);
        if (!$model) {
            return $this->error('题目不存在');
        }

        $model->load($data, '');
        
        // 兼容 type 别名
        if (!empty($data['type']) && empty($data['question_type'])) {
            $model->question_type = $data['type'];
        }
        
        // 处理 options 字段
        if (isset($data['options']) && is_array($data['options'])) {
            $model->options = json_encode($data['options'], JSON_UNESCAPED_UNICODE);
        }
        
        $model->updated_at = time();

        if ($model->save()) {
            return $this->success([], '更新成功');
        }

        return $this->error('更新失败');
    }

    /**
     * 删除题目
     */
    public function actionDelete()
    {
        $id = Yii::$app->request->get('id');

        $model = Question::findOne($id);
        if (!$model) {
            return $this->error('题目不存在');
        }

        if ($model->delete()) {
            return $this->success([], '删除成功');
        }

        return $this->error('删除失败');
    }

    /**
     * 解析文本为题目（简化实现）
     */
    protected function parseTextToQuestions($text, $subject, $gradeLevel)
    {
        // 实际应该使用更智能的解析逻辑
        // 这里简化处理，假设文本中每3行是一个题目
        $lines = explode("\n", $text);
        $questions = [];

        for ($i = 0; $i < count($lines); $i += 3) {
            if (isset($lines[$i]) && trim($lines[$i])) {
                $questions[] = [
                    'question_text' => trim($lines[$i]),
                    'answer' => isset($lines[$i + 1]) ? trim($lines[$i + 1]) : '',
                    'solution' => isset($lines[$i + 2]) ? trim($lines[$i + 2]) : ''
                ];
            }
        }

        return $questions;
    }
}
