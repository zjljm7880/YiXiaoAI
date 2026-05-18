<?php

use common\helpers\Html;
use common\helpers\Url;
use yii\grid\GridView;
use common\enums\StatusEnum;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */

$this->title = '题目管理';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor-pro/default/index']];
$this->params['breadcrumbs'][] = ['label' => '备课辅助', 'url' => ['/tutor-pro/teacher/question']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <div class="col-md-12">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">题目列表</h3>
                <div class="box-tools pull-right">
                    <?= Html::a('<i class="fa fa-plus"></i> 添加题目', ['create'], [
                        'class' => 'btn btn-primary btn-sm'
                    ]) ?>
                    <?= Html::a('<i class="fa fa-upload"></i> 批量导入', ['import'], [
                        'class' => 'btn btn-success btn-sm'
                    ]) ?>
                </div>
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
                            'attribute' => 'subject',
                            'label' => '科目',
                            'filter' => ['数学' => '数学', '语文' => '语文', '英语' => '英语', '物理' => '物理', '化学' => '化学'],
                        ],
                        [
                            'attribute' => 'grade_level',
                            'label' => '年级',
                        ],
                        [
                            'attribute' => 'question_text',
                            'label' => '题目内容',
                            'format' => 'raw',
                            'value' => function($model) {
                                $text = mb_substr($model->question_text ?? '', 0, 50);
                                return $text . (mb_strlen($model->question_text ?? '') > 50 ? '...' : '');
                            }
                        ],
                        [
                            'attribute' => 'difficulty',
                            'label' => '难度',
                            'format' => 'raw',
                            'value' => function($model) {
                                $level = $model->difficulty ?? 1;
                                $colors = ['', 'success', 'info', 'warning', 'danger'];
                                $stars = str_repeat('★', $level) . str_repeat('☆', 5 - $level);
                                return '<span class="text-' . ($colors[$level] ?? '') . '">' . $stars . '</span>';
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
                            'header' => '操作',
                            'class' => 'yii\grid\ActionColumn',
                            'template' => '{edit} {view} {parse} {delete}',
                            'buttons' => [
                                'edit' => function($url, $model, $key) {
                                    return Html::a('编辑', ['edit', 'id' => $model->id], [
                                        'class' => 'btn btn-warning btn-xs'
                                    ]);
                                },
                                'view' => function($url, $model, $key) {
                                    return Html::a('查看', ['question-view', 'id' => $model->id], [
                                        'class' => 'btn btn-primary btn-xs'
                                    ]);
                                },
                                'parse' => function($url, $model, $key) {
                                    return Html::a('AI解析', ['parse', 'id' => $model->id], [
                                        'class' => 'btn btn-info btn-xs'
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
