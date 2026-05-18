<?php

use common\helpers\Url;
use yii\widgets\ActiveForm;
use common\helpers\Html;
use addons\TutorPro\common\models\Homework;

/* @var $subjects array */
/* @var $students array */
/* @var $selectedStudent \addons\TutorPro\common\models\TutorStudent */
/* @var $report \addons\TutorPro\common\models\StudentReport */

$this->title = '创建个性化练习';
$this->params['breadcrumbs'][] = ['label' => '练习列表', 'url' => Url::to(['index'])];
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
                    
                    <div class="alert alert-info">
                        <h4><i class="fa fa-lightbulb"></i> 个性化练习说明</h4>
                        <p>个性化练习是根据学生的学习分析报告，为其定制针对性的练习题目。</p>
                        <p>选择学生后，系统会显示该学生的学习情况，您可以根据薄弱知识点生成练习。</p>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">选择学生</label>
                        <select name="student_id" id="student-select" class="form-control" required>
                            <option value="">请选择学生</option>
                            <?php foreach ($students as $student): ?>
                                <option value="<?= $student['id'] ?>" 
                                        data-class="<?= $student['class_id'] ?>"
                                        <?= $selectedStudent && $selectedStudent->id == $student['id'] ? 'selected' : '' ?>>
                                    <?= Html::encode($student['name']) ?> - <?= Html::encode($student['class']['name'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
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
                    
                    <?php if ($report): ?>
                    <div class="alert alert-warning">
                        <h4><i class="fa fa-chart-pie"></i> 学生学习分析</h4>
                        <table class="table table-condensed">
                            <tr>
                                <td><strong>正确率</strong></td>
                                <td><?= $report->correct_rate ?>%</td>
                            </tr>
                            <?php if ($report->weak_points): ?>
                            <tr>
                                <td><strong>薄弱知识点</strong></td>
                                <td><?= Html::encode($report->weak_points) ?></td>
                            </tr>
                            <?php endif; ?>
                            <?php if ($report->suggestions): ?>
                            <tr>
                                <td><strong>学习建议</strong></td>
                                <td><?= Html::encode($report->suggestions) ?></td>
                            </tr>
                            <?php endif; ?>
                        </table>
                        <p class="text-muted">建议根据上述薄弱知识点生成针对性的练习题目。</p>
                    </div>
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label class="control-label">练习类型</label>
                        <select name="type" class="form-control">
                            <?php foreach (Homework::getTypeOptions() as $key => $name): ?>
                                <option value="<?= $key ?>"><?= $name ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">练习标题</label>
                        <input type="text" name="title" class="form-control" 
                               placeholder="如：二元一次方程强化练习" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">练习说明</label>
                        <textarea name="content" class="form-control" rows="3" 
                                  placeholder="练习说明或要求（可选）"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">截止时间</label>
                        <input type="datetime-local" name="deadline" class="form-control" 
                               value="<?= date('Y-m-d\TH:i', strtotime('+7 days')) ?>">
                    </div>
                    
                    <hr>
                    <h4>题目设置</h4>
                    <p class="text-muted">请在下方输入题目（每行一道题，格式：题目内容|答案|难度）</p>
                    <textarea name="questions_text" class="form-control" rows="8" placeholder="1+1=?|2|1&#10;2x+3=5,求x|=1|2"></textarea>
                    <p class="help-block">格式：题目|答案|难度（1=简单,2=中等,3=困难）</p>
                    
                </div>
            </div>
            <div class="box-footer text-center">
                <button class="btn btn-primary" type="submit">
                    <i class="fa fa-paper-plane"></i> 创建并发送
                </button>
                <span class="btn btn-white" onclick="history.go(-1)">返回</span>
            </div>
            <?php ActiveForm::end(); ?>
        </div>
    </div>
</div>

<script>
document.getElementById('student-select').addEventListener('change', function() {
    var selected = this.options[this.selectedIndex];
    if (selected.value) {
        // 可以添加AJAX加载学生分析报告
        window.location.href = '<?= Url::to(['create']) ?>?student_id=' + selected.value;
    }
});
</script>
