<?php

use common\helpers\Url;
use yii\widgets\ActiveForm;
use common\helpers\Html;
use addons\TutorPro\common\models\Teacher;

$this->title = $model->isNewRecord ? '添加教师' : '编辑教师';
$this->params['breadcrumbs'][] = ['label' => '教师管理', 'url' => Url::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="row">
    <div class="col-lg-6">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title"><?= Html::encode($this->title) ?></h3>
            </div>
            <?php $form = ActiveForm::begin([]); ?>
            <div class="box-body">
                <div class="col-sm-12">
                    <?= $form->field($model, 'name')->textInput(['maxlength' => true, 'placeholder' => '请输入教师姓名']) ?>
                    
                    <?= $form->field($model, 'gender')->radioList(Teacher::getGenderMap()) ?>
                    
                    <?= $form->field($model, 'phone')->textInput(['maxlength' => 20, 'placeholder' => '请输入手机号']) ?>
                    
                    <?= $form->field($model, 'subjects')->dropDownList($subjectOptions, [
                        'prompt' => '请选择科目',
                    ])->hint('选择该教师教授的科目') ?>
                    
                    <?= $form->field($model, 'is_head_teacher')->radioList([1 => '是', 0 => '否'])->hint('是否具备担任班主任的资格') ?>
                    
                    <?= $form->field($model, 'status')->radioList([1 => '启用', 0 => '禁用']) ?>
                </div>
            </div>
            <div class="box-footer text-center">
                <button class="btn btn-primary" type="submit">保存</button>
                <span class="btn btn-white" onclick="history.go(-1)">返回</span>
            </div>
            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>
