<?php

use common\helpers\Url;
use yii\widgets\ActiveForm;
use common\helpers\Html;
use addons\TutorPro\common\models\TutorClass;
use addons\TutorPro\common\models\Subject;

$this->title = $model->isNewRecord ? '添加班级' : '编辑班级';
$this->params['breadcrumbs'][] = ['label' => '班级列表', 'url' => Url::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

// 获取年级选项
$gradeOptions = TutorClass::getGradeOptions();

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
                    <?= $form->field($model, 'name')->textInput(['maxlength' => true, 'placeholder' => '如：初一(1)班']) ?>
                    
                    <?= $form->field($model, 'grade')->dropDownList($gradeOptions, [
                        'prompt' => '请选择年级',
                    ]) ?>
                    
                    <hr>
                    <h4>班级教师分配</h4>
                    <p class="text-muted">设置该班级的任课教师和各科目教师</p>
                    
                    <div class="form-group">
                        <label class="control-label">班主任</label>
                        <select name="head_teacher_id" class="form-control">
                            <option value="">请选择班主任</option>
                            <?php foreach ($headTeacherOptions as $id => $name): ?>
                                <?php 
                                $selected = false;
                                foreach ($classTeachers as $ct) {
                                    if ($ct['teacher_id'] == $id && $ct['is_class_teacher'] == 1) {
                                        $selected = true;
                                        break;
                                    }
                                }
                                ?>
                                <option value="<?= $id ?>" <?= $selected ? 'selected' : '' ?>><?= $name ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="control-label">科目任课教师</label>
                        <table class="table table-bordered">
                            <thead>
                                <tr>
                                    <th width="30%">科目</th>
                                    <th width="50%">任课教师</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                // 预获取所有科目的code映射
                                $subjectCodes = [];
                                foreach ($subjects as $subjectId => $subjectName) {
                                    $subjectModel = Subject::findOne($subjectId);
                                    $subjectCodes[$subjectId] = $subjectModel ? $subjectModel->code : '';
                                }
                                ?>
                                <?php foreach ($subjects as $subjectId => $subjectName): ?>
                                    <tr>
                                        <td><?= Html::encode($subjectName) ?></td>
                                        <td>
                                            <select name="teacher_subject[<?= $subjectId ?>]" class="form-control">
                                                <option value="">请选择教师</option>
                                                <?php 
                                                $subjectCode = $subjectCodes[$subjectId] ?? '';
                                                
                                                foreach ($teachers as $teacher): 
                                                    // 教师 subjects 存储的是科目 code
                                                    if ($teacher['subjects'] == $subjectCode):
                                                        $selected = false;
                                                        foreach ($classTeachers as $ct) {
                                                            if ($ct['teacher_id'] == $teacher['id'] && $ct['subject_id'] == $subjectId) {
                                                                $selected = true;
                                                                break;
                                                            }
                                                        }
                                                ?>
                                                    <option value="<?= $teacher['id'] ?>" <?= $selected ? 'selected' : '' ?>><?= Html::encode($teacher['name']) ?></option>
                                                <?php 
                                                    endif;
                                                endforeach; 
                                                ?>
                                            </select>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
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
