<?php

use yii\grid\GridView;
use common\helpers\Url;
use common\helpers\Html;

$className = $classModel ? $classModel->name . ' (' . $classModel->grade_name . ')' : '班级';

$this->title = '学生管理 - ' . $className;
$this->params['breadcrumbs'][] = ['label' => '班级列表', 'url' => Url::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="wrapper wrapper-content animated fadeInRight">
    <div class="row">
        <div class="col-sm-12">
            <div class="ibox float-e-margins">
                <div class="ibox-title">
                    <h5><?= $className ?> - 学生列表</h5>
                    <div class="ibox-tools">
                        <a href="<?= Url::to(['student-edit', 'class_id' => $classId]) ?>" class="btn btn-primary btn-xs">
                            <i class="fa fa-plus"></i> 添加学生
                        </a>
                        <a href="<?= Url::to(['import-students', 'class_id' => $classId]) ?>" class="btn btn-success btn-xs">
                            <i class="fa fa-upload"></i> 批量导入
                        </a>
                        <a href="<?= Url::to(['index']) ?>" class="btn btn-default btn-xs">
                            返回班级列表
                        </a>
                    </div>
                </div>
                <div class="ibox-content">
                    <?php if (empty($dataProvider->models)): ?>
                        <div class="empty text-center m-t-md m-b-md">
                            <p><i class="fa fa-users fa-3x text-muted"></i></p>
                            <p class="text-muted">暂无学生，请添加学生</p>
                            <a href="<?= Url::to(['student-edit', 'class_id' => $classId]) ?>" class="btn btn-primary">
                                添加第一个学生
                            </a>
                        </div>
                    <?php else: ?>
                        <?= GridView::widget([
                            'dataProvider' => $dataProvider,
                            'tableOptions' => [
                                'class' => 'table table-hover rf-table',
                            ],
                            'columns' => [
                                [
                                    'class' => 'yii\grid\SerialColumn',
                                ],
                                [
                                    'attribute' => 'student_no',
                                    'label' => '学号',
                                ],
                                [
                                    'attribute' => 'name',
                                    'label' => '姓名',
                                ],
                                [
                                    'attribute' => 'gender',
                                    'label' => '性别',
                                    'value' => function ($model) {
                                        return $model->gender == 1 ? '男' : ($model->gender == 2 ? '女' : '未知');
                                    },
                                ],
                                [
                                    'attribute' => 'phone',
                                    'label' => '手机',
                                ],
                                [
                                    'attribute' => 'created_at',
                                    'label' => '添加时间',
                                    'format' => ['date', 'php:Y-m-d'],
                                ],
                                [
                                    'header' => '操作',
                                    'class' => 'yii\grid\ActionColumn',
                                    'template' => '{update} {delete}',
                                    'buttons' => [
                                        'update' => function ($url, $model) use ($classId) {
                                            return Html::a('编辑', ['student-edit', 'id' => $model->id, 'class_id' => $classId], [
                                                'class' => 'btn btn-info btn-xs',
                                            ]);
                                        },
                                        'delete' => function ($url, $model) use ($classId) {
                                            return Html::a('删除', ['student-delete', 'id' => $model->id, 'class_id' => $classId], [
                                                'class' => 'btn btn-danger btn-xs',
                                                'onclick' => "rfTwiceAffirm(this, '确认删除该学生吗？', '删除后该学生的错题记录将保留');return false;",
                                            ]);
                                        },
                                    ],
                                ],
                            ],
                        ]); ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
