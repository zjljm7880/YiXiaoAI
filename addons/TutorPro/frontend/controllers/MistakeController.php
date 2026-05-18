<?php

namespace addons\TutorPro\frontend\controllers;

use Yii;
use yii\data\ActiveDataProvider;
use addons\TutorPro\common\models\MistakeRecord;

/**
 * 错题本控制器
 *
 * Class MistakeController
 * @package addons\TutorPro\frontend\controllers
 */
class MistakeController extends BaseController
{
    /**
     * 错题列表
     *
     * @return string
     */
    public function actionIndex()
    {
        $dataProvider = new ActiveDataProvider([
            'query' => MistakeRecord::find()
                ->where(['user_id' => $this->getUserId()])
                ->orderBy('created_at DESC'),
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        return $this->render('index', [
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * 待复习
     *
     * @return string
     */
    public function actionReview()
    {
        $dataProvider = new ActiveDataProvider([
            'query' => MistakeRecord::find()
                ->where(['user_id' => $this->getUserId(), 'is_mastered' => 0])
                ->andWhere(['<=', 'next_review_at', time()])
                ->orderBy('next_review_at ASC'),
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        return $this->render('review', [
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * 错题详情
     *
     * @param int $id
     * @return string
     */
    public function actionView($id)
    {
        $model = MistakeRecord::findOne($id);
        
        if (!$model) {
            throw new \yii\web\NotFoundHttpException('错题不存在');
        }
        
        return $this->render('view', [
            'model' => $model,
        ]);
    }

    /**
     * 标记已掌握
     *
     * @param int $id
     * @return mixed
     */
    public function actionMastered($id)
    {
        $model = MistakeRecord::findOne($id);
        
        if (!$model) {
            return json_encode(['code' => 1, 'msg' => '记录不存在']);
        }
        
        $model->is_mastered = 1;
        $model->mastery_updated_at = time();
        $model->save();
        
        return json_encode(['code' => 0, 'msg' => '已标记为已掌握']);
    }

    /**
     * 获取统计
     *
     * @return mixed
     */
    public function actionStats()
    {
        $userId = $this->getUserId();
        
        $total = MistakeRecord::find()
            ->where(['user_id' => $userId])
            ->count();
        
        $mastered = MistakeRecord::find()
            ->where(['user_id' => $userId, 'is_mastered' => 1])
            ->count();
        
        $pending = MistakeRecord::find()
            ->where(['user_id' => $userId, 'is_mastered' => 0])
            ->andWhere(['<=', 'next_review_at', time()])
            ->count();
        
        return json_encode([
            'code' => 0,
            'data' => [
                'total' => $total,
                'mastered' => $mastered,
                'pending' => $pending,
            ]
        ]);
    }
}
