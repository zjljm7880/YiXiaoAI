<?php

use common\helpers\Url;
use common\helpers\Html;
use yii\grid\GridView;
use addons\TutorPro\backend\assets\TutorProAsset;

TutorProAsset::register($this);

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = '学生分析报告';
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="row">
    <div class="col-sm-12">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <a class="btn btn-primary btn-sm" href="<?= Url::to(['create']) ?>">
                        <i class="fa fa-plus"></i> 生成报告
                    </a>
                </h3>
            </div>
            <div class="box-body table-responsive">
                <?= GridView::widget([
                    'dataProvider' => $dataProvider,
                    'tableOptions' => ['class' => 'table table-hover'],
                    'columns' => [
                        [
                            'attribute' => 'id',
                        ],
                        [
                            'label' => '学生',
                            'value' => function ($model) {
                                return $model->student ? $model->student->name : '-';
                            },
                        ],
                        [
                            'label' => '科目',
                            'value' => function ($model) {
                                return $model->subject ? $model->subject->name : '-';
                            },
                        ],
                        [
                            'attribute' => 'period',
                            'label' => '周期',
                            'value' => function ($model) {
                                return StudentReport::getPeriodOptions()[$model->period] ?? $model->period;
                            },
                        ],
                        [
                            'attribute' => 'correct_rate',
                            'label' => '正确率',
                            'format' => 'raw',
                            'value' => function ($model) {
                                $color = $model->correct_rate >= 80 ? 'success' : ($model->correct_rate >= 60 ? 'warning' : 'danger');
                                return Html::tag('span', $model->correct_rate . '%', ['class' => "label label-{$color}"]);
                            },
                        ],
                        [
                            'attribute' => 'report_date',
                            'label' => '报告日期',
                        ],
                        [
                            'header' => '操作',
                            'class' => 'yii\grid\ActionColumn',
                            'template' => '{view} {delete}',
                            'buttons' => [
                                'view' => function ($url, $model) {
                                    return Html::a('查看', ['view', 'id' => $model->id], [
                                        'class' => 'btn btn-info btn-sm',
                                    ]);
                                },
                                'delete' => function ($url, $model) {
                                    return Html::a('删除', ['delete', 'id' => $model->id], [
                                        'class' => 'btn btn-danger btn-sm',
                                        'data' => [
                                            'confirm' => '确定要删除吗？',
                                            'method' => 'post',
                                        ],
                                    ]);
                                },
                            ],
                        ],
                    ],
                ]); ?>
            </div>
        </div>
    </div>
</div>
