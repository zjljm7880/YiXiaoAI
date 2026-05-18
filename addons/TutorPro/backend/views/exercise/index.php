<?php

use common\helpers\Url;
use common\helpers\Html;
use yii\grid\GridView;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = '个性化练习';
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="row">
    <div class="col-sm-12">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <a class="btn btn-primary btn-sm" href="<?= Url::to(['create']) ?>">
                        <i class="fa fa-plus"></i> 创建个性化练习
                    </a>
                </h3>
                <div class="box-tools pull-right">
                    <form action="" method="get" class="form-inline">
                        <select name="subject_id" class="form-control">
                            <option value="">全部科目</option>
                            <?php foreach ($subjects as $subject): ?>
                                <option value="<?= $subject->id ?>" <?= $currentSubject == $subject->id ? 'selected' : '' ?>>
                                    <?= Html::encode($subject->name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-default">
                            <i class="fa fa-search"></i> 筛选
                        </button>
                    </form>
                </div>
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
                            'attribute' => 'title',
                            'label' => '练习标题',
                        ],
                        [
                            'attribute' => 'student_id',
                            'label' => '学生',
                            'value' => function ($model) {
                                return $model->student ? $model->student->name : '-';
                            },
                        ],
                        [
                            'attribute' => 'subject_id',
                            'label' => '科目',
                            'value' => function ($model) {
                                return $model->subject ? $model->subject->name : '-';
                            },
                        ],
                        [
                            'attribute' => 'type',
                            'label' => '类型',
                            'value' => function ($model) {
                                return $model->getTypeName();
                            },
                        ],
                        [
                            'attribute' => 'status',
                            'label' => '状态',
                            'format' => 'raw',
                            'value' => function ($model) {
                                if ($model->is_completed) {
                                    return Html::tag('span', '已完成', ['class' => 'label label-success']);
                                }
                                if ($model->is_read) {
                                    return Html::tag('span', '已读', ['class' => 'label label-info']);
                                }
                                return Html::tag('span', '未读', ['class' => 'label label-default']);
                            },
                        ],
                        [
                            'attribute' => 'created_at',
                            'label' => '发送时间',
                            'value' => function ($model) {
                                return date('Y-m-d H:i', $model->created_at);
                            },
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
