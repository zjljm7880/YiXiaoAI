<?php

use common\helpers\Html;
use common\helpers\Url;
use yii\grid\GridView;
use common\enums\StatusEnum;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = '已批改任务';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor-pro/default/index']];
$this->params['breadcrumbs'][] = ['label' => '批改任务', 'url' => ['/tutor-pro/correction/index']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <div class="col-md-12">
        <div class="box box-success">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <i class="fa fa-check-circle"></i> 已批改任务
                </h3>
            </div>
            <div class="box-body">
                <?= GridView::widget([
                    'dataProvider' => $dataProvider,
                    'columns' => [
                        [
                            'attribute' => 'id',
                            'headerOptions' => ['style' => 'width:80px;'],
                        ],
                        [
                            'attribute' => 'user_id',
                            'label' => '用户ID',
                            'headerOptions' => ['style' => 'width:100px;'],
                        ],
                        [
                            'attribute' => 'image_url',
                            'label' => '图片',
                            'format' => 'raw',
                            'value' => function($model) {
                                if ($model->image_url) {
                                    return Html::img($model->image_url, [
                                        'style' => 'max-width:80px;max-height:50px;',
                                        'class' => 'img-thumbnail'
                                    ]);
                                }
                                return '-';
                            }
                        ],
                        [
                            'attribute' => 'is_correct',
                            'label' => '批改结果',
                            'format' => 'raw',
                            'value' => function($model) {
                                if ($model->is_correct === 1) {
                                    return '<span class="label label-success"><i class="fa fa-check"></i> 正确</span>';
                                }
                                return '<span class="label label-danger"><i class="fa fa-times"></i> 错误</span>';
                            }
                        ],
                        [
                            'attribute' => 'confidence',
                            'label' => '置信度',
                            'format' => 'raw',
                            'value' => function($model) {
                                $percent = round(($model->confidence ?? 0) * 100);
                                $color = $percent >= 95 ? 'success' : ($percent >= 80 ? 'warning' : 'danger');
                                return '<span class="label label-' . $color . '">' . $percent . '%</span>';
                            }
                        ],
                        [
                            'attribute' => 'completed_at',
                            'label' => '批改时间',
                            'format' => ['date', 'php:Y-m-d H:i'],
                            'headerOptions' => ['style' => 'width:160px;'],
                        ],
                        [
                            'header' => '操作',
                            'class' => 'yii\grid\ActionColumn',
                            'template' => '{view} {reset}',
                            'buttons' => [
                                'view' => function($url, $model, $key) {
                                    return Html::a('查看', ['view', 'id' => $model->id], [
                                        'class' => 'btn btn-primary btn-xs'
                                    ]);
                                },
                                'reset' => function($url, $model, $key) {
                                    return Html::a('重新批改', ['reset', 'id' => $model->id], [
                                        'class' => 'btn btn-warning btn-xs',
                                        'data-confirm' => '确定要重新批改吗？'
                                    ]);
                                },
                            ]
                        ],
                    ],
                ]); ?>
            </div>
        </div>
    </div>
</div>
