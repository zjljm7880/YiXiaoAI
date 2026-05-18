<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use addons\TutorPro\common\models\Teacher;
use addons\TutorPro\common\models\Subject;
use addons\TutorPro\common\models\TutorClass;
use common\components\BackendController;
use common\models\member\Member;
use common\enums\StatusEnum;
use common\helpers\StringHelper;

/**
 * 教师管理控制器（管理员使用）
 */
class TeacherController extends BaseController
{
    /**
     * 教师列表
     */
    public function actionIndex()
    {
        $request = Yii::$app->request;
        $keyword = $request->get('keyword', '');
        $subject = $request->get('subject', '');
        
        $query = Teacher::find()
            ->orderBy('id DESC');
        
        if (!empty($keyword)) {
            $query->andWhere(['like', 'name', $keyword]);
        }
        
        if (!empty($subject)) {
            $query->andWhere(['like', 'subjects', $subject]);
        }
        
        $dataProvider = new \yii\data\ActiveDataProvider([
            'query' => $query,
            'pagination' => [
                'pageSize' => 20,
            ],
        ]);
        
        // 获取所有科目用于筛选
        $subjects = Subject::getMap();
        
        return $this->render('index', [
            'dataProvider' => $dataProvider,
            'keyword' => $keyword,
            'subject' => $subject,
            'subjects' => $subjects,
        ]);
    }

    /**
     * 添加/编辑教师
     */
    public function actionEdit()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        
        $isNewRecord = empty($id);
        $model = $isNewRecord ? new Teacher() : Teacher::findOne($id);
        
        if ($request->isPost) {
            $data = $request->post();
            
            if ($model->load($data)) {
                $dbTransaction = Yii::$app->db->beginTransaction();
                try {
                    // 新增教师时创建前台账号
                    if ($isNewRecord) {
                        $member = $this->createMemberAccount($model, $data);
                        if ($member === false) {
                            throw new \Exception('创建前台账号失败');
                        }
                        $model->user_id = $member->id;
                    }
                    
                    if ($model->save()) {
                        $dbTransaction->commit();
                        Yii::$app->session->setFlash('success', '保存成功' . ($isNewRecord ? '，前台账号已同步创建，默认密码：123456' : ''));
                        return $this->redirect(['index']);
                    } else {
                        throw new \Exception(current($model->getFirstErrors()) ?? '保存失败');
                    }
                } catch (\Exception $e) {
                    $dbTransaction->rollBack();
                    Yii::$app->session->setFlash('error', $e->getMessage());
                }
            }
        }
        
        // 获取所有科目
        $subjectOptions = Subject::getMap();
        
        return $this->render('edit', [
            'model' => $model,
            'subjectOptions' => $subjectOptions,
        ]);
    }

    /**
     * 创建前台会员账号
     *
     * @param Teacher $teacher
     * @param array $data
     * @return Member|false
     */
    protected function createMemberAccount($teacher, $data)
    {
        $member = new Member();
        $member->type = 1; // 会员类型
        $member->status = StatusEnum::ENABLED;
        $member->realname = $teacher->name;
        $member->gender = $teacher->gender ?? 1;
        
        // 用户名：优先使用手机号，否则生成
        if (!empty($teacher->phone)) {
            $member->username = $teacher->phone;
            $member->mobile = $teacher->phone;
        } else {
            $member->username = 'teacher_' . time();
        }
        
        // 默认密码 123456
        $member->password = '123456';
        $member->created_at = time();
        
        if (!$member->save()) {
            return false;
        }
        
        return $member;
    }

    /**
     * 删除教师
     */
    public function actionDelete()
    {
        $request = Yii::$app->request;
        $id = $request->get('id');
        
        $model = Teacher::findOne($id);
        if (!$model) {
            return $this->redirect(['index']);
        }
        
        // 检查是否有关联的班级（担任班主任或有教学任务）
        $classCount = TutorClass::find()->andWhere(['teacher_id' => $id])->count();
        if ($classCount > 0) {
            Yii::$app->session->setFlash('error', "该教师已担任 {$classCount} 个班的班主任，无法删除");
            return $this->redirect(['index']);
        }
        
        // 删除关联的前台账号（如果存在）
        if ($model->user_id) {
            Member::updateAll(['status' => StatusEnum::DELETE], ['id' => $model->user_id]);
        }
        
        $model->delete();
        Yii::$app->session->setFlash('success', '删除成功');
        return $this->redirect(['index']);
    }
}
