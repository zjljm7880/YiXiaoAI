<?php

namespace addons\TutorPro\api\controllers;

use Yii;
use addons\TutorPro\common\models\MistakeRecord;
use addons\TutorPro\common\models\StudentAnswer;

/**
 * 错题本控制器
 */
class MistakeController extends BaseController
{
    protected $authMethods = ['list', 'review', 'statistics'];

    /**
     * 获取错题列表
     */
    public function actionList()
    {
        $request = Yii::$app->request;
        $userId = Yii::$app->user->id;

        $page = $request->get('page', 1);
        $pageSize = $request->get('page_size', 10);
        $subject = $request->get('subject');
        $isMastered = $request->get('is_mastered');
        $type = $request->get('type', 'review'); // review/all/mastered

        $query = MistakeRecord::find()
            ->where(['user_id' => $userId])
            ->with(['question']);

        // 类型筛选
        if ($type === 'mastered') {
            $query->andWhere(['is_mastered' => 1]);
        } elseif ($type === 'review') {
            $query->andWhere(['is_mastered' => 0]);
        }

        // 科目筛选
        if ($subject) {
            $query->joinWith('question q')
                ->andWhere(['q.subject' => $subject]);
        }

        // 排序
        $query->orderBy(['is_mastered' => SORT_ASC, 'next_review_at' => SORT_ASC]);

        // 分页
        $total = $query->count();
        $mistakes = $query
            ->offset(($page - 1) * $pageSize)
            ->limit($pageSize)
            ->asArray()
            ->all();

        // 格式化数据
        foreach ($mistakes as &$mistake) {
            if (isset($mistake['question'])) {
                $mistake['question_text'] = $mistake['question']['question_text'];
                $mistake['answer'] = $mistake['question']['answer'];
                $mistake['solution'] = $mistake['question']['solution'];
                $mistake['knowledge_points'] = $mistake['question']['knowledge_point_id'];
                unset($mistake['question']);
            }
            $mistake['submitted_at'] = date('Y-m-d H:i', $mistake['created_at']);
            $mistake['next_review_at'] = $mistake['next_review_at']
                ? date('Y-m-d H:i', $mistake['next_review_at'])
                : null;
        }

        return $this->success([
            'mistakes' => $mistakes,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
            'total_pages' => ceil($total / $pageSize)
        ]);
    }

    /**
     * 复习错题
     */
    public function actionReview()
    {
        $request = Yii::$app->request;
        $mistakeId = $request->get('id');
        $isCorrect = $request->post('is_correct', false);
        $timeSpent = $request->post('time_spent', 0);

        if (!$mistakeId) {
            return $this->error('缺少错题ID');
        }

        $mistake = MistakeRecord::find()
            ->where(['id' => $mistakeId, 'user_id' => Yii::$app->user->id])
            ->one();

        if (!$mistake) {
            return $this->error('错题记录不存在');
        }

        $mistake->recordReview($isCorrect, $timeSpent);

        return $this->success([
            'review_count' => $mistake->review_count,
            'is_mastered' => $mistake->is_mastered,
            'next_review_at' => $mistake->next_review_at
                ? date('Y-m-d H:i', $mistake->next_review_at)
                : null,
            'message' => $isCorrect ? '太棒了，已掌握！' : '继续加油，明天再复习'
        ]);
    }

    /**
     * 获取错题统计
     */
    public function actionStatistics()
    {
        $userId = Yii::$app->user->id;

        // 总错题数
        $total = MistakeRecord::find()
            ->where(['user_id' => $userId])
            ->count();

        // 待复习数
        $toReview = MistakeRecord::find()
            ->where(['user_id' => $userId, 'is_mastered' => 0])
            ->andWhere(['<=', 'next_review_at', time()])
            ->count();

        // 已掌握数
        $mastered = MistakeRecord::find()
            ->where(['user_id' => $userId, 'is_mastered' => 1])
            ->count();

        // 本周正确率
        $weekStart = strtotime('-7 days');
        $weekAnswers = StudentAnswer::find()
            ->where(['user_id' => $userId])
            ->andWhere(['>=', 'submitted_at', $weekStart])
            ->all();

        $weekTotal = count($weekAnswers);
        $weekCorrect = 0;
        foreach ($weekAnswers as $answer) {
            if ($answer->is_correct) {
                $weekCorrect++;
            }
        }

        $accuracyRate = $weekTotal > 0 ? round($weekCorrect / $weekTotal * 100, 2) : 0;

        return $this->success([
            'total' => $total,
            'to_review' => $toReview,
            'mastered' => $mastered,
            'accuracy_rate' => $accuracyRate,
            'week_total' => $weekTotal,
            'week_correct' => $weekCorrect
        ]);
    }

    /**
     * 获取待复习错题
     */
    public function actionPending()
    {
        $userId = Yii::$app->user->id;
        $limit = Yii::$app->request->get('limit', 20);
        $subject = Yii::$app->request->get('subject');

        $mistakes = MistakeRecord::getPendingMistakes($userId, $subject, $limit);

        $result = [];
        foreach ($mistakes as $mistake) {
            $item = [
                'mistake_id' => $mistake->id,
                'question' => [
                    'id' => $mistake->question->id,
                    'subject' => $mistake->question->subject,
                    'question_text' => $mistake->question->question_text,
                    'answer' => $mistake->question->answer,
                    'solution' => $mistake->question->solution
                ],
                'mistake_type' => $mistake->mistake_type,
                'review_count' => $mistake->review_count,
                'next_review_at' => date('Y-m-d H:i', $mistake->next_review_at)
            ];
            $result[] = $item;
        }

        return $this->success([
            'pending_mistakes' => $result,
            'count' => count($result)
        ]);
    }
}
