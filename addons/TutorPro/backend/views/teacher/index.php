<?php

use common\helpers\Url;
use common\helpers\Html;
use yii\grid\GridView;
use addons\TutorPro\common\models\Teacher;
use addons\TutorPro\backend\assets\TutorProAsset;

TutorProAsset::register($this);

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = '教师管理';
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="row">
    <div class="col-sm-12">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <a class="btn btn-primary btn-sm" href="<?= Url::to(['edit']) ?>">
                        <i class="fa fa-plus"></i> 添加教师
                    </a>
                </h3>
                <div class="box-tools pull-right">
                    <form action="" method="get" class="form-inline">
                        <input type="text" name="keyword" class="form-control" 
                               value="<?= Html::encode($keyword) ?>" placeholder="搜索姓名">
                        <select name="subject" class="form-control">
                            <option value="">全部科目</option>
                            <?php foreach ($subjects as $code => $name): ?>
                                <option value="<?= $code ?>" <?= $subject == $code ? 'selected' : '' ?>><?= $name ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-default">
                            <i class="fa fa-search"></i> 搜索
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
                            'attribute' => 'name',
                            'label' => '姓名',
                            'format' => 'raw',
                            'value' => function ($model) {
                                return Html::tag('strong', $model->name);
                            },
                        ],
                        [
                            'attribute' => 'gender',
                            'label' => '性别',
                            'value' => function ($model) {
                                return $model->gender == 1 ? '男' : '女';
                            },
                        ],
                        [
                            'attribute' => 'phone',
                            'label' => '手机',
                        ],
                        [
                            'attribute' => 'subjects',
                            'label' => '科目',
                            'value' => function ($model) {
                                return $model->getSubjectName();
                            },
                        ],
                        [
                            'attribute' => 'is_head_teacher',
                            'label' => '可任班主任',
                            'format' => 'raw',
                            'value' => function ($model) {
                                return $model->is_head_teacher == 1 
                                    ? Html::tag('span', '是', ['class' => 'label label-success'])
                                    : Html::tag('span', '否', ['class' => 'label label-default']);
                            },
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
                                            'confirm' => '确定要删除该教师吗？',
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
