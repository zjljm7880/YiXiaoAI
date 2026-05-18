<?php

use common\helpers\Url;
use yii\widgets\ActiveForm;
use common\helpers\Html;
use addons\TutorPro\common\models\StudentReport;

/* @var $students array */
/* @var $subjects array */

$this->title = '生成学生分析报告';
$this->params['breadcrumbs'][] = ['label' => '报告列表', 'url' => Url::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="row">
    <div class="col-lg-8">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title"><?= Html::encode($this->title) ?></h3>
            </div>
            <?php $form = ActiveForm::begin([]); ?>
            <div class="box-body">
                <div class="col-sm-12">
                    
                    <div class="form-group">
                        <label class="control-label">选择学生</label>
                        <select name="student_id" class="form-control" required>
                            <option value="">请选择学生</option>
                            <?php foreach ($students as $student): ?>
                                <option value="<?= $student['id'] ?>" data-class="<?= $student['class_id'] ?>">
                                    <?= Html::encode($student['name']) ?> - <?= Html::encode($student['class']['name'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <input type="hidden" name="class_id" id="class-id">
                    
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
                        <label class="control-label">统计周期</label>
                        <select name="period" class="form-control">
                            <?php foreach (StudentReport::getPeriodOptions() as $key => $name): ?>
                                <option value="<?= $key ?>"><?= $name ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="row">
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label class="control-label">完成作业数</label>
                                <input type="number" name="total_tasks" class="form-control" 
                                       value="0" min="0">
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <div class="form-group">
                                <label class="control-label">正确率 (%)</label>
                                <input type="number" name="correct_rate" class="form-control" 
                                       value="0" min="0" max="100" step="0.1">
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">薄弱知识点</label>
                        <textarea name="weak_points" class="form-control" rows="2"
                                  placeholder="如：二元一次方程、分式运算"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">擅长知识点</label>
                        <textarea name="strong_points" class="form-control" rows="2"
                                  placeholder="如：一元一次方程、整式乘法"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">学习建议</label>
                        <textarea name="suggestions" class="form-control" rows="3"
                                  placeholder="针对性的学习提升建议"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">AI分析详情（可选）</label>
                        <textarea name="ai_analysis" class="form-control" rows="4"
                                  placeholder="详细的AI分析结果..."></textarea>
                        <p class="help-block">可以粘贴AI分析工具返回的详细分析结果</p>
                    </div>
                    
                </div>
            </div>
            <div class="box-footer text-center">
                <button class="btn btn-primary" type="submit">
                    <i class="fa fa-save"></i> 生成报告
                </button>
                <span class="btn btn-white" onclick="history.go(-1)">返回</span>
            </div>
            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>

<script>
document.querySelector('select[name="student_id"]').addEventListener('change', function() {
    var selected = this.options[this.selectedIndex];
    document.getElementById('class-id').value = selected.dataset.class || '';
});
</script>
