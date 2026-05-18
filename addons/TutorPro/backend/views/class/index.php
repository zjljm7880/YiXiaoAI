<?php

use yii\grid\GridView;
use common\helpers\Url;
use common\helpers\Html;
use addons\TutorPro\common\models\TutorClass;
use addons\TutorPro\common\models\ClassTeacher;
use addons\TutorPro\backend\assets\TutorProAsset;

TutorProAsset::register($this);

$this->title = '班级列表';
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="row">
    <div class="col-sm-12">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <a class="btn btn-primary btn-sm" href="<?= Url::to(['edit']) ?>">
                        <i class="fa fa-plus"></i> 添加班级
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
                            'label' => '班级名称',
                            'format' => 'raw',
                            'value' => function ($model) {
                                return Html::a(Html::tag('strong', $model->name), ['view', 'id' => $model->id]);
                            },
                        ],
                        [
                            'attribute' => 'grade',
                            'label' => '年级',
                            'value' => function ($model) {
                                return TutorClass::getGradeOptions()[$model->grade] ?? '-';
                            },
                        ],
                        [
                            'label' => '班主任',
                            'value' => function ($model) {
                                $headTeacher = ClassTeacher::getClassHeadTeacher($model->id);
                                if ($headTeacher && $headTeacher->teacher) {
                                    return Html::tag('span', $headTeacher->teacher->name, ['class' => 'label label-success']);
                                }
                                return Html::tag('span', '未设置', ['class' => 'label label-default']);
                            },
                            'format' => 'raw',
                        ],
                        [
                            'attribute' => 'student_count',
                            'label' => '学生数',
                        ],
                        [
                            'attribute' => 'created_at',
                            'label' => '创建时间',
                            'value' => function ($model) {
                                return date('Y-m-d', $model->created_at);
                            },
                        ],
                        [
                            'header' => '操作',
                            'class' => 'yii\grid\ActionColumn',
                            'template' => '{view} {students} {edit} {delete}',
                            'buttons' => [
                                'view' => function ($url, $model, $key) {
                                    return Html::a('详情', ['view', 'id' => $model->id], [
                                        'class' => 'btn btn-success btn-sm',
                                    ]);
                                },
                                'students' => function ($url, $model, $key) {
                                    return Html::a('学生', ['students', 'class_id' => $model->id], [
                                        'class' => 'btn btn-primary btn-sm',
                                    ]);
                                },
                                'edit' => function ($url, $model, $key) {
                                    return Html::a('编辑', ['edit', 'id' => $model->id], [
                                        'class' => 'btn btn-info btn-sm',
                                    ]);
                                },
                                'delete' => function ($url, $model, $key) {
                                    return Html::a('删除', ['delete', 'id' => $model->id], [
                                        'class' => 'btn btn-danger btn-sm',
                                        'data' => [
                                            'confirm' => '确定要删除该班级吗？',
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
