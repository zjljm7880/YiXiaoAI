<?php

use common\helpers\Url;
use common\helpers\Html;
use addons\TutorPro\common\models\Homework;
use addons\TutorPro\common\models\HomeworkSubmission;
use addons\TutorPro\common\models\HomeworkCorrectionProgress;

/* @var $this yii\web\View */
/* @var $homework Homework */
/* @var $submissions array */
/* @var $page int */
/* @var $totalCount int */

$this->title = '作业详情: ' . $homework->title;
$this->params['breadcrumbs'][] = ['label' => '作业管理', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;

$stats = $homework->getSubmissionStats();
$scoreStats = $homework->getScoreStats();
$statusOptions = Homework::getStatusOptions();
$submitStatusOptions = HomeworkSubmission::getSubmitStatusOptions();
$correctionStatusOptions = HomeworkSubmission::getCorrectionStatusOptions();
?>

<div class="homework-view">
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title"><?= Html::encode($homework->title) ?></h3>
            <div class="pull-right">
                <a class="btn btn-default btn-sm" href="<?= Url::to(['index']) ?>">
                    <i class="fa fa-arrow-left"></i> 返回列表
                </a>
            </div>
        </div>

        <!-- 基本信息 -->
        <div class="box-body">
            <div class="row">
                <div class="col-sm-3">
                    <strong>作业类型:</strong> <?= Html::tag('span', $homework->getTypeName(), ['class' => 'label label-info']) ?>
                </div>
                <div class="col-sm-3">
                    <strong>科目:</strong> <?= $homework->subject ? Html::encode($homework->subject->name) : '-' ?>
                </div>
                <div class="col-sm-3">
                    <strong>状态:</strong> <?= Html::tag('span', $homework->getStatusName(), ['class' => 'label label-' . ($homework->status == 1 ? 'success' : ($homework->status == 2 ? 'warning' : 'default'))]) ?>
                </div>
                <div class="col-sm-3">
                    <strong>截止时间:</strong> <?= $homework->deadline ? date('Y-m-d H:i', $homework->deadline) : '无' ?>
                </div>
            </div>
            <div class="row" style="margin-top:10px;">
                <div class="col-sm-3">
                    <strong>发布方式:</strong> <?= $homework->getPublishModeName() ?>
                </div>
                <div class="col-sm-3">
                    <strong>发布时间:</strong> <?= $homework->published_at ? date('Y-m-d H:i', $homework->published_at) : '-' ?>
                </div>
                <div class="col-sm-3">
                    <strong>创建时间:</strong> <?= date('Y-m-d H:i', $homework->created_at) ?>
                </div>
            </div>
        </div>
    </div>

    <!-- 作业内容 -->
    <?php if ($homework->content): ?>
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">作业内容</h3>
        </div>
        <div class="box-body">
            <div style="white-space:pre-wrap;"><?= nl2br(Html::encode($homework->content)) ?></div>
        </div>
    </div>
    <?php endif; ?>

    <!-- 题目列表 -->
    <?php $questions = $homework->questions ? json_decode($homework->questions, true) : []; ?>
    <?php if (!empty($questions)): ?>
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">题目列表 (<?= count($questions) ?>题)</h3>
        </div>
        <div class="box-body">
            <table class="table table-striped table-hover">
                <thead>
                    <tr>
                        <th>题号</th>
                        <th>题型</th>
                        <th>题目内容</th>
                        <th>参考答案</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($questions as $q): ?>
                    <tr>
                        <td><?= $q['num'] ?? '-' ?></td>
                        <td><?= $q['type'] ?? '-' ?></td>
                        <td><?= Html::encode($q['stem'] ?? '-') ?></td>
                        <td><?= Html::encode($q['answer'] ?? $q['correct_answer'] ?? '-') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- 附件 -->
    <?php $attachments = $homework->getAttachmentsArray(); ?>
    <?php if (!empty($attachments)): ?>
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">附件 (<?= count($attachments) ?>个)</h3>
        </div>
        <div class="box-body">
            <ul class="list-unstyled">
                <?php foreach ($attachments as $att): ?>
                <li>
                    <i class="fa fa-paperclip"></i>
                    <?= Html::encode($att['name'] ?? '文件') ?>
                    <?php if (!empty($att['url'])): ?>
                        <a href="<?= $att['url'] ?>" target="_blank" class="btn btn-xs btn-default">下载</a>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <!-- 提交统计 -->
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">提交统计</h3>
        </div>
        <div class="box-body">
            <div class="row">
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-aqua"><i class="fa fa-users"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">总人数</span>
                            <span class="info-box-number"><?= $stats['total'] ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-green"><i class="fa fa-check"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">已提交</span>
                            <span class="info-box-number"><?= $stats['submitted'] ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-yellow"><i class="fa fa-edit"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">已批改</span>
                            <span class="info-box-number"><?= $stats['corrected'] ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-blue"><i class="fa fa-percent"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">提交率</span>
                            <span class="info-box-number"><?= $stats['total'] > 0 ? round($stats['submitted'] / $stats['total'] * 100) : 0 ?>%</span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-orange"><i class="fa fa-percent"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">批改率</span>
                            <span class="info-box-number"><?= $stats['submitted'] > 0 ? round($stats['corrected'] / $stats['submitted'] * 100) : 0 ?>%</span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-red"><i class="fa fa-star"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">平均分</span>
                            <span class="info-box-number"><?= $scoreStats['avg_score'] > 0 ? number_format($scoreStats['avg_score'], 1) : '-' ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 操作按钮 -->
    <div class="box">
        <div class="box-body" style="text-align:center;">
            <a class="btn btn-success btn-lg" href="<?= Url::to(['submissions', 'homework_id' => $homework->id]) ?>">
                <i class="fa fa-list"></i> 查看提交详情
            </a>
            <a class="btn btn-warning btn-lg" href="<?= Url::to(['scores', 'homework_id' => $homework->id]) ?>">
                <i class="fa fa-bar-chart"></i> 成绩汇总
            </a>
            <a class="btn btn-danger btn-lg" href="<?= Url::to(['delete', 'id' => $homework->id]) ?>" data-confirm="确定要删除吗？" data-method="post">
                <i class="fa fa-trash"></i> 删除作业
            </a>
        </div>
    </div>
</div>

<?= \common\widgets\Alert::widget() ?>
