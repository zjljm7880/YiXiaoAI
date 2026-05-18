<?php

use common\helpers\Url;
use yii\widgets\ActiveForm;
use common\helpers\Html;
use addons\TutorPro\common\models\Homework;

/* @var $students array */
/* @var $subjects array */

$this->title = '批量发送作业';
$this->params['breadcrumbs'][] = ['label' => '作业列表', 'url' => Url::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="row">
    <div class="col-lg-8">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">批量发送作业给学生</h3>
            </div>
            <?php $form = ActiveForm::begin([]); ?>
            <div class="box-body">
                <div class="col-sm-12">
                    
                    <div class="alert alert-info">
                        <i class="fa fa-info-circle"></i> 提示：批量发送会将同一作业发送给多名学生。
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">选择学生（可多选）</label>
                        <select name="student_ids[]" id="student-select" class="form-control" multiple size="8" required>
                            <?php 
                            $currentClass = '';
                            foreach ($students as $student): 
                                $className = $student['class']['name'] ?? '未分班';
                                if ($className != $currentClass) {
                                    if ($currentClass !== '') {
                                        echo '</optgroup>';
                                    }
                                    echo '<optgroup label="' . Html::encode($className) . '">';
                                    $currentClass = $className;
                                }
                            ?>
                                <option value="<?= $student['id'] ?>"><?= Html::encode($student['name']) ?></option>
                            <?php endforeach; ?>
                            <?php if ($currentClass !== ''): ?>
                                </optgroup>
                            <?php endif; ?>
                        </select>
                        <p class="help-block">按住 Ctrl 或 Command 键可多选</p>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">科目</label>
                        <select name="subject_id" class="form-control" required>
                            <option value="">请选择科目</option>
                            <?php foreach ($subjects as $subject): ?>
                                <option value="<?= $subject->id ?>"><?= Html::encode($subject->name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">作业类型</label>
                        <select name="type" class="form-control">
                            <?php foreach (Homework::getTypeOptions() as $key => $name): ?>
                                <option value="<?= $key ?>"><?= $name ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">作业标题</label>
                        <input type="text" name="title" class="form-control" required
                               placeholder="如：周末作业">
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">作业内容</label>
                        <textarea name="content" class="form-control" rows="4"
                                  placeholder="作业要求或说明"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">截止时间（可选）</label>
                        <input type="datetime-local" name="deadline" class="form-control"
                               value="<?= date('Y-m-d\TH:i', strtotime('+3 days')) ?>">
                    </div>
                    
                </div>
            </div>
            <div class="box-footer text-center">
                <button class="btn btn-success" type="submit">
                    <i class="fa fa-paper-plane"></i> 批量发送
                </button>
                <span class="btn btn-white" onclick="history.go(-1)">返回</span>
            </div>
            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>
