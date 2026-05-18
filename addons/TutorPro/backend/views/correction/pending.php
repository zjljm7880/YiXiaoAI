<?php

use common\helpers\Html;
use common\helpers\Url;
use yii\grid\GridView;
use addons\TutorPro\backend\assets\TutorProAsset;

TutorProAsset::register($this);

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = '待批改';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor-pro/default/index']];
$this->params['breadcrumbs'][] = ['label' => '批改记录', 'url' => ['/tutor-pro/correction/index']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <div class="col-md-12">
        <div class="box box-warning">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <i class="fa fa-clock-o"></i> 待批改任务
                    <span class="badge bg-yellow"><?= $dataProvider->pagination->totalCount ?></span>
                </h3>
                <div class="box-tools pull-right">
                    <?= Html::a('<i class="fa fa-refresh"></i> 刷新', ['pending'], [
                        'class' => 'btn btn-default btn-sm'
                    ]) ?>
                </div>
            </div>
            <div class="box-body table-responsive">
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
                            'label' => '作答图片',
                            'format' => 'raw',
                            'value' => function($model) {
                                if ($model->image_url) {
                                    return Html::img($model->image_url, [
                                        'style' => 'max-height:60px;',
                                        'class' => 'img-thumbnail'
                                    ]);
                                }
                                return '<span class="text-muted">无图片</span>';
                            }
                        ],
                        [
                            'attribute' => 'submitted_at',
                            'label' => '提交时间',
                            'format' => ['date', 'php:Y-m-d H:i:s'],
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
                                        'class' => 'btn btn-warning btn-xs'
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
