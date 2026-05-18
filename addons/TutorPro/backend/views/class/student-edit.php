<?php

use common\helpers\Url;
use common\helpers\Html;

$isNewRecord = $model->isNewRecord;
$this->title = $isNewRecord ? '添加学生' : '编辑学生';
$this->params['breadcrumbs'][] = ['label' => '班级列表', 'url' => Url::to(['index'])];
$this->params['breadcrumbs'][] = ['label' => '学生管理', 'url' => Url::to(['students', 'class_id' => $classId])];
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="wrapper wrapper-content animated fadeInRight">
    <div class="row">
        <div class="col-sm-8">
            <div class="ibox float-e-margins">
                <div class="ibox-title">
                    <h5><?= $this->title ?></h5>
                </div>
                <div class="ibox-content">
                    <form action="<?= Url::to(['student-edit']) ?>" method="post" class="form-horizontal">
                        <input name="_csrf-backend" type="hidden" value="<?= Yii::$app->request->csrfToken ?>">
                        <input type="hidden" name="id" value="<?= $isNewRecord ? '' : $model->id ?>">
                        <input type="hidden" name="class_id" value="<?= $classId ?>">

                        <div class="form-group">
                            <label class="col-sm-3 control-label">学号</label>
                            <div class="col-sm-9">
                                <input type="text" name="student_no" value="<?= Html::encode($model->student_no ?? '') ?>" 
                                       class="form-control" placeholder="学生学号（可选）">
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="col-sm-3 control-label">姓名 <span class="text-danger">*</span></label>
                            <div class="col-sm-9">
                                <input type="text" name="name" value="<?= Html::encode($model->name ?? '') ?>" 
                                       class="form-control" placeholder="学生姓名" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="col-sm-3 control-label">性别</label>
                            <div class="col-sm-9">
                                <select name="gender" class="form-control">
                                    <option value="1" <?= ($model->gender ?? 1) == 1 ? 'selected' : '' ?>>男</option>
                                    <option value="2" <?= ($model->gender ?? 1) == 2 ? 'selected' : '' ?>>女</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="col-sm-3 control-label">手机</label>
                            <div class="col-sm-9">
                                <input type="text" name="phone" value="<?= Html::encode($model->phone ?? '') ?>" 
                                       class="form-control" placeholder="家长手机号（可选）">
                            </div>
                        </div>

                        <div class="hr-line-dashed"></div>

                        <div class="form-group">
                            <div class="col-sm-9 col-sm-offset-3">
                                <button type="submit" class="btn btn-primary">保存</button>
                                <a href="<?= Url::to(['students', 'class_id' => $classId]) ?>" class="btn btn-default">返回</a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
