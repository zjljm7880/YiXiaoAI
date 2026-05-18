<?php

namespace addons\TutorPro\api\modules\v1\controllers;

use Yii;
use yii\data\ActiveDataProvider;
use addons\TutorPro\common\models\Mistake;
use addons\TutorPro\common\services\QianfanService;
use common\helpers\ResultHelper;

/**
 * 错题本API控制器
 * Class MistakeController
 * @package addons\TutorPro\api\modules\v1\controllers
 */
class MistakeController extends \yii\rest\Controller
{
    /**
     * 不用检验Token的Action
     */
    public function exemptTokens()
    {
        return ['index', 'view', 'stats', 'student-list'];
    }

    /**
     * 行为控制 - 禁用认证以便前端调试
     */
    public function behaviors()
    {
        return [
            'authenticator' => [
                'class' => \yii\filters\auth\CompositeAuth::class,
                'optional' => $this->exemptTokens(),
            ],
        ];
    }

    /**
     * 获取学生的错题列表
     */
    public function actionIndex()
    {
        $studentId = Yii::$app->request->get('student_id');
        $subject = Yii::$app->request->get('subject');
        $mastered = Yii::$app->request->get('mastered');
        $page = max(1, intval(Yii::$app->request->get('page', 1)));
        $pageSize = min(50, max(1, intval(Yii::$app->request->get('page_size', 20))));
        
        $query = Mistake::find();
        
        if ($studentId) {
            $query->andWhere(['student_id' => $studentId]);
        }
        
        if ($subject) {
            $query->andWhere(['subject' => $subject]);
        }
        
        if ($mastered !== null && $mastered !== '') {
            $query->andWhere(['mastered' => intval($mastered)]);
        }
        
        $total = $query->count();
        $offset = ($page - 1) * $pageSize;
        
        $mistakes = $query->orderBy('created_at DESC')
            ->offset($offset)
            ->limit($pageSize)
            ->asArray()
            ->all();
        
        return ResultHelper::json(200, '获取成功', [
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
            'items' => $mistakes,
        ]);
    }

    /**
     * 获取错题详情
     */
    public function actionView($id)
    {
        $model = Mistake::findOne(['id' => $id]);
        
        if (!$model) {
            return ResultHelper::json(404, '错题不存在');
        }
        
        return ResultHelper::json(200, '获取成功', $model->toArray());
    }

    /**
     * 保存错题（从批改结果批量保存）
     * POST /api/v1/tutor/mistake/save
     */
    public function actionSave()
    {
        $data = Yii::$app->request->post();
        
        if (empty($data['task_id']) || empty($data['mistakes']) || !is_array($data['mistakes'])) {
            return ResultHelper::json(400, '参数错误');
        }
        
        $savedCount = 0;
        $errors = [];
        
        foreach ($data['mistakes'] as $mistakeData) {
            try {
                // 检查是否已存在相同的错题（根据task_id和question_id）
                $exist = Mistake::findOne([
                    'task_id' => $data['task_id'],
                    'question_id' => $mistakeData['question_id'] ?? '',
                ]);
                
                $model = $exist ?? new Mistake();
                
                $model->task_id = $data['task_id'];
                $model->user_id = Yii::$app->user->id ?? 0;
                $model->student_id = $mistakeData['student_id'] ?? 0;
                $model->student_name = $mistakeData['student_name'] ?? '';
                $model->subject = $mistakeData['subject'] ?? $data['subject'] ?? '';
                $model->grade_level = $mistakeData['grade_level'] ?? 0;
                $model->question_id = $mistakeData['question_id'] ?? '';
                $model->question_content = $mistakeData['question_content'] ?? '';
                $model->student_answer = $mistakeData['student_answer'] ?? '';
                $model->correct_answer = $mistakeData['correct_answer'] ?? '';
                $model->reason = $mistakeData['reason'] ?? '';
                $model->image_url = $mistakeData['image_url'] ?? '';
                $model->location = is_array($mistakeData['location'] ?? '') ? json_encode($mistakeData['location']) : ($mistakeData['location'] ?? '');
                $model->updated_at = time();
                
                if ($exist) {
                    // 已存在，更新错误次数
                    $model->mistake_count = ($model->mistake_count ?? 1) + 1;
                } else {
                    $model->mistake_count = 1;
                    $model->mastered = 0;
                    $model->created_at = time();
                }
                
                if ($model->save()) {
                    $savedCount++;
                } else {
                    $errors[] = [
                        'question_id' => $mistakeData['question_id'] ?? '',
                        'errors' => $model->getErrors(),
                    ];
                }
            } catch (\Exception $e) {
                $errors[] = [
                    'question_id' => $mistakeData['question_id'] ?? '',
                    'error' => $e->getMessage(),
                ];
            }
        }
        
        return ResultHelper::json(200, '保存完成', [
            'saved' => $savedCount,
            'total' => count($data['mistakes']),
            'errors' => $errors,
        ]);
    }

    /**
     * 标记已掌握/未掌握
     */
    public function actionMastered($id)
    {
        $model = Mistake::findOne(['id' => $id]);
        
        if (!$model) {
            return ResultHelper::json(404, '错题不存在');
        }
        
        $mastered = Yii::$app->request->post('mastered', 1);
        $model->mastered = intval($mastered);
        $model->updated_at = time();
        
        if ($model->save()) {
            return ResultHelper::json(200, '操作成功');
        }
        
        return ResultHelper::json(422, '操作失败', $model->getErrors());
    }

    /**
     * 批量标记已掌握
     */
    public function actionBatchMastered()
    {
        $ids = Yii::$app->request->post('ids', []);
        
        if (empty($ids)) {
            return ResultHelper::json(400, '请选择要操作的错题');
        }
        
        $updated = Mistake::updateAll([
            'mastered' => 1,
            'updated_at' => time(),
        ], ['id' => $ids]);
        
        return ResultHelper::json(200, '操作成功', ['updated' => $updated]);
    }

    /**
     * 删除错题
     */
    public function actionDelete($id)
    {
        $model = Mistake::findOne(['id' => $id]);
        
        if (!$model) {
            return ResultHelper::json(404, '错题不存在');
        }
        
        if ($model->delete()) {
            return ResultHelper::json(200, '删除成功');
        }
        
        return ResultHelper::json(422, '删除失败');
    }

    /**
     * 错题统计
     */
    public function actionStats()
    {
        $studentId = Yii::$app->request->get('student_id');
        
        $query = Mistake::find();
        if ($studentId) {
            $query->andWhere(['student_id' => $studentId]);
        }
        
        $total = $query->count();
        $unmastered = (clone $query)->andWhere(['mastered' => 0])->count();
        $mastered = (clone $query)->andWhere(['mastered' => 1])->count();
        
        // 按科目统计
        $bySubject = Yii::$app->db->createCommand("
            SELECT subject, COUNT(*) as count,
                   SUM(CASE WHEN mastered = 0 THEN 1 ELSE 0 END) as unmastered
            FROM {{%addon_tutor_mistake}}
            " . ($studentId ? "WHERE student_id = $studentId" : "") . "
            GROUP BY subject
        ")->queryAll();
        
        return ResultHelper::json(200, '获取成功', [
            'total' => $total,
            'unmastered' => $unmastered,
            'mastered' => $mastered,
            'by_subject' => $bySubject,
        ]);
    }

    /**
     * 学生端获取错题列表（简化版）
     */
    public function actionStudentList()
    {
        $studentId = Yii::$app->request->get('student_id');
        
        if (!$studentId) {
            return ResultHelper::json(400, '学生ID不能为空');
        }
        
        $mastered = Yii::$app->request->get('mastered');
        
        $query = Mistake::find()
            ->where(['student_id' => $studentId]);
        
        if ($mastered !== null && $mastered !== '') {
            $query->andWhere(['mastered' => intval($mastered)]);
        }
        
        $mistakes = $query->orderBy('created_at DESC')
            ->limit(50)
            ->asArray()
            ->all();
        
        return ResultHelper::json(200, '获取成功', [
            'items' => $mistakes,
        ]);
    }

    /**
     * 获取学生信息（用于AI分析）
     */
    private function getStudentInfo($studentId)
    {
        // 尝试从错题表获取学生信息
        $student = (new \yii\db\Query())
            ->from('{{%addon_tutor_mistake}}')
            ->select(['student_name', 'grade_level', 'subject'])
            ->where(['student_id' => $studentId])
            ->one();
        
        if (!$student) {
            // 从 rf_member 表获取
            $member = (new \yii\db\Query())
                ->from('{{%member}}')
                ->select(['realname', 'grade'])
                ->where(['id' => $studentId])
                ->one();
            
            if ($member) {
                $gradeMap = [
                    1 => '一年级', 2 => '二年级', 3 => '三年级',
                    4 => '四年级', 5 => '五年级', 6 => '六年级',
                    7 => '七年级', 8 => '八年级', 9 => '九年级',
                    10 => '高一', 11 => '高二', 12 => '高三',
                ];
                return [
                    'name' => $member['realname'] ?? '学生',
                    'grade_level' => $gradeMap[$member['grade']] ?? '未知年级',
                ];
            }
        }
        
        return [
            'name' => $student['student_name'] ?? '学生',
            'grade_level' => $this->getGradeName($student['grade_level'] ?? 0),
        ];
    }
    
    /**
     * 获取年级名称
     */
    private function getGradeName($gradeLevel)
    {
        $gradeMap = [
            1 => '一年级', 2 => '二年级', 3 => '三年级',
            4 => '四年级', 5 => '五年级', 6 => '六年级',
            7 => '七年级', 8 => '八年级', 9 => '九年级',
            10 => '高一', 11 => '高二', 12 => '高三',
        ];
        return $gradeMap[$gradeLevel] ?? (is_numeric($gradeLevel) ? ($gradeLevel . '年级') : '未知年级');
    }

    /**
     * AI错题分析
     * 调用千帆大模型生成错误总结和改进方向
     * GET /api/v1/tutor/mistake/ai-analysis?student_id=9
     */
    public function actionAiAnalysis()
    {
        $studentId = (int) Yii::$app->request->get('student_id', 0);
        
        if ($studentId <= 0) {
            return ResultHelper::json(422, '请提供学生ID');
        }
        
        // 获取学生的错题列表
        $mistakes = Mistake::find()
            ->where(['student_id' => $studentId])
            ->andWhere(['!=', 'question_content', ''])
            ->orderBy('created_at DESC')
            ->limit(50)
            ->asArray()
            ->all();
        
        if (empty($mistakes)) {
            return ResultHelper::json(200, '暂无错题数据', [
                'summary' => '暂无错题数据，无法生成分析报告。',
                'error_types' => [],
                'weak_subjects' => [],
                'improvement_suggestions' => [],
            ]);
        }
        
        // 获取学生信息
        $studentInfo = $this->getStudentInfo($studentId);
        
        // 调用千帆服务生成分析
        try {
            $qianfan = new QianfanService();
            $analysis = $qianfan->generateReportAnalysis($mistakes, $studentInfo);
            
            return ResultHelper::json(200, '分析成功', [
                'student_name' => $studentInfo['name'],
                'total_mistakes' => count($mistakes),
                'analysis' => $analysis,
            ]);
            
        } catch (\Exception $e) {
            Yii::error('AI分析失败: ' . $e->getMessage(), __METHOD__);
            return ResultHelper::json(500, 'AI分析失败: ' . $e->getMessage());
        }
    }
}
