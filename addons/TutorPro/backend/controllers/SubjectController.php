<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use addons\TutorPro\common\models\Subject;
use common\components\BackendController;

/**
 * 科目管理控制器（管理员使用）
 */
class SubjectController extends BaseController
{
    /**
     * 科目列表
     */
    public function actionIndex()
    {
        $dataProvider = new \yii\data\ActiveDataProvider([
            'query' => Subject::find()->orderBy('sort'),
            'pagination' => false,
        ]);
        
        return $this->render('index', [
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * 添加/编辑科目
     */
    public function actionEdit()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        
        $model = $id ? Subject::findOne($id) : new Subject();
        
        if ($request->isPost) {
            $data = $request->post();
            if ($model->load($data) && $model->save()) {
                Yii::$app->session->setFlash('success', '保存成功');
                return $this->redirect(['index']);
            }
        }
        
        return $this->render('edit', [
            'model' => $model,
        ]);
    }

    /**
     * 删除科目
     */
    public function actionDelete()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        
        $model = Subject::findOne($id);
        if (!$model) {
            return $this->redirect(['index']);
        }
        
        $model->delete();
        Yii::$app->session->setFlash('success', '删除成功');
        return $this->redirect(['index']);
    }
}
