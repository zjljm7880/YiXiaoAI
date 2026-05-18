<?php

use common\helpers\Url;
use yii\widgets\ActiveForm;
use common\helpers\Html;
use addons\TutorPro\common\models\Subject;

$this->title = $model->isNewRecord ? '添加科目' : '编辑科目';
$this->params['breadcrumbs'][] = ['label' => '科目管理', 'url' => Url::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="row">
    <div class="col-lg-4">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title"><?= Html::encode($this->title) ?></h3>
            </div>
            <?php $form = ActiveForm::begin([]); ?>
            <div class="box-body">
                <div class="col-sm-12">
                    <?= $form->field($model, 'name')->textInput(['maxlength' => true, 'placeholder' => '如：数学']) ?>
                    
                    <?= $form->field($model, 'code')->textInput(['maxlength' => 20, 'placeholder' => '如：math'])->hint('英文标识，全局唯一') ?>
                    
                    <?= $form->field($model, 'sort')->textInput(['type' => 'number', 'value' => $model->sort ?? 0]) ?>
                    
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
