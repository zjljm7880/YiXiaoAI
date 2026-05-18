<?php

use common\helpers\Html;
use common\helpers\Url;

/* @var $this yii\web\View */
/* @var $model \addons\TutorPro\common\models\Question */

$this->title = '题目详情';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor-pro/default/index']];
$this->params['breadcrumbs'][] = ['label' => '题目管理', 'url' => ['/tutor-pro/teacher/question']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <div class="col-md-8">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">题目内容</h3>
            </div>
            <div class="box-body">
                <table class="table table-bordered">
                    <tr>
                        <th style="width: 120px;">ID</th>
                        <td><?= $model->id ?></td>
                    </tr>
                    <tr>
                        <th>科目</th>
                        <td><?= $model->subject ?></td>
                    </tr>
                    <tr>
                        <th>年级</th>
                        <td><?= $model->grade_level ?></td>
                    </tr>
                    <tr>
                        <th>难度</th>
                        <td>
                            <?php
                            $level = $model->difficulty ?? 1;
                            echo str_repeat('★', $level) . str_repeat('☆', 5 - $level);
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th>题目文本</th>
                        <td><?= Html::encode($model->question_text) ?></td>
                    </tr>
                    <tr>
                        <th>答案</th>
                        <td><?= Html::encode($model->answer ?? '-') ?></td>
                    </tr>
                    <tr>
                        <th>解析</th>
                        <td><?= Html::encode($model->solution ?? '-') ?></td>
                    </tr>
                    <tr>
                        <th>来源</th>
                        <td><?= $model->source ?: '-' ?></td>
                    </tr>
                </table>
            </div>
            <div class="box-footer">
                <?= Html::a('AI解析', ['parse', 'id' => $model->id], [
                    'class' => 'btn btn-info'
                ]) ?>
                <?= Html::a('返回列表', ['question'], [
                    'class' => 'btn btn-default'
                ]) ?>
            </div>
        </div>
    </div>
</div>
