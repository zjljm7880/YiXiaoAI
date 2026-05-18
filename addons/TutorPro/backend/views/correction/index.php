<?php

use common\helpers\Html;
use common\helpers\Url;
use yii\grid\GridView;
use common\enums\StatusEnum;
use addons\TutorPro\backend\assets\TutorProAsset;

TutorProAsset::register($this);

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = '批改记录';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor-pro/default/index']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <div class="col-md-12">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">批改记录列表</h3>
                <div class="box-tools pull-right">
                    <?= Html::a('<i class="fa fa-refresh"></i> 刷新', ['index'], [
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
                                return '-';
                            }
                        ],
                        [
                            'attribute' => 'is_correct',
                            'label' => '结果',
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
                                $color = $percent >= 90 ? 'success' : ($percent >= 70 ? 'warning' : 'danger');
                                return "<span class='text-{$color}'>{$percent}%</span>";
                            }
                        ],
                        [
                            'attribute' => 'status',
                            'label' => '状态',
                            'format' => 'raw',
                            'value' => function($model) {
                                return StatusEnum::getStatusHtml($model->status);
                            }
                        ],
                        [
                            'attribute' => 'submitted_at',
                            'label' => '提交时间',
                            'format' => ['date', 'php:Y-m-d H:i'],
                            'headerOptions' => ['style' => 'width:160px;'],
                        ],
                        [
                            'header' => '操作',
                            'class' => 'yii\grid\ActionColumn',
                            'template' => '{view}',
                            'buttons' => [
                                'view' => function($url, $model, $key) {
                                    return Html::a('查看', ['view', 'id' => $model->id], [
                                        'class' => 'btn btn-primary btn-xs'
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
