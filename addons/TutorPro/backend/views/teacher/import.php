<?php

use common\helpers\Html;
use yii\widgets\ActiveForm;

/* @var $this yii\web\View */

$this->title = '批量导入';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor-pro/default/index']];
$this->params['breadcrumbs'][] = ['label' => '题目管理', 'url' => ['/tutor-pro/teacher/question']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <div class="col-md-8">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">批量导入题目</h3>
            </div>
            <div class="box-body">
                <div class="alert alert-info">
                    <h4><i class="icon fa fa-info"></i> 支持格式</h4>
                    <p>支持导入以下格式的文件：</p>
                    <ul>
                        <li>Excel (.xlsx, .xls)</li>
                        <li>CSV (.csv)</li>
                        <li>JSON (.json)</li>
                    </ul>
                    <p>文件应包含以下列：科目、年级、题目、答案、解析（可选）、难度（可选）</p>
                </div>
                
                <?php $form = ActiveForm::begin(['options' => ['enctype' => 'multipart/form-data']]); ?>
                
                <?= $form->field($model ?? new \stdClass(), 'file')->fileInput() ?>
                
                <?= $form->field($model ?? new \stdClass(), 'subject')->dropDownList([
                    '数学' => '数学',
                    '语文' => '语文',
                    '英语' => '英语',
                    '物理' => '物理',
                    '化学' => '化学',
                ], ['prompt' => '或选择默认科目']) ?>
                
                <div class="form-group">
                    <?= Html::submitButton('开始导入', ['class' => 'btn btn-primary']) ?>
                    <?= Html::a('下载模板', ['template'], ['class' => 'btn btn-success']) ?>
                </div>
                
                <?php ActiveForm::end(); ?>
            </div>
        </div>
    </div>
</div>
