<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use yii\data\ActiveDataProvider;
use addons\TutorPro\common\models\StudentAnswer;

/**
 * Class CorrectionController
 * @package addons\TutorPro\backend\controllers
 */
class CorrectionController extends BaseController
{
    /**
     * 列表
     *
     * @return string
     */
    public function actionIndex()
    {
        $dataProvider = new ActiveDataProvider([
            'query' => StudentAnswer::find()->orderBy('id DESC'),
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        return $this->render('index', [
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * 待批改列表
     *
     * @return string
     */
    public function actionPending()
    {
        $dataProvider = new ActiveDataProvider([
            'query' => StudentAnswer::find()->where(['status' => 0])->orderBy('id DESC'),
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        return $this->render('pending', [
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * 已批改列表
     *
     * @return string
     */
    public function actionCompleted()
    {
        $dataProvider = new ActiveDataProvider([
            'query' => StudentAnswer::find()->where(['status' => 1])->orderBy('id DESC'),
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        return $this->render('completed', [
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * 查看
     *
     * @param int $id
     * @return string
     */
    public function actionView($id)
    {
        $model = StudentAnswer::findOne($id);
        
        if (!$model) {
            throw new \yii\web\NotFoundHttpException('记录不存在');
        }
        
        return $this->render('view', [
            'model' => $model,
        ]);
    }

    /**
     * 重新批改
     *
     * @param int $id
     * @return mixed
     */
    public function actionReset($id)
    {
        $model = StudentAnswer::findOne($id);
        
        if (!$model) {
            throw new \yii\web\NotFoundHttpException('记录不存在');
        }
        
        // 重置状态，等待重新批改
        $model->status = 0;
        $model->save();
        
        return $this->redirect(['view', 'id' => $id]);
    }
}
