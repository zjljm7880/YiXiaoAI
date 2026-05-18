<?php

namespace addons\TutorPro\api\modules\v1\controllers;

use Yii;
use yii\data\ActiveDataProvider;
use common\helpers\ResultHelper;

/**
 * Class ReportController
 * @package addons\TutorPro\api\modules\v1\controllers
 */
class ReportController extends \yii\rest\ActiveController
{
    public $modelClass = 'addons\TutorPro\common\models\StudentReport';
    
    /**
     * 获取学习报告
     *
     * @return array|mixed
     */
    public function actionIndex()
    {
        $type = Yii::$app->request->get('type');
        
        $query = $this->modelClass::find()
            ->where(['user_id' => Yii::$app->user->id]);
        
        if ($type) {
            $query->andWhere(['report_type' => $type]);
        }
        
        return new ActiveDataProvider([
            'query' => $query->orderBy('id DESC'),
        ]);
    }
    
    /**
     * 获取日报
     *
     * @return mixed
     */
    public function actionDaily()
    {
        return $this->getReportByType('daily');
    }
    
    /**
     * 获取周报
     *
     * @return mixed
     */
    public function actionWeekly()
    {
        return $this->getReportByType('weekly');
    }
    
    /**
     * 获取月报
     *
     * @return mixed
     */
    public function actionMonthly()
    {
        return $this->getReportByType('monthly');
    }
    
    /**
     * 按类型获取最新报告
     *
     * @param $type
     * @return mixed
     */
    protected function getReportByType($type)
    {
        $model = $this->modelClass::find()
            ->where([
                'user_id' => Yii::$app->user->id,
                'report_type' => $type,
            ])
            ->orderBy('id DESC')
            ->one();
        
        if (!$model) {
            return ResultHelper::json(404, '暂无报告');
        }
        
        return ResultHelper::json(200, '获取成功', $model);
    }
}
