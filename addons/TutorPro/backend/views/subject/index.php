<?php

use common\helpers\Url;
use common\helpers\Html;
use yii\grid\GridView;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = '科目管理';
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="row">
    <div class="col-sm-12">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <a class="btn btn-primary btn-sm" href="<?= Url::to(['edit']) ?>">
                        <i class="fa fa-plus"></i> 添加科目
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
                            'attribute' => 'name',
                            'label' => '科目名称',
                            'format' => 'raw',
                            'value' => function ($model) {
                                return Html::tag('strong', $model->name);
                            },
                        ],
                        [
                            'attribute' => 'code',
                            'label' => '科目代码',
                        ],
                        [
                            'attribute' => 'sort',
                            'label' => '排序',
                        ],
                        [
                            'attribute' => 'status',
                            'label' => '状态',
                            'format' => 'raw',
                            'value' => function ($model) {
                                return $model->status == 1 
                                    ? Html::tag('span', '启用', ['class' => 'label label-success'])
                                    : Html::tag('span', '禁用', ['class' => 'label label-default']);
                            },
                        ],
                        [
                            'class' => 'yii\grid\ActionColumn',
                            'header' => '操作',
                            'template' => '{edit} {delete}',
                            'buttons' => [
                                'edit' => function ($url, $model) {
                                    return Html::a('编辑', ['edit', 'id' => $model->id], [
                                        'class' => 'btn btn-info btn-sm',
                                    ]);
                                },
                                'delete' => function ($url, $model) {
                                    return Html::a('删除', ['delete', 'id' => $model->id], [
                                        'class' => 'btn btn-danger btn-sm',
                                        'data' => [
                                            'confirm' => '确定要删除该科目吗？',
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
