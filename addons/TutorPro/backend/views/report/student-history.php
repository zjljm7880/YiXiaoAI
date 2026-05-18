<?php

use common\helpers\Url;
use common\helpers\Html;
use addons\TutorPro\common\models\StudentReport;

/* @var $reports array */
/* @var $student \addons\TutorPro\common\models\TutorStudent */

$this->title = ($student ? $student->name : '') . ' - 历史报告';
$this->params['breadcrumbs'][] = ['label' => '报告列表', 'url' => Url::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="row">
    <div class="col-lg-10">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <?= $student ? Html::encode($student->name) : '' ?> 的学习报告历史
                </h3>
                <div class="box-tools pull-right">
                    <a href="<?= Url::to(['create']) ?>" class="btn btn-primary btn-sm">
                        <i class="fa fa-plus"></i> 生成新报告
                    </a>
                </div>
            </div>
            <div class="box-body table-responsive">
                <?php if (empty($reports)): ?>
                    <p class="text-muted text-center">暂无报告记录</p>
                <?php else: ?>
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>日期</th>
                                <th>科目</th>
                                <th>周期</th>
                                <th>完成作业</th>
                                <th>正确率</th>
                                <th>薄弱点</th>
                                <th>操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reports as $report): ?>
                                <tr>
                                    <td><?= $report->report_date ?></td>
                                    <td><?= $report->subject ? Html::encode($report->subject->name) : '-' ?></td>
                                    <td><?= StudentReport::getPeriodOptions()[$report->period] ?? $report->period ?></td>
                                    <td><?= $report->total_tasks ?> 题</td>
                                    <td>
                                        <?php 
                                        $color = $report->correct_rate >= 80 ? 'success' : ($report->correct_rate >= 60 ? 'warning' : 'danger');
                                        echo Html::tag('span', $report->correct_rate . '%', ['class' => "label label-{$color}"]);
                                        ?>
                                    </td>
                                    <td>
                                        <?= $report->weak_points ? Html::tag('span', '有', ['class' => 'label label-danger']) : '-' ?>
                                    </td>
                                    <td>
                                        <a href="<?= Url::to(['view', 'id' => $report->id]) ?>" class="btn btn-info btn-xs">
                                            查看
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
