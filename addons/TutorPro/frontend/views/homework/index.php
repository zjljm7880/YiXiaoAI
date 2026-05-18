<?php

use common\helpers\Url;
use common\helpers\Html;
use addons\TutorPro\common\models\Homework;

/* @var $this yii\web\View */
/* @var $homeworks array */
/* @var $pagination yii\data\Pagination */
/* @var $totalCount int */
/* @var $subjects array */
/* @var $subjectId int */
/* @var $student TutorStudent */

$this->title = '我的作业';
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="student-homework-index">
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">
                <i class="fa fa-book"></i> 我的作业
            </h3>
            <div class="pull-right">
                <span class="text-muted">欢迎, <?= Html::encode($student->name) ?></span>
            </div>
        </div>

        <!-- 科目筛选 -->
        <div class="box-body" style="padding-bottom:0;">
            <?= Html::beginForm(['index'], 'get', ['class' => 'form-inline']) ?>
            <div class="form-group">
                <select name="subject_id" class="form-control input-sm" style="width:120px;">
                    <option value="">全部科目</option>
                    <?php foreach ($subjects as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= $subjectId == $s['id'] ? 'selected' : '' ?>>
                            <?= Html::encode($s['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-search"></i> 筛选</button>
            <?= Html::endForm() ?>
        </div>

        <!-- 作业列表 -->
        <div class="box-body" style="padding-top:0;">
            <?php if (empty($homeworks)): ?>
                <div class="text-center text-muted" style="padding:40px;">
                    <i class="fa fa-inbox" style="font-size:48px; color:#ddd;"></i>
                    <p>暂无作业</p>
                </div>
            <?php else: ?>
                <?php foreach ($homeworks as $hw): ?>
                <div class="panel panel-default homework-card">
                    <div class="panel-heading">
                        <div class="row">
                            <div class="col-sm-7">
                                <h4 class="panel-title" style="margin:0;">
                                    <a href="<?= Url::to(['view', 'id' => $hw->id]) ?>">
                                        <?= Html::encode($hw->title) ?>
                                    </a>
                                </h4>
                                <small class="text-muted">
                                    <?= Html::encode($hw->subject ? $hw->subject->name : '') ?>
                                    &nbsp;|&nbsp;
                                    <?= $hw->getTypeName() ?>
                                </small>
                            </div>
                            <div class="col-sm-5 text-right">
                                <?php
                                $submission = \addons\TutorPro\common\models\HomeworkSubmission::find()
                                    ->where(['homework_id' => $hw->id, 'student_id' => $student->id])
                                    ->one();
                                $statusClass = '';
                                $statusText = '';
                                if ($submission) {
                                    if ($submission->correction_status == 2) {
                                        $statusClass = 'success';
                                        $statusText = '已批改 (得分: ' . number_format($submission->total_score, 1) . ')';
                                    } elseif ($submission->correction_status == 1) {
                                        $statusClass = 'info';
                                        $statusText = '批改中 (' . $submission->correction_progress . ')';
                                    } elseif ($submission->submit_status == 1) {
                                        $statusClass = 'warning';
                                        $statusText = '已提交，等待批改';
                                    } else {
                                        $statusClass = 'default';
                                        $statusText = '待提交';
                                    }
                                } else {
                                    $statusClass = 'danger';
                                    $statusText = '未提交';
                                }
                                $isExpired = $hw->isExpired();
                                ?>
                                <span class="label label-<?= $statusClass ?>"><?= $statusText ?></span>
                                <?php if ($isExpired): ?>
                                    <span class="label label-danger" style="margin-left:5px;">已截止</span>
                                <?php else: ?>
                                    <small class="text-muted">截止: <?= date('Y-m-d H:i', $hw->deadline) ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php if ($hw->content): ?>
                    <div class="panel-body">
                        <p style="margin:0; color:#666;"><?= nl2br(Html::encode(mb_substr($hw->content, 0, 100))) ?><?= mb_strlen($hw->content) > 100 ? '...' : '' ?></p>
                    </div>
                    <?php endif; ?>
                    <div class="panel-footer">
                        <a href="<?= Url::to(['view', 'id' => $hw->id]) ?>" class="btn btn-sm btn-primary">
                            <i class="fa fa-eye"></i> 查看详情
                        </a>
                        <?php if (!$submission || $submission->submit_status != 1): ?>
                            <a href="<?= Url::to(['view', 'id' => $hw->id]) ?>" class="btn btn-sm btn-success">
                                <i class="fa fa-upload"></i> 提交作业
                            </a>
                        <?php else: ?>
                            <a href="<?= Url::to(['view', 'id' => $hw->id]) ?>" class="btn btn-sm btn-info">
                                <i class="fa fa-edit"></i> 查看批改
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>

                <!-- 分页 -->
                <div class="text-center" style="margin-top:20px;">
                    <?= \yii\widgets\LinkPager::widget([
                        'pagination' => $pagination,
                        'maxButtonCount' => 7,
                        'prevPageLabel' => '<i class="fa fa-chevron-left"></i>',
                        'nextPageLabel' => '<i class="fa fa-chevron-right"></i>',
                    ]) ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
.homework-card { margin-bottom:15px; border-radius:8px; box-shadow:0 1px 3px rgba(0,0,0,0.1); }
.homework-card:hover { box-shadow:0 2px 8px rgba(0,0,0,0.15); }
.homework-card .panel-heading { background:#f8f9fa; border-bottom:none; }
.homework-card .panel-footer { background:#fafafa; border-top:none; }
</style>

<?= \common\widgets\Alert::widget() ?>
