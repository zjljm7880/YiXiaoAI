<?php

use common\helpers\Url;
use common\helpers\Html;
use yii\grid\GridView;
use yii\widgets\Pjax;
use addons\TutorPro\common\models\Homework;
use addons\TutorPro\common\models\Subject;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $classId int */
/* @var $subjectId int */
/* @var $status int */

$this->title = '作业管理';
$this->params['breadcrumbs'][] = $this->title;

$subjects = Subject::find()->where(['status' => 1])->orderBy('sort')->all();
$statusOptions = Homework::getStatusOptions();
$typeOptions = Homework::getTypeOptions();
?>

<div class="homework-index">
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">
                <a class="btn btn-primary btn-sm" href="<?= Url::to(['create']) ?>">
                    <i class="fa fa-plus"></i> 发布作业
                </a>
            </h3>
        </div>

        <!-- 筛选栏 -->
        <div class="box-body" style="padding-bottom:0;">
            <?= Html::beginForm(['index'], 'get', ['class' => 'form-inline', 'id' => 'filter-form']) ?>
            <div class="form-group">
                <label>班级</label>
                <select name="class_id" class="form-control input-sm" style="width:150px;">
                    <option value="">全部班级</option>
                    <?php foreach ($classList ?? [] as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $classId == $c['id'] ? 'selected' : '' ?>>
                            <?= $c['name'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>科目</label>
                <select name="subject_id" class="form-control input-sm" style="width:120px;">
                    <option value="">全部科目</option>
                    <?php foreach ($subjects as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= $subjectId == $s['id'] ? 'selected' : '' ?>>
                            <?= $s['name'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>状态</label>
                <select name="status" class="form-control input-sm" style="width:120px;">
                    <option value="-1">全部状态</option>
                    <?php foreach ($statusOptions as $k => $v): ?>
                        <option value="<?= $k ?>" <?= $status == $k ? 'selected' : '' ?>><?= $v ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>类型</label>
                <select name="type" class="form-control input-sm" style="width:120px;">
                    <option value="">全部类型</option>
                    <?php foreach ($typeOptions as $k => $v): ?>
                        <option value="<?= $k ?>" <?= $type == $k ? 'selected' : '' ?>><?= $v ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-search"></i> 搜索</button>
            <a class="btn btn-sm btn-default" href="<?= Url::to(['index']) ?>"><i class="fa fa-refresh"></i> 重置</a>
            <?= Html::endForm() ?>
        </div>

        <!-- 统计概览 -->
        <div class="box-body" style="padding-top:0; border-top:1px solid #eee;">
            <div class="row">
                <div class="col-sm-3">
                    <div class="info-box">
                        <span class="info-box-icon bg-aqua"><i class="fa fa-file-text-o"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">总作业数</span>
                            <span class="info-box-number"><?= $totalCount ?? 0 ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="info-box">
                        <span class="info-box-icon bg-green"><i class="fa fa-paper-plane"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">已发布</span>
                            <span class="info-box-number"><?= $publishedCount ?? 0 ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="info-box">
                        <span class="info-box-icon bg-yellow"><i class="fa fa-check"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">进行中</span>
                            <span class="info-box-number"><?= $ongoingCount ?? 0 ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="info-box">
                        <span class="info-box-icon bg-red"><i class="fa fa-clock-o"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">已截止</span>
                            <span class="info-box-number"><?= $expiredCount ?? 0 ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 作业列表 -->
        <div class="box-body" style="padding-top:0;">
            <?php Pjax::begin(['id' => 'homework-pjax', 'enablePushState' => false]); ?>
            <?= GridView::widget([
                'dataProvider' => $dataProvider,
                'tableOptions' => ['class' => 'table table-hover'],
                'columns' => [
                    [
                        'attribute' => 'id',
                        'headerOptions' => ['width' => '60'],
                    ],
                    [
                        'attribute' => 'title',
                        'label' => '作业标题',
                        'format' => 'raw',
                        'value' => function ($model) {
                            return Html::a(Html::encode($model->title), ['view', 'id' => $model->id], [
                                'class' => 'text-bold',
                            ]);
                        },
                    ],
                    [
                        'label' => '类型',
                        'value' => function ($model) {
                            return Html::tag('span', $model->getTypeName(), [
                                'class' => 'label label-info'
                            ]);
                        },
                    ],
                    [
                        'label' => '班级',
                        'value' => function ($model) {
                            return $model->class ? Html::encode($model->class->name) : '-';
                        },
                    ],
                    [
                        'label' => '状态',
                        'format' => 'raw',
                        'value' => function ($model) {
                            $colorMap = [
                                0 => 'default', 1 => 'success', 2 => 'warning', 3 => 'danger', 4 => 'gray'
                            ];
                            $color = $colorMap[$model->status] ?? 'default';
                            return Html::tag('span', $model->getStatusName(), [
                                'class' => 'label label-' . $color
                            ]);
                        },
                    ],
                    [
                        'label' => '提交情况',
                        'format' => 'raw',
                        'value' => function ($model) {
                            $stats = $model->getSubmissionStats();
                            $rate = $stats['total'] > 0 ? round($stats['submitted'] / $stats['total'] * 100) : 0;
                            return '<div class="progress" style="margin-bottom:0; height:20px;">
                                <div class="progress-bar progress-bar-success" style="width:' . $rate . '%">'
                                . $stats['submitted'] . '/' . $stats['total'] . '</div>
                            </div>';
                        },
                    ],
                    [
                        'label' => '批改情况',
                        'format' => 'raw',
                        'value' => function ($model) {
                            $stats = $model->getSubmissionStats();
                            $rate = $stats['submitted'] > 0 ? round($stats['corrected'] / $stats['submitted'] * 100) : 0;
                            return '<div class="progress" style="margin-bottom:0; height:20px;">
                                <div class="progress-bar progress-bar-info" style="width:' . $rate . '%">'
                                . $stats['corrected'] . '/' . $stats['submitted'] . '</div>
                            </div>';
                        },
                    ],
                    [
                        'label' => '平均分',
                        'value' => function ($model) {
                            $stats = $model->getScoreStats();
                            return $stats['avg_score'] > 0 ? number_format($stats['avg_score'], 1) : '-';
                        },
                    ],
                    [
                        'label' => '截止时间',
                        'value' => function ($model) {
                            return $model->deadline ? date('Y-m-d H:i', $model->deadline) : '无';
                        },
                    ],
                    [
                        'label' => '发送时间',
                        'value' => function ($model) {
                            return date('Y-m-d H:i', $model->created_at);
                        },
                    ],
                    [
                        'header' => '操作',
                        'class' => 'yii\grid\ActionColumn',
                        'template' => '{view} {submissions} {score} {delete}',
                        'buttons' => [
                            'view' => function ($url, $model) {
                                return Html::a('<i class="fa fa-eye"></i>', ['view', 'id' => $model->id], [
                                    'class' => 'btn btn-info btn-xs',
                                    'title' => '查看详情',
                                ]);
                            },
                            'submissions' => function ($url, $model) {
                                return Html::a('<i class="fa fa-list"></i>', ['submissions', 'homework_id' => $model->id], [
                                    'class' => 'btn btn-success btn-xs',
                                    'title' => '查看提交',
                                ]);
                            },
                            'score' => function ($url, $model) {
                                return Html::a('<i class="fa fa-bar-chart"></i>', ['scores', 'homework_id' => $model->id], [
                                    'class' => 'btn btn-warning btn-xs',
                                    'title' => '成绩汇总',
                                ]);
                            },
                            'delete' => function ($url, $model) {
                                return Html::a('<i class="fa fa-trash"></i>', ['delete', 'id' => $model->id], [
                                    'class' => 'btn btn-danger btn-xs',
                                    'title' => '删除',
                                    'data' => ['confirm' => '确定要删除吗？', 'method' => 'post'],
                                ]);
                            },
                        ],
                    ],
                ],
            ]); ?>
            <?php Pjax::end(); ?>
        </div>
    </div>
</div>

<?= \common\widgets\Alert::widget() ?>
