<?php

use common\helpers\Url;
use common\helpers\Html;
use addons\TutorPro\common\models\Homework;

/* @var $this yii\web\View */
/* @var $homework Homework */
/* @var $scoreStats array */
/* @var $distribution array */
/* @var $studentScores array */
/* @var $summary array */

$this->title = '成绩汇总: ' . $homework->title;
$this->params['breadcrumbs'][] = ['label' => '作业管理', 'url' => ['index']];
$this->params['breadcrumbs'][] = ['label' => '作业详情', 'url' => ['view', 'id' => $homework->id]];
$this->params['breadcrumbs'][] = $this->title;

$maxScore = $scoreStats['max_score'] > 0 ? $scoreStats['max_score'] : 100;
?>

<div class="homework-scores">
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">
                <i class="fa fa-bar-chart"></i> <?= Html::encode($homework->title) ?> - 成绩汇总
            </h3>
            <div class="pull-right">
                <a class="btn btn-default btn-sm" href="<?= Url::to(['view', 'id' => $homework->id]) ?>">
                    <i class="fa fa-arrow-left"></i> 返回
                </a>
            </div>
        </div>

        <!-- 核心指标 -->
        <div class="box-body">
            <div class="row">
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-aqua"><i class="fa fa-users"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">应交人数</span>
                            <span class="info-box-number"><?= $summary['total_students'] ?? 0 ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-green"><i class="fa fa-check"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">已交人数</span>
                            <span class="info-box-number"><?= $summary['submitted_count'] ?? 0 ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-yellow"><i class="fa fa-edit"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">已批人数</span>
                            <span class="info-box-number"><?= $summary['corrected_count'] ?? 0 ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-blue"><i class="fa fa-calculator"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">平均分</span>
                            <span class="info-box-number" style="color:#3c8dbc; font-size:24px;"><?= number_format($scoreStats['avg_score'], 1) ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-green"><i class="fa fa-arrow-up"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">最高分</span>
                            <span class="info-box-number" style="color:#00a65a; font-size:24px;"><?= number_format($scoreStats['max_score'], 1) ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-red"><i class="fa fa-arrow-down"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">最低分</span>
                            <span class="info-box-number" style="color:#dd4b39; font-size:24px;"><?= number_format($scoreStats['min_score'], 1) ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 提交率 & 批改率 -->
            <div class="row" style="margin-top:15px;">
                <div class="col-sm-6">
                    <div class="progress" style="height:30px; margin-bottom:5px;">
                        <div class="progress-bar progress-bar-success" style="width:<?= $summary['submit_rate'] ?? 0 ?>%">
                            提交率: <?= $summary['submit_rate'] ?? 0 ?>%
                        </div>
                    </div>
                    <small class="text-muted"><?= $summary['submitted_count'] ?? 0 ?> / <?= $summary['total_students'] ?? 0 ?> 人</small>
                </div>
                <div class="col-sm-6">
                    <div class="progress" style="height:30px; margin-bottom:5px;">
                        <div class="progress-bar progress-bar-info" style="width:<?= $summary['correction_rate'] ?? 0 ?>%">
                            批改率: <?= $summary['correction_rate'] ?? 0 ?>%
                        </div>
                    </div>
                    <small class="text-muted"><?= $summary['corrected_count'] ?? 0 ?> / <?= $summary['submitted_count'] ?? 0 ?> 人</small>
                </div>
            </div>
        </div>
    </div>

    <!-- 分数分布 -->
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">分数分布</h3>
        </div>
        <div class="box-body">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>分数段</th>
                        <th>人数</th>
                        <th>占比</th>
                        <th>分布图</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $totalScored = array_sum($distribution ?? []);
                    $colors = ['100-90' => 'bg-green', '89-80' => 'bg-aqua', '79-70' => 'bg-yellow', '69-60' => 'bg-orange', '59-0' => 'bg-red'];
                    $labels = ['100-90' => '优秀 (90-100)', '89-80' => '良好 (80-89)', '79-70' => '中等 (70-79)', '69-60' => '及格 (60-69)', '59-0' => '不及格 (0-59)'];
                    foreach ($distribution ?? [] as $range => $count):
                        $percent = $totalScored > 0 ? round($count / $totalScored * 100, 1) : 0;
                    ?>
                    <tr>
                        <td><?= $labels[$range] ?? $range ?></td>
                        <td><?= $count ?></td>
                        <td><?= $percent ?>%</td>
                        <td style="width:40%;">
                            <div class="progress" style="height:20px; margin-bottom:0;">
                                <div class="progress-bar <?= $colors[$range] ?? 'bg-gray' ?>" style="width:<?= min($percent * 3, 100) ?>%">
                                </div>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 学生成绩明细 -->
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">学生成绩明细</h3>
        </div>
        <div class="box-body">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th style="width:60;">排名</th>
                        <th>学生姓名</th>
                        <th>得分</th>
                        <th>满分</th>
                        <th>得分率</th>
                        <th>批改状态</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($studentScores ?? [] as $score): ?>
                    <tr>
                        <td>
                            <?php if ($score['rank'] <= 3): ?>
                                <span class="label label-<?= $score['rank'] == 1 ? 'warning' : ($score['rank'] == 2 ? 'default' : 'bg-orange) ?>">
                                    <?= $score['rank'] ?>
                                </span>
                            <?php else: ?>
                                <?= $score['rank'] ?>
                            <?php endif; ?>
                        </td>
                        <td><?= Html::encode($score['student_name']) ?></td>
                        <td><strong><?= number_format($score['total_score'], 1) ?></strong></td>
                        <td><?= number_format($score['max_score'], 1) ?></td>
                        <td>
                            <?php $rate = $score['max_score'] > 0 ? round($score['total_score'] / $score['max_score'] * 100) : 0; ?>
                            <span class="label label-<?= $rate >= 90 ? 'success' : ($rate >= 60 ? 'warning' : 'danger) ?>">
                                <?= $rate ?>%
                            </span>
                        </td>
                        <td>
                            <?= Html::tag('span', $score['correction_status_name'], [
                                'class' => 'label label-' . ($score['correction_status'] == 2 ? 'success' : 'default')
                            ]) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?= \common\widgets\Alert::widget() ?>
