<?php

namespace addons\TutorPro\frontend\controllers;

use Yii;
use yii\data\ActiveDataProvider;
use addons\TutorPro\common\models\StudentReport;

/**
 * 学习报告控制器
 *
 * Class ReportController
 * @package addons\TutorPro\frontend\controllers
 */
class ReportController extends BaseController
{
    /**
     * 报告列表
     *
     * @return string
     */
    public function actionIndex()
    {
        $dataProvider = new ActiveDataProvider([
            'query' => StudentReport::find()
                ->where(['user_id' => $this->getUserId()])
                ->orderBy('id DESC'),
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        return $this->render('index', [
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * 报告详情
     *
     * @param int $id
     * @return string
     */
    public function actionView($id)
    {
        $model = StudentReport::findOne($id);
        
        if (!$model) {
            throw new \yii\web\NotFoundHttpException('报告不存在');
        }
        
        return $this->render('view', [
            'model' => $model,
        ]);
    }

    /**
     * 获取统计
     *
     * @return mixed
     */
    public function actionStats()
    {
        $userId = $this->getUserId();
        
        // 统计本周数据
        $weekStart = strtotime('monday this week');
        $weekEnd = strtotime('sunday this week');
        
        $weeklyReports = StudentReport::find()
            ->where(['user_id' => $userId])
            ->andWhere(['>=', 'created_at', $weekStart])
            ->andWhere(['<=', 'created_at', $weekEnd])
            ->count();
        
        // 统计本月数据
        $monthStart = strtotime('first day of this month');
        
        $monthlyReports = StudentReport::find()
            ->where(['user_id' => $userId])
            ->andWhere(['>=', 'created_at', $monthStart])
            ->count();
        
        return json_encode([
            'code' => 0,
            'data' => [
                'weekly' => $weeklyReports,
                'monthly' => $monthlyReports,
            ]
        ]);
    }
}
