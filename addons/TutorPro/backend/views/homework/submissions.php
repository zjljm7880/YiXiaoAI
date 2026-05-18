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
/* @var $summary array */

$this->title = '提交管理: ' . $homework->title;
$this->params['breadcrumbs'][] = ['label' => '作业管理', 'url' => ['index']];
$this->params['breadcrumbs'][] = ['label' => '作业详情', 'url' => ['view', 'id' => $homework->id]];
$this->params['breadcrumbs'][] = $this->title;

$submitStatusOptions = HomeworkSubmission::getSubmitStatusOptions();
$correctionStatusOptions = HomeworkSubmission::getCorrectionStatusOptions();
?>

<div class="homework-submissions">
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">
                <i class="fa fa-list"></i> <?= Html::encode($homework->title) ?> - 提交管理
            </h3>
            <div class="pull-right">
                <a class="btn btn-default btn-sm" href="<?= Url::to(['view', 'id' => $homework->id]) ?>">
                    <i class="fa fa-arrow-left"></i> 返回
                </a>
            </div>
        </div>

        <!-- 筛选 -->
        <div class="box-body" style="padding-bottom:0;">
            <?= Html::beginForm(['submissions', 'homework_id' => $homework->id], 'get', ['class' => 'form-inline']) ?>
            <div class="form-group">
                <select name="submit_status" class="form-control input-sm">
                    <option value="-1">全部状态</option>
                    <option value="0" <?= $submitStatus == 0 ? 'selected' : '' ?>>未提交</option>
                    <option value="1" <?= $submitStatus == 1 ? 'selected' : '' ?>>已提交</option>
                </select>
            </div>
            <div class="form-group">
                <select name="correction_status" class="form-control input-sm">
                    <option value="-1">全部批改</option>
                    <option value="0" <?= $correctionStatus == 0 ? 'selected' : '' ?>>待批改</option>
                    <option value="1" <?= $correctionStatus == 1 ? 'selected' : '' ?>>批改中</option>
                    <option value="2" <?= $correctionStatus == 2 ? 'selected' : '' ?>>已完成</option>
                </select>
            </div>
            <div class="form-group">
                <input type="text" name="search" class="form-control input-sm" placeholder="搜索学生姓名" value="<?= Html::encode($search ?? '') ?>">
            </div>
            <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-search"></i> 搜索</button>
            <?= Html::endForm() ?>
        </div>

        <!-- 汇总 -->
        <div class="box-body" style="padding-top:0; border-top:1px solid #eee;">
            <div class="row">
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-aqua"><i class="fa fa-users"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">总人数</span>
                            <span class="info-box-number"><?= $summary['total'] ?? 0 ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-green"><i class="fa fa-check"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">已提交</span>
                            <span class="info-box-number"><?= $summary['submitted'] ?? 0 ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-yellow"><i class="fa fa-edit"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">已批改</span>
                            <span class="info-box-number"><?= $summary['corrected'] ?? 0 ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="info-box">
                        <span class="info-box-icon bg-red"><i class="fa fa-times"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">未提交</span>
                            <span class="info-box-number"><?= $summary['not_submitted'] ?? 0 ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 提交列表 -->
        <div class="box-body" style="padding-top:0;">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th style="width:50;">#</th>
                        <th>学生姓名</th>
                        <th>提交状态</th>
                        <th>提交时间</th>
                        <th>批改状态</th>
                        <th>批改进度</th>
                        <th>总分</th>
                        <th>满分</th>
                        <th style="width:180;">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($submissions as $i => $sub): ?>
                    <tr class="<?= $sub['submit_status'] == 0 ? 'warning' : '' ?>">
                        <td><?= $i + 1 + ($page - 1) * $pageSize ?></td>
                        <td><?= Html::encode($sub['student_name']) ?></td>
                        <td>
                            <?= Html::tag('span', $submitStatusOptions[$sub['submit_status']] ?? '未知', [
                                'class' => 'label label-' . ($sub['submit_status'] == 1 ? 'success' : 'warning')
                            ]) ?>
                        </td>
                        <td><?= $sub['submit_at'] ? date('Y-m-d H:i', $sub['submit_at']) : '-' ?></td>
                        <td>
                            <?= Html::tag('span', $correctionStatusOptions[$sub['correction_status']] ?? '未知', [
                                'class' => 'label label-' . ($sub['correction_status'] == 2 ? 'success' : ($sub['correction_status'] == 1 ? 'info' : 'default'))
                            ]) ?>
                        </td>
                        <td><?= Html::encode($sub['correction_progress']) ?></td>
                        <td><?= $sub['total_score'] > 0 ? number_format($sub['total_score'], 1) : '-' ?></td>
                        <td><?= $sub['max_score'] > 0 ? number_format($sub['max_score'], 1) : '-' ?></td>
                        <td>
                            <?php if ($sub['submit_status'] == 1): ?>
                                <a class="btn btn-xs btn-info" href="<?= Url::to(['submission-detail', 'id' => $sub['id']]) ?>">
                                    <i class="fa fa-eye"></i> 查看
                                </a>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- 分页 -->
            <?php if ($pageCount > 1): ?>
            <div class="text-center" style="margin-top:15px;">
                <?= \yii\widgets\LinkPager::widget(['pagination' => $pagination, 'maxButtonCount' => 7]) ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?= \common\widgets\Alert::widget() ?>
