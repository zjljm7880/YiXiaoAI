<?php

use common\helpers\Html;
use common\helpers\Url;

/* @var $this yii\web\View */
/* @var $model \addons\TutorPro\common\models\StudentAnswer */

$this->title = '批改详情';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor-pro/default/index']];
$this->params['breadcrumbs'][] = ['label' => '批改记录', 'url' => ['/tutor-pro/correction/index']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <div class="col-md-8">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">作答图片</h3>
            </div>
            <div class="box-body text-center">
                <?php if ($model->image_url): ?>
                    <img src="<?= $model->image_url ?>" class="img-responsive" style="max-height: 500px; margin: 0 auto;">
                <?php else: ?>
                    <p class="text-muted">暂无图片</p>
                <?php endif; ?>
            </div>
        </div>
        
        <?php if ($model->result): ?>
        <div class="box box-info">
            <div class="box-header with-border">
                <h3 class="box-title">批改结果</h3>
            </div>
            <div class="box-body">
                <?php 
                $result = is_string($model->result) ? json_decode($model->result, true) : $model->result;
                if (is_array($result)): 
                ?>
                    <table class="table table-bordered">
                        <tr>
                            <th style="width: 120px;">是否正确</th>
                            <td>
                                <?php if ($model->is_correct): ?>
                                    <span class="label label-success"><i class="fa fa-check"></i> 正确</span>
                                <?php else: ?>
                                    <span class="label label-danger"><i class="fa fa-times"></i> 错误</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <th>置信度</th>
                            <td><?= round(($model->confidence ?? 0) * 100) ?>%</td>
                        </tr>
                        <?php if (isset($result['correct_answer'])): ?>
                        <tr>
                            <th>正确答案</th>
                            <td><?= Html::encode($result['correct_answer']) ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if (isset($result['student_answer'])): ?>
                        <tr>
                            <th>学生答案</th>
                            <td><?= Html::encode($result['student_answer']) ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if (isset($result['explanation'])): ?>
                        <tr>
                            <th>解析</th>
                            <td><?= Html::encode($result['explanation']) ?></td>
                        </tr>
                        <?php endif; ?>
                    </table>
                <?php else: ?>
                    <pre><?= Html::encode($model->result) ?></pre>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="col-md-4">
        <div class="box box-default">
            <div class="box-header with-border">
                <h3 class="box-title">基本信息</h3>
            </div>
            <div class="box-body">
                <table class="table table-striped">
                    <tr>
                        <td style="width: 100px;"><strong>ID</strong></td>
                        <td><?= $model->id ?></td>
                    </tr>
                    <tr>
                        <td><strong>用户ID</strong></td>
                        <td><?= $model->user_id ?></td>
                    </tr>
                    <tr>
                        <td><strong>题目ID</strong></td>
                        <td><?= $model->question_id ?? '-' ?></td>
                    </tr>
                    <tr>
                        <td><strong>批次ID</strong></td>
                        <td><?= $model->batch_id ?: '-' ?></td>
                    </tr>
                    <tr>
                        <td><strong>提交时间</strong></td>
                        <td><?= date('Y-m-d H:i:s', $model->submitted_at) ?></td>
                    </tr>
                </table>
            </div>
            <div class="box-footer">
                <?= Html::a('重新批改', ['reset', 'id' => $model->id], [
                    'class' => 'btn btn-warning',
                    'data-confirm' => '确定要重新批改吗？'
                ]) ?>
                <?= Html::a('返回列表', ['index'], [
                    'class' => 'btn btn-default'
                ]) ?>
            </div>
        </div>
    </div>
</div>
