<?php

use common\helpers\Html;
use yii\widgets\ActiveForm;
use addons\TutorPro\backend\assets\TutorProAsset;

TutorProAsset::register($this);

/* @var $this yii\web\View */

$this->title = '智能组卷';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor-pro/default/index']];
$this->params['breadcrumbs'][] = ['label' => '备课辅助', 'url' => ['/tutor-pro/teacher/question']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <div class="col-md-8">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">智能组卷</h3>
            </div>
            <div class="box-body">
                <?php $form = ActiveForm::begin(); ?>
                
                <?= $form->field($model ?? new \stdClass(), 'subject')->dropDownList([
                    '数学' => '数学',
                    '语文' => '语文',
                    '英语' => '英语',
                    '物理' => '物理',
                    '化学' => '化学',
                ], ['prompt' => '请选择科目']) ?>
                
                <?= $form->field($model ?? new \stdClass(), 'grade_level')->dropDownList([
                    '一年级' => '一年级',
                    '二年级' => '二年级',
                    '三年级' => '三年级',
                    '四年级' => '四年级',
                    '五年级' => '五年级',
                    '六年级' => '六年级',
                    '初一' => '初一',
                    '初二' => '初二',
                    '初三' => '初三',
                    '高一' => '高一',
                    '高二' => '高二',
                    '高三' => '高三',
                ], ['prompt' => '请选择年级']) ?>
                
                <?= $form->field($model ?? new \stdClass(), 'exam_type')->dropDownList([
                    '单元测试' => '单元测试',
                    '期中考试' => '期中考试',
                    '期末考试' => '期末考试',
                    '模拟考试' => '模拟考试',
                ], ['prompt' => '请选择试卷类型']) ?>
                
                <?= $form->field($model ?? new \stdClass(), 'total_score')->textInput(['type' => 'number', 'value' => 100, 'min' => 50]) ?>
                
                <?= $form->field($model ?? new \stdClass(), 'duration')->textInput(['type' => 'number', 'value' => 120, 'min' => 30]) ?>
                
                <div class="form-group">
                    <label>题目难度分布</label>
                    <div class="row">
                        <div class="col-md-4">
                            <?= Html::textInput('easy_count', 5, ['class' => 'form-control', 'placeholder' => '简单题数量']) ?>
                            <small class="help-block text-muted">每题 <?= Html::textInput('easy_score', 5, ['class' => 'form-control', 'style' => 'width:80px;display:inline;']) ?> 分</small>
                        </div>
                        <div class="col-md-4">
                            <?= Html::textInput('medium_count', 8, ['class' => 'form-control', 'placeholder' => '中等题数量']) ?>
                            <small class="help-block text-muted">每题 <?= Html::textInput('medium_score', 8, ['class' => 'form-control', 'style' => 'width:80px;display:inline;']) ?> 分</small>
                        </div>
                        <div class="col-md-4">
                            <?= Html::textInput('hard_count', 3, ['class' => 'form-control', 'placeholder' => '困难题数量']) ?>
                            <small class="help-block text-muted">每题 <?= Html::textInput('hard_score', 10, ['class' => 'form-control', 'style' => 'width:80px;display:inline;']) ?> 分</small>
                        </div>
                    </div>
                </div>
                
                <?= $form->field($model ?? new \stdClass(), 'knowledge_points')->textarea(['rows' => 4, 'placeholder' => '请输入需要覆盖的知识点（选填）']) ?>
                
                <div class="form-group">
                    <?= Html::submitButton('开始组卷', ['class' => 'btn btn-primary']) ?>
                    <?= Html::a('上传试卷模板', ['upload'], ['class' => 'btn btn-success']) ?>
                </div>
                
                <?php ActiveForm::end(); ?>
            </div>
        </div>
    </div>
    
    <div class="col-md-4">
        <div class="box box-info">
            <div class="box-header with-border">
                <h3 class="box-title">使用说明</h3>
            </div>
            <div class="box-body">
                <p class="text-muted">
                    <strong>智能组卷功能：</strong><br><br>
                    1. 选择科目和年级<br>
                    2. 选择试卷类型<br>
                    3. 设置总分和考试时长<br>
                    4. 调整题目难度分布<br>
                    5. 指定需要覆盖的知识点（可选）<br>
                    6. 点击"开始组卷"<br><br>
                    
                    AI将根据您的设置，从题库中智能选择最合适的题目组成试卷。
                </p>
                <hr>
                <p class="text-muted">
                    <strong>组卷策略：</strong>
                    <ul>
                        <li>知识点覆盖率最大化</li>
                        <li>难度梯度合理分布</li>
                        <li>避免相似题目重复</li>
                        <li>符合标准考试格式</li>
                    </ul>
                </p>
            </div>
        </div>
    </div>
</div>
