<?php

use common\helpers\Html;
use common\helpers\Url;
use yii\grid\GridView;
use common\enums\StatusEnum;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = '待复习错题';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor-pro/default/index']];
$this->params['breadcrumbs'][] = ['label' => '错题管理', 'url' => ['/tutor-pro/mistake/index']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <div class="col-md-12">
        <div class="box box-warning">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <i class="fa fa-clock-o"></i> 待复习错题
                    <span class="badge bg-yellow"><?= $dataProvider->totalCount ?></span>
                </h3>
                <div class="box-tools pull-right">
                    <?= Html::a('<i class="fa fa-refresh"></i> 刷新', ['pending'], [
                        'class' => 'btn btn-default btn-sm'
                    ]) ?>
                </div>
            </div>
            <div class="box-body">
                <?php if ($dataProvider->totalCount > 0): ?>
                    <?= GridView::widget([
                        'dataProvider' => $dataProvider,
                        'columns' => [
                            [
                                'class' => 'yii\grid\CheckboxColumn',
                                'name' => 'id',
                            ],
                            [
                                'attribute' => 'id',
                                'headerOptions' => ['style' => 'width:80px;'],
                            ],
                            [
                                'attribute' => 'user_id',
                                'label' => '学生ID',
                                'headerOptions' => ['style' => 'width:100px;'],
                            ],
                            [
                                'attribute' => 'question_id',
                                'label' => '题目ID',
                                'headerOptions' => ['style' => 'width:100px;'],
                            ],
                            [
                                'attribute' => 'mistake_type',
                                'label' => '错误类型',
                            ],
                            [
                                'attribute' => 'review_count',
                                'label' => '复习次数',
                                'headerOptions' => ['style' => 'width:100px;'],
                            ],
                            [
                                'attribute' => 'next_review_at',
                                'label' => '到期时间',
                                'format' => 'raw',
                                'value' => function($model) {
                                    $time = $model->next_review_at;
                                    if ($time <= time()) {
                                        return '<span class="text-red text-bold">已到期</span>';
                                    }
                                    $diff = $time - time();
                                    if ($diff < 3600) {
                                        return '<span class="text-orange">' . ceil($diff / 60) . '分钟后</span>';
                                    }
                                    if ($diff < 86400) {
                                        return '<span class="text-orange">' . ceil($diff / 3600) . '小时后</span>';
                                    }
                                    return date('m-d H:i', $time);
                                }
                            ],
                            [
                                'header' => '操作',
                                'class' => 'yii\grid\ActionColumn',
                                'template' => '{view} {mastered}',
                                'buttons' => [
                                    'view' => function($url, $model, $key) {
                                        return Html::a('查看', ['view', 'id' => $model->id], [
                                            'class' => 'btn btn-primary btn-xs'
                                        ]);
                                    },
                                    'mastered' => function($url, $model, $key) {
                                        return Html::a('已掌握', ['mastered', 'id' => $model->id], [
                                            'class' => 'btn btn-success btn-xs',
                                            'data-confirm' => '确定标记为已掌握？'
                                        ]);
                                    },
                                ]
                            ],
                        ],
                    ]); ?>
                <?php else: ?>
                    <div class="empty-state text-center">
                        <i class="fa fa-check-circle text-green" style="font-size: 48px;"></i>
                        <h4>太棒了！没有待复习的错题</h4>
                        <p class="text-muted">学生掌握情况良好，继续保持！</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
