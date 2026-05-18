<?php

use common\helpers\Html;
use yii\base\Widget;
use yii\widgets\ActiveForm;
use addons\TutorPro\backend\assets\TutorProAsset;

TutorProAsset::register($this);

/* @var $this yii\web\View */

$this->title = '教案生成';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor-pro/default/index']];
$this->params['breadcrumbs'][] = ['label' => '备课辅助', 'url' => ['/tutor-pro/teacher/question']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <div class="col-md-8">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">生成教案</h3>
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
                
                <?= $form->field($model ?? new \stdClass(), 'chapter')->textInput(['placeholder' => '请输入章节名称']) ?>
                
                <?= $form->field($model ?? new \stdClass(), 'teaching_hours')->textInput(['type' => 'number', 'value' => 2, 'min' => 1]) ?>
                
                <?= $form->field($model ?? new \stdClass(), 'teaching_objective')->textarea(['rows' => 4, 'placeholder' => '请输入教学目标']) ?>
                
                <?= $form->field($model ?? new \stdClass(), 'key_points')->textarea(['rows' => 4, 'placeholder' => '请输入教学重点']) ?>
                
                <?= $form->field($model ?? new \stdClass(), 'difficult_points')->textarea(['rows' => 4, 'placeholder' => '请输入教学难点']) ?>
                
                <?= $form->field($model ?? new \stdClass(), 'teaching_method')->checkboxList([
                    '讲授法' => '讲授法',
                    '讨论法' => '讨论法',
                    '演示法' => '演示法',
                    '探究法' => '探究法',
                    '情景法' => '情景法',
                ]) ?>
                
                <div class="form-group">
                    <?= Html::submitButton('生成教案', ['class' => 'btn btn-primary']) ?>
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
                    <strong>教案生成功能：</strong><br><br>
                    1. 选择科目和年级<br>
                    2. 输入章节名称<br>
                    3. 设置课时数<br>
                    4. 填写教学目标、重点、难点<br>
                    5. 选择教学方法<br>
                    6. 点击"生成教案"按钮<br><br>
                    
                    AI将根据您提供的信息，自动生成一份完整的教案模板，包括：
                </p>
                <ul>
                    <li>教学目标</li>
                    <li>教学重点与难点</li>
                    <li>教学过程</li>
                    <li>课堂小结</li>
                    <li>作业布置</li>
                    <li>教学反思</li>
                </ul>
                <p class="text-muted">
                    生成后可下载Word/PDF格式文档，方便打印和修改。
                </p>
            </div>
        </div>
    </div>
</div>
