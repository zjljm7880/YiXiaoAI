<?php

use common\helpers\Url;
use common\helpers\Html;
use yii\widgets\ActiveForm;
use yii\helpers\ArrayHelper;
use addons\TutorPro\common\models\Subject;
use addons\TutorPro\common\models\TutorClass;
use addons\TutorPro\common\models\TutorStudent;

/* @var $this yii\web\View */
/* @var $form yii\widgets\ActiveForm */
/* @var $students array */
/* @var $subjects array */
/* @var $classList array */

$this->title = '发布作业';
$this->params['breadcrumbs'][] = ['label' => '作业管理', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="homework-create">
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title"><?= Html::encode($this->title) ?></h3>
        </div>
        <div class="box-body">
            <?php $form = ActiveForm::begin([
                'options' => ['enctype' => 'multipart/form-data'],
                'fieldConfig' => ['template' => "{label}\n{input}\n{error}", 'labelOptions' => ['class' => 'col-sm-3 control-label']],
            ]); ?>

            <div class="row">
                <!-- 基本信息 -->
                <div class="col-md-6">
                    <div class="panel panel-default">
                        <div class="panel-heading">基本信息</div>
                        <div class="panel-body">
                            <div class="form-group" style="margin-bottom:15px;">
                                <?= $form->field($model, 'title', ['labelOptions' => ['class' => 'col-sm-4 control-label']])->textInput([
                                    'maxlength' => true, 'placeholder' => '请输入作业标题', 'class' => 'form-control'
                                ])->label('作业标题') ?>
                            </div>
                            <div class="form-group" style="margin-bottom:15px;">
                                <?= $form->field($model, 'type', ['labelOptions' => ['class' => 'col-sm-4 control-label']])->dropDownList(
                                    \addons\TutorPro\common\models\Homework::getTypeOptions(),
                                    ['prompt' => '请选择类型', 'class' => 'form-control']
                                )->label('作业类型') ?>
                            </div>
                            <div class="form-group" style="margin-bottom:15px;">
                                <?= $form->field($model, 'subject_id', ['labelOptions' => ['class' => 'col-sm-4 control-label']])->dropDownList(
                                    ArrayHelper::map($subjects, 'id', 'name'),
                                    ['prompt' => '请选择科目', 'class' => 'form-control']
                                )->label('科目') ?>
                            </div>
                            <div class="form-group" style="margin-bottom:15px;">
                                <?= $form->field($model, 'status', ['labelOptions' => ['class' => 'col-sm-4 control-label']])->dropDownList(
                                    \addons\TutorPro\common\models\Homework::getStatusOptions(),
                                    ['class' => 'form-control']
                                )->label('状态') ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 发布设置 -->
                <div class="col-md-6">
                    <div class="panel panel-default">
                        <div class="panel-heading">发布设置</div>
                        <div class="panel-body">
                            <div class="form-group" style="margin-bottom:15px;">
                                <?= $form->field($model, 'publish_mode', ['labelOptions' => ['class' => 'col-sm-4 control-label']])->radioList(
                                    \addons\TutorPro\common\models\Homework::getPublishModeOptions(),
                                    ['class' => 'radio-inline', 'item' => function ($index, $label, $name, $checked, $value) {
                                        $checked = $checked ? 'checked' : '';
                                        return "<label class=\"radio-inline\"><input type=\"radio\" name=\"{$name}\" value=\"{$value}\" {$checked}> {$label}</label>";
                                    }]
                                )->label('发布方式') ?>
                            </div>

                            <!-- 班级选择（发布方式=班级时显示） -->
                            <div class="form-group" style="margin-bottom:15px;" id="class-selection" style="display:none;">
                                <label class="col-sm-4 control-label">选择班级</label>
                                <div class="col-sm-8">
                                    <?php foreach ($classList as $class): ?>
                                        <label class="checkbox-inline">
                                            <input type="checkbox" name="class_ids[]" value="<?= $class['id'] ?>">
                                            <?= Html::encode($class['name']) ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- 学生选择（发布方式=单发时显示） -->
                            <div class="form-group" style="margin-bottom:15px;" id="student-selection" style="display:none;">
                                <label class="col-sm-4 control-label">选择学生</label>
                                <div class="col-sm-8">
                                    <?php foreach ($students as $student): ?>
                                        <label class="checkbox-inline">
                                            <input type="checkbox" name="student_ids[]" value="<?= $student['id'] ?>">
                                            <?= Html::encode($student['name']) ?> (<?= Html::encode($student['class_name'] ?? '') ?>)
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="form-group" style="margin-bottom:15px;">
                                <?= $form->field($model, 'deadline', ['labelOptions' => ['class' => 'col-sm-4 control-label']])->textInput([
                                    'type' => 'datetime-local', 'class' => 'form-control', 'placeholder' => '选择截止时间'
                                ])->label('截止时间') ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 作业内容 -->
            <div class="row">
                <div class="col-md-12">
                    <div class="panel panel-default">
                        <div class="panel-heading">作业内容</div>
                        <div class="panel-body">
                            <?= $form->field($model, 'content', ['labelOptions' => ['class' => 'control-label']])->textarea([
                                'rows' => 4, 'class' => 'form-control', 'placeholder' => '请输入作业内容描述'
                            ])->label('内容描述') ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 题目列表 -->
            <div class="row">
                <div class="col-md-12">
                    <div class="panel panel-default">
                        <div class="panel-heading">
                            题目列表
                            <button type="button" class="btn btn-sm btn-success pull-right" id="add-question">
                                <i class="fa fa-plus"></i> 添加题目
                            </button>
                        </div>
                        <div class="panel-body">
                            <div id="questions-container">
                                <div class="question-item" style="border:1px solid #ddd; padding:10px; margin-bottom:10px; border-radius:4px;">
                                    <div class="row">
                                        <div class="col-sm-2">
                                            <input type="number" class="form-control input-sm" placeholder="题号" name="questions[0][num]" min="1">
                                        </div>
                                        <div class="col-sm-3">
                                            <select class="form-control input-sm" name="questions[0][type]">
                                                <option value="choice">选择题</option>
                                                <option value="fill">填空题</option>
                                                <option value="calculation">计算题</option>
                                                <option value="essay">作文</option>
                                                <option value="short_answer">简答题</option>
                                            </select>
                                        </div>
                                        <div class="col-sm-5">
                                            <input type="text" class="form-control input-sm" placeholder="题目内容" name="questions[0][stem]">
                                        </div>
                                        <div class="col-sm-2">
                                            <input type="text" class="form-control input-sm" placeholder="参考答案" name="questions[0][answer]">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 附件上传 -->
            <div class="row">
                <div class="col-md-12">
                    <div class="panel panel-default">
                        <div class="panel-heading">附件</div>
                        <div class="panel-body">
                            <input type="file" class="form-control" name="attachments[]" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.gif">
                            <small class="text-muted">支持 PDF, Word, Excel, PPT, 图片等格式</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 操作按钮 -->
            <div class="form-group" style="text-align:center; margin-top:20px;">
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="fa fa-paper-plane"></i> 发布作业
                </button>
                <a class="btn btn-default btn-lg" href="<?= Url::to(['index']) ?>">
                    <i class="fa fa-times"></i> 取消
                </a>
            </div>

            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>

<script>
// 发布方式切换
document.querySelector('input[name="Homework[publish_mode]"]').addEventListener('change', function() {
    document.getElementById('class-selection').style.display = this.value == '2' ? 'block' : 'none';
    document.getElementById('student-selection').style.display = this.value == '1' ? 'block' : 'none';
});

// 添加题目
var questionIndex = 1;
document.getElementById('add-question').addEventListener('click', function() {
    var container = document.getElementById('questions-container');
    var div = document.createElement('div');
    div.className = 'question-item';
    div.style.cssText = 'border:1px solid #ddd; padding:10px; margin-bottom:10px; border-radius:4px;';
    div.innerHTML = '<div class="row">' +
        '<div class="col-sm-2"><input type="number" class="form-control input-sm" placeholder="题号" name="questions[' + questionIndex + '][num]" min="1"></div>' +
        '<div class="col-sm-3"><select class="form-control input-sm" name="questions[' + questionIndex + '][type]"><option value="choice">选择题</option><option value="fill">填空题</option><option value="calculation">计算题</option><option value="essay">作文</option><option value="short_answer">简答题</option></select></div>' +
        '<div class="col-sm-5"><input type="text" class="form-control input-sm" placeholder="题目内容" name="questions[' + questionIndex + '][stem]"></div>' +
        '<div class="col-sm-2"><input type="text" class="form-control input-sm" placeholder="参考答案" name="questions[' + questionIndex + '][answer]"></div>' +
        '</div>';
    container.appendChild(div);
    questionIndex++;
});
</script>

<?= \common\widgets\Alert::widget() ?>
