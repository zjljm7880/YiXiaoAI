<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use yii\data\ActiveDataProvider;
use addons\TutorPro\common\models\Mistake;

/**
 * 错题本控制器
 * Class MistakeController
 * @package addons\TutorPro\backend\controllers
 */
class MistakeController extends BaseController
{
    /**
     * 列表
     *
     * @return string
     */
    public function actionIndex()
    {
        $get = Yii::$app->request->get();
        
        // 错题管理页面显示所有错题（移除 user_id 过滤，因为批改任务的 user_id 来自不同上下文）
        $query = Mistake::find()
            ->orderBy('id DESC');
        
        // 按学生筛选
        if (!empty($get['student_id'])) {
            $query->andWhere(['student_id' => $get['student_id']]);
        }
        
        // 按科目筛选
        if (!empty($get['subject'])) {
            $query->andWhere(['subject' => $get['subject']]);
        }
        
        // 按掌握状态筛选
        if (isset($get['mastered']) && $get['mastered'] !== '') {
            $query->andWhere(['mastered' => $get['mastered']]);
        }
        
        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        return $this->render('index', [
            'dataProvider' => $dataProvider,
            'get' => $get,
        ]);
    }

    /**
     * 学生错题本
     *
     * @param int $student_id
     * @return string
     */
    public function actionStudent($student_id)
    {
        $query = Mistake::find()
            ->where(['student_id' => $student_id])
            ->orderBy('created_at DESC');
        
        // 按科目筛选
        $subject = Yii::$app->request->get('subject', '');
        if (!empty($subject)) {
            $query->andWhere(['subject' => $subject]);
        }
        
        // 掌握状态筛选
        $mastered = Yii::$app->request->get('mastered', '');
        if ($mastered !== '') {
            $query->andWhere(['mastered' => $mastered]);
        }
        
        $dataProvider = new ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        // 获取学生信息
        $student = Yii::$app->db->createCommand(
            "SELECT * FROM {{%addon_tutor_student}} WHERE id = :id"
        )->bindValue(':id', $student_id)->queryOne();
        
        return $this->render('student', [
            'dataProvider' => $dataProvider,
            'student' => $student,
            'subject' => $subject,
            'mastered' => $mastered,
        ]);
    }

    /**
     * 查看详情
     *
     * @param int $id
     * @return string
     */
    public function actionView($id)
    {
        $model = Mistake::findOne($id);
        
        if (!$model) {
            throw new \yii\web\NotFoundHttpException('记录不存在');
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
        $model = Mistake::findOne($id);
        
        if ($model) {
            $model->mastered = 1;
            $model->updated_at = time();
            $model->save();
        }
        
        if (Yii::$app->request->isAjax) {
            return json_encode(['code' => 0, 'msg' => '操作成功']);
        }
        
        return $this->redirect(['index']);
    }

    /**
     * 取消掌握状态
     *
     * @param int $id
     * @return mixed
     */
    public function actionUnmastered($id)
    {
        $model = Mistake::findOne($id);
        
        if ($model) {
            $model->mastered = 0;
            $model->updated_at = time();
            $model->save();
        }
        
        if (Yii::$app->request->isAjax) {
            return json_encode(['code' => 0, 'msg' => '操作成功']);
        }
        
        return $this->redirect(['index']);
    }

    /**
     * 批量标记已掌握
     *
     * @return mixed
     */
    public function actionBatchMastered()
    {
        $ids = Yii::$app->request->post('ids', []);
        
        if (!empty($ids)) {
            Mistake::updateAll([
                'mastered' => 1,
                'updated_at' => time(),
            ], ['id' => $ids]);
        }
        
        return json_encode(['code' => 0, 'msg' => '操作成功']);
    }

    /**
     * 批量删除
     *
     * @return mixed
     */
    public function actionBatchDelete()
    {
        $ids = Yii::$app->request->post('ids', []);
        
        if (!empty($ids)) {
            Mistake::deleteAll(['id' => $ids]);
        }
        
        return json_encode(['code' => 0, 'msg' => '删除成功']);
    }

    /**
     * 更新备注
     *
     * @return mixed
     */
    public function actionUpdateNotes()
    {
        $id = Yii::$app->request->post('id');
        $notes = Yii::$app->request->post('notes', '');
        
        $model = Mistake::findOne($id);
        if ($model) {
            $model->notes = $notes;
            $model->updated_at = time();
            $model->save();
            return json_encode(['code' => 0, 'msg' => '保存成功']);
        }
        
        return json_encode(['code' => 1, 'msg' => '记录不存在']);
    }

    /**
     * 统计
     *
     * @return string
     */
    public function actionStats()
    {
        // 错题统计显示所有数据（移除 user_id 过滤）
        // 错题总数
        $total = Mistake::find()->count();
        
        // 未掌握数
        $unmastered = Mistake::find()->where(['mastered' => 0])->count();
        
        // 已掌握数
        $mastered = Mistake::find()->where(['mastered' => 1])->count();
        
        // 按科目统计
        $bySubject = Yii::$app->db->createCommand("
            SELECT subject, COUNT(*) as count, 
                   SUM(CASE WHEN mastered = 0 THEN 1 ELSE 0 END) as unmastered
            FROM {{%addon_tutor_mistake}} 
            GROUP BY subject
        ")->queryAll();
        
        // 按学生统计
        $byStudent = Yii::$app->db->createCommand("
            SELECT student_id, student_name, COUNT(*) as count,
                   SUM(CASE WHEN mastered = 0 THEN 1 ELSE 0 END) as unmastered
            FROM {{%addon_tutor_mistake}} 
            GROUP BY student_id, student_name
            ORDER BY count DESC
            LIMIT 10
        ")->queryAll();
        
        return $this->render('stats', [
            'total' => $total,
            'unmastered' => $unmastered,
            'mastered' => $mastered,
            'bySubject' => $bySubject,
            'byStudent' => $byStudent,
        ]);
    }
}
