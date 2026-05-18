<?php

namespace api\modules\v1\controllers\tutor;

use api\controllers\OnAuthController;
use Yii;
use common\helpers\ResultHelper;
use addons\TutorPro\common\models\Task;
use addons\TutorPro\common\models\TutorStudent;

/**
 * 班级学情分析
 * 
 * 端点：
 *  - /analytics/overview        班级整体概览（class_id 可选）
 *  - /analytics/subject-analysis 班级各科目正确率对比
 */
class AnalyticsController extends OnAuthController
{
    public $modelClass = '';
    
    /**
     * 不用进行登录验证的方法
     * @var array
     */
    protected $authOptional = ['overview', 'subject-analysis'];

    /**
     * 班级整体概览
     * GET 参数：class_id（可选）、start_date、end_date
     */
    public function actionOverview()
    {
        $classId   = Yii::$app->request->get('class_id', 0);
        $startDate  = Yii::$app->request->get('start_date', '');
        $endDate    = Yii::$app->request->get('end_date', '');

        // studentIds：根据 class_id 是否传入决定查询范围
        if (!empty($classId)) {
            $studentIds = TutorStudent::find()
                ->where(['class_id' => $classId, 'status' => 1])
                ->select('id')
                ->column();
        } else {
            // 不传 class_id：查询所有有已完成任务的学生
            $studentIds = Task::find()
                ->where(['status' => 'completed'])
                ->select('DISTINCT student_id')
                ->column();
        }

        if (empty($studentIds)) {
            return ResultHelper::json(200, 'ok', [
                'total_tasks'      => 0,
                'total_students'   => 0,
                'avg_correct_rate' => 0,
                'subject_count'    => 0,
                'subjects'         => [],
                'student_ranking'  => [],
            ]);
        }

        // 查询已完成的任务
        $query = Task::find()->where([
            'status'     => 'completed',
            'student_id' => $studentIds,
        ]);

        if (!empty($startDate)) {
            $query->andWhere(['>=', 'created_at', strtotime($startDate)]);
        }
        if (!empty($endDate)) {
            $query->andWhere(['<=', 'created_at', strtotime($endDate . ' 23:59:59')]);
        }

        $tasks = $query->all();

        if (empty($tasks)) {
            return ResultHelper::json(200, 'ok', [
                'total_tasks'      => 0,
                'total_students'   => count($studentIds),
                'avg_correct_rate' => 0,
                'subject_count'    => 0,
                'subjects'         => [],
                'student_ranking'  => [],
            ]);
        }

        // 聚合统计
        $totalTasks     = 0;
        $totalCorrect   = 0;
        $totalQuestions = 0;
        $subjectSet     = [];
        $studentCorrect = []; // per-student: { correct, total }

        // 获取学生姓名映射
        $studentMap = TutorStudent::find()
            ->where(['id' => $studentIds])
            ->select(['name', 'id'])
            ->indexBy('id')
            ->column();

        foreach ($tasks as $task) {
            $totalTasks++;
            $results = json_decode($task->results, true);
            if (empty($results) || !isset($results['summary'])) {
                continue;
            }
            $summary = $results['summary'];
            $correct = intval($summary['correct_count']  ?? 0);
            $total   = intval($summary['total_questions'] ?? 0);
            $totalCorrect   += $correct;
            $totalQuestions += $total;

            $subject = $task->subject;
            if (!empty($subject) && !isset($subjectSet[$subject])) {
                $subjectSet[$subject] = true;
            }

            $sid = $task->student_id;
            if (!isset($studentCorrect[$sid])) {
                $studentCorrect[$sid] = ['correct' => 0, 'total' => 0];
            }
            $studentCorrect[$sid]['correct'] += $correct;
            $studentCorrect[$sid]['total']   += $total;
        }

        $avgCorrectRate = $totalQuestions > 0
            ? round($totalCorrect / $totalQuestions * 100, 1)
            : 0;

        // 学生正确率排名（取前 5）
        $studentRanking = [];
        foreach ($studentCorrect as $sid => $data) {
            $rate = $data['total'] > 0
                ? round($data['correct'] / $data['total'] * 100, 1)
                : 0;
            $studentRanking[] = [
                'student_id'      => $sid,
                'student_name'    => $studentMap[$sid] ?? ('学生#' . $sid),
                'correct_rate'    => $rate,
                'total_correct'   => $data['correct'],
                'total_questions' => $data['total'],
            ];
        }
        usort($studentRanking, function ($a, $b) {
            return $b['correct_rate'] <=> $a['correct_rate'];
        });

        return ResultHelper::json(200, 'ok', [
            'total_tasks'      => $totalTasks,
            'total_students'   => count($studentIds),
            'avg_correct_rate' => $avgCorrectRate,
            'subject_count'    => count($subjectSet),
            'subjects'         => array_keys($subjectSet),
            'student_ranking'  => array_slice($studentRanking, 0, 5),
        ]);
    }

    /**
     * 班级各科目正确率对比
     * GET 参数：class_id（可选）、start_date、end_date
     */
    public function actionSubjectAnalysis()
    {
        $classId   = Yii::$app->request->get('class_id', 0);
        $startDate  = Yii::$app->request->get('start_date', '');
        $endDate    = Yii::$app->request->get('end_date', '');

        if (!empty($classId)) {
            $studentIds = TutorStudent::find()
                ->where(['class_id' => $classId, 'status' => 1])
                ->select('id')
                ->column();
        } else {
            $studentIds = Task::find()
                ->where(['status' => 'completed'])
                ->select('DISTINCT student_id')
                ->column();
        }

        if (empty($studentIds)) {
            return ResultHelper::json(200, 'ok', ['subjects' => []]);
        }

        $query = Task::find()->where([
            'status'     => 'completed',
            'student_id' => $studentIds,
        ]);

        if (!empty($startDate)) {
            $query->andWhere(['>=', 'created_at', strtotime($startDate)]);
        }
        if (!empty($endDate)) {
            $query->andWhere(['<=', 'created_at', strtotime($endDate . ' 23:59:59')]);
        }

        $tasks = $query->all();

        if (empty($tasks)) {
            return ResultHelper::json(200, 'ok', ['subjects' => []]);
        }

        $subjectNameMap = [
            'math'     => '数学',
            'chinese'   => '语文',
            'english'   => '英语',
            'physics'   => '物理',
            'chemistry' => '化学',
            'biology'   => '生物',
            'history'   => '历史',
            'geography' => '地理',
            'politics'  => '政治',
        ];

        $subjectData = [];
        foreach ($tasks as $task) {
            $subject = $task->subject;
            if (empty($subject)) {
                continue;
            }
            if (!isset($subjectData[$subject])) {
                $subjectData[$subject] = [
                    'subject'        => $subject,
                    'subject_name'   => $subjectNameMap[$subject] ?? $subject,
                    'total_tasks'    => 0,
                    'total_correct'  => 0,
                    'total_questions'=> 0,
                ];
            }
            $results = json_decode($task->results, true);
            if (empty($results) || !isset($results['summary'])) {
                continue;
            }
            $summary = $results['summary'];
            $correct = intval($summary['correct_count']  ?? 0);
            $total   = intval($summary['total_questions'] ?? 0);
            $subjectData[$subject]['total_tasks']     += 1;
            $subjectData[$subject]['total_correct']  += $correct;
            $subjectData[$subject]['total_questions']+= $total;
        }

        $result = [];
        foreach ($subjectData as $item) {
            $rate = $item['total_questions'] > 0
                ? round($item['total_correct'] / $item['total_questions'] * 100, 1)
                : 0;
            $result[] = [
                'subject'         => $item['subject'],
                'subject_name'    => $item['subject_name'],
                'total_tasks'     => $item['total_tasks'],
                'total_questions' => $item['total_questions'],
                'total_correct'   => $item['total_correct'],
                'correct_rate'    => $rate,
            ];
        }

        // 按正确率升序（低的正确率排前面，方便发现薄弱科目）
        usort($result, function ($a, $b) {
            return $a['correct_rate'] <=> $b['correct_rate'];
        });

        return ResultHelper::json(200, 'ok', ['subjects' => $result]);
    }
}
