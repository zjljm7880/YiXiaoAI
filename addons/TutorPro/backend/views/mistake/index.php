<?php

use common\helpers\Html;
use common\helpers\Url;
use yii\grid\GridView;
use addons\TutorPro\common\models\Mistake;
use addons\TutorPro\backend\assets\TutorProAsset;

TutorProAsset::register($this);

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $get array */

$this->title = '错题本';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor/default/index']];
$this->params['breadcrumbs'][] = $this->title;

// 科目选项
$subjectOptions = ['' => '全部科目'] + Mistake::$subjectNames;
// 状态选项
$statusOptions = ['' => '全部状态', '0' => '未掌握', '1' => '已掌握'];
?>

<div class="row">
    <div class="col-md-12">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-book"></i> 错题本</h3>
                <div class="box-tools pull-right">
                    <?= Html::a('<i class="fa fa-bar-chart"></i> 统计', ['stats'], ['class' => 'btn btn-default btn-sm']) ?>
                    <?= Html::a('<i class="fa fa-refresh"></i> 刷新', ['index'], ['class' => 'btn btn-default btn-sm']) ?>
                </div>
            </div>
            <div class="box-body">
                <!-- 筛选表单 -->
                <form method="get" class="form-inline" style="margin-bottom: 15px;">
                    <div class="form-group">
                        <label>科目：</label>
                        <?= Html::dropDownList('subject', $get['subject'] ?? '', $subjectOptions, ['class' => 'form-control']) ?>
                    </div>
                    <div class="form-group" style="margin-left: 15px;">
                        <label>状态：</label>
                        <?= Html::dropDownList('mastered', $get['mastered'] ?? '', $statusOptions, ['class' => 'form-control']) ?>
                    </div>
                    <button type="submit" class="btn btn-primary" style="margin-left: 15px;">
                        <i class="fa fa-search"></i> 筛选
                    </button>
                    <a href="<?= Url::to(['index']) ?>" class="btn btn-default" style="margin-left: 5px;">
                        <i class="fa fa-remove"></i> 重置
                    </a>
                </form>

                <?= GridView::widget([
                    'dataProvider' => $dataProvider,
                    'tableOptions' => ['class' => 'table table-hover table-striped tutor-grid-table'],
                    'options' => ['class' => 'grid-view tutor-grid'],
                    'headerRowOptions' => ['style' => 'background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff !important;'],
                    'columns' => [
                        [
                            'class' => 'yii\grid\CheckboxColumn',
                            'name' => 'id',
                            'headerOptions' => ['style' => 'background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff; border:none; padding:15px 12px;'],
                        ],
                        [
                            'attribute' => 'id',
                            'headerOptions' => ['style' => 'width:60px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff;'],
                        ],
                        [
                            'label' => '学生',
                            'attribute' => 'student_name',
                            'headerOptions' => ['style' => 'background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff;'],
                            'format' => 'raw',
                            'value' => function($model) {
                                return Html::a($model->student_name, ['student', 'student_id' => $model->student_id], [
                                    'class' => 'text-primary'
                                ]);
                            }
                        ],
                        [
                            'label' => '科目',
                            'attribute' => 'subject',
                            'headerOptions' => ['style' => 'background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff;'],
                            'value' => function($model) {
                                return $model->getSubjectName();
                            }
                        ],
                        [
                            'label' => '年级',
                            'attribute' => 'grade_level',
                            'headerOptions' => ['style' => 'background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff;'],
                            'value' => function($model) {
                                return $model->getGradeName();
                            }
                        ],
                        [
                            'label' => '学生答案',
                            'attribute' => 'student_answer',
                            'headerOptions' => ['style' => 'background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff;'],
                            'format' => 'raw',
                            'value' => function($model) {
                                return '<span class="text-danger">' . Html::encode($model->student_answer) . '</span>';
                            }
                        ],
                        [
                            'label' => '正确答案',
                            'attribute' => 'correct_answer',
                            'headerOptions' => ['style' => 'background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff;'],
                            'format' => 'raw',
                            'value' => function($model) {
                                return '<span class="text-success">' . Html::encode($model->correct_answer) . '</span>';
                            }
                        ],
                        [
                            'attribute' => 'mistake_count',
                            'label' => '错误次数',
                            'headerOptions' => ['style' => 'width:80px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff;'],
                            'format' => 'raw',
                            'value' => function($model) {
                                $count = $model->mistake_count ?: 1;
                                $color = $count >= 3 ? 'danger' : ($count >= 2 ? 'warning' : 'default');
                                return '<span class="label label-' . $color . '">' . $count . '次</span>';
                            }
                        ],
                        [
                            'attribute' => 'mastered',
                            'label' => '状态',
                            'headerOptions' => ['style' => 'background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff;'],
                            'format' => 'raw',
                            'value' => function($model) {
                                if ($model->mastered) {
                                    return '<span class="label label-success"><i class="fa fa-check"></i> 已掌握</span>';
                                }
                                return '<span class="label label-warning"><i class="fa fa-clock-o"></i> 未掌握</span>';
                            }
                        ],
                        [
                            'attribute' => 'created_at',
                            'label' => '添加时间',
                            'format' => ['date', 'php:Y-m-d'],
                            'headerOptions' => ['style' => 'width:100px; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff;'],
                        ],
                        [
                            'header' => '操作',
                            'headerOptions' => ['style' => 'background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff;'],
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
            <div class="box-footer">
                <?= Html::a('<i class="fa fa-check"></i> 批量标记已掌握', ['batch-mastered'], [
                    'class' => 'btn btn-success',
                    'id' => 'batch-mastered-btn'
                ]) ?>
                <span style="margin-left: 10px; color: #999;">选择记录后点击批量操作</span>
            </div>
        </div>
    </div>
</div>

<script>
$('#batch-mastered-btn').click(function() {
    var ids = $('#w0').yiiGridView('getSelectedRows');
    if (ids.length === 0) {
        alert('请先选择要操作的记录');
        return false;
    }
    if (!confirm('确定要批量标记 ' + ids.length + ' 条记录为已掌握吗？')) {
        return false;
    }
    $.post('<?= Url::to(['batch-mastered']) ?>', {ids: ids}, function(res) {
        res = JSON.parse(res);
        if (res.code === 0) {
            location.reload();
        } else {
            alert(res.msg);
        }
    });
    return false;
});
</script>
