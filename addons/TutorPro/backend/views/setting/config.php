<?php

use common\helpers\Html;
use yii\widgets\ActiveForm;
use addons\TutorPro\backend\assets\TutorProAsset;

TutorProAsset::register($this);

/* @var $this yii\web\View */
/* @var $model \addons\TutorPro\common\models\SettingForm */
/* @var $configs array */

$this->title = '参数设置';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor-pro/default/index']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <div class="col-md-12">
        <div class="nav-tabs-custom">
            <ul class="nav nav-tabs">
                <li class="active">
                    <a href="#tab_1" data-toggle="tab">基本设置</a>
                </li>
                <li>
                    <a href="#tab_2" data-toggle="tab">阿里云配置</a>
                </li>
                <li>
                    <a href="#tab_3" data-toggle="tab">AI模型配置</a>
                </li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane active" id="tab_1">
                    <div class="box box-primary">
                        <div class="box-body">
                            <?php $form = ActiveForm::begin(); ?>
                            
                            <?= $form->field($model, 'app_name')->textInput([
                                'placeholder' => '应用名称'
                            ]) ?>
                            
                            <?= $form->field($model, 'default_subject')->dropDownList([
                                '数学' => '数学',
                                '语文' => '语文',
                                '英语' => '英语',
                                '物理' => '物理',
                                '化学' => '化学',
                            ], [
                                'prompt' => '请选择默认科目'
                            ]) ?>
                            
                            <?= $form->field($model, 'default_grade')->textInput([
                                'placeholder' => '如：一年级、高二'
                            ]) ?>
                            
                            <?= $form->field($model, 'auto_generate_report')->checkbox([
                                'label' => '自动生成学习报告'
                            ]) ?>
                            
                            <?= $form->field($model, 'enable_voice')->checkbox([
                                'label' => '启用语音播报'
                            ]) ?>
                            
                            <div class="form-group">
                                <?= Html::submitButton('保存', ['class' => 'btn btn-primary']) ?>
                            </div>
                            
                            <?php ActiveForm::end(); ?>
                        </div>
                    </div>
                </div>
                
                <div class="tab-pane" id="tab_2">
                    <div class="box box-success">
                        <div class="box-body">
                            <?php $form = ActiveForm::begin(['action' => ['aliyun']]); ?>
                            
                            <?= $form->field($model, 'access_key_id')->textInput([
                                'placeholder' => '阿里云AccessKey ID'
                            ])->label('AccessKey ID') ?>

                            <?= $form->field($model, 'access_key_secret')->passwordInput([
                                'placeholder' => '阿里云AccessKey Secret'
                            ])->label('AccessKey Secret') ?>

                            <?= $form->field($model, 'workspace_id')->textInput([
                                'placeholder' => '百炼业务空间ID'
                            ])->label('百炼workspaceId') ?>
                            
                            <?= $form->field($model, 'oss_bucket')->textInput([
                                'placeholder' => 'OSS Bucket名称'
                            ])->label('OSS Bucket') ?>
                            
                            <?= $form->field($model, 'oss_endpoint')->textInput([
                                'placeholder' => 'OSS Endpoint'
                            ])->label('OSS Endpoint') ?>
                            
                            <?= $form->field($model, 'dashscope_api_key')->passwordInput([
                                'placeholder' => '通义千问API Key'
                            ])->label('通义千问API Key') ?>
                            
                            <div class="form-group">
                                <?= Html::submitButton('保存', ['class' => 'btn btn-success']) ?>
                            </div>
                            
                            <?php ActiveForm::end(); ?>
                        </div>
                    </div>
                </div>
                
                <div class="tab-pane" id="tab_3">
                    <div class="box box-info">
                        <div class="box-body">
                            <?php $form = ActiveForm::begin(['action' => ['model']]); ?>
                            
                            <?= $form->field($model, 'ocr_model')->dropDownList([
                                'qwen-vl-ocr-latest' => 'qwen-vl-ocr-latest (推荐)',
                                'qwen-vl-plus' => 'qwen-vl-plus',
                            ])->label('OCR模型') ?>
                            
                            <?= $form->field($model, 'correction_model')->dropDownList([
                                'qwen3-vl-flash' => 'qwen3-vl-flash (性价比最高)',
                                'qwen-vl-plus' => 'qwen-vl-plus',
                                'qvq-max' => 'qvq-max (深度推理)',
                            ])->label('批改模型') ?>
                            
                            <?= $form->field($model, 'use_batch_api')->checkbox([
                                'label' => '使用Batch批量API（价格减半，适合非实时场景）'
                            ]) ?>
                            
                            <div class="form-group">
                                <?= Html::submitButton('保存', ['class' => 'btn btn-info']) ?>
                            </div>
                            
                            <?php ActiveForm::end(); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
