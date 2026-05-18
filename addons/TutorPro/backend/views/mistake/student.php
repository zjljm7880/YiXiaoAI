<?php

use common\helpers\Html;
use common\helpers\Url;
use yii\grid\GridView;
use addons\TutorPro\common\models\Mistake;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ActiveDataProvider */
/* @var $student array */
/* @var $subject string */
/* @var $mastered string */

$this->title = $student['name'] . ' 的错题本';
$this->params['breadcrumbs'][] = ['label' => '错题本', 'url' => ['index']];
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
                <h3 class="box-title">
                    <i class="fa fa-user"></i> <?= Html::encode($student['name']) ?> 的错题本
                    <small>
                        （<?= $student['grade_name'] ?? '' ?> /
                        <?= isset(Mistake::$subjectNames[$student['subject']]) ? Mistake::$subjectNames[$student['subject']] : '' ?>）
                    </small>
                </h3>
                <div class="box-tools pull-right">
                    <?= Html::a('<i class="fa fa-arrow-left"></i> 返回列表', ['index'], ['class' => 'btn btn-default btn-sm']) ?>
                </div>
            </div>
            <div class="box-body">
                <!-- 筛选表单 -->
                <form method="get" class="form-inline" style="margin-bottom: 15px;">
                    <input type="hidden" name="student_id" value="<?= $student['id'] ?>" />
                    <div class="form-group">
                        <label>科目：</label>
                        <?= Html::dropDownList('subject', $subject, $subjectOptions, ['class' => 'form-control']) ?>
                    </div>
                    <div class="form-group" style="margin-left: 15px;">
                        <label>状态：</label>
                        <?= Html::dropDownList('mastered', $mastered, $statusOptions, ['class' => 'form-control']) ?>
                    </div>
                    <button type="submit" class="btn btn-primary" style="margin-left: 15px;">
                        <i class="fa fa-search"></i> 筛选
                    </button>
                </form>

                <?= GridView::widget([
                    'dataProvider' => $dataProvider,
                    'tableOptions' => ['class' => 'table table-hover table-striped'],
                    'columns' => [
                        [
                            'class' => 'yii\grid\CheckboxColumn',
                            'name' => 'id',
                        ],
                        [
                            'attribute' => 'id',
                            'headerOptions' => ['style' => 'width:60px;'],
                        ],
                        [
                            'label' => '科目',
                            'attribute' => 'subject',
                            'value' => function($model) {
                                return $model->getSubjectName();
                            }
                        ],
                        [
                            'label' => '学生答案',
                            'attribute' => 'student_answer',
                            'format' => 'raw',
                            'value' => function($model) {
                                return '<span class="text-danger">' . Html::encode($model->student_answer) . '</span>';
                            }
                        ],
                        [
                            'label' => '正确答案',
                            'attribute' => 'correct_answer',
                            'format' => 'raw',
                            'value' => function($model) {
                                return '<span class="text-success">' . Html::encode($model->correct_answer) . '</span>';
                            }
                        ],
                        [
                            'attribute' => 'mistake_count',
                            'label' => '错误次数',
                            'headerOptions' => ['style' => 'width:80px;'],
                            'value' => function($model) {
                                return '<span class="label label-' . ($model->mistake_count >= 3 ? 'danger' : ($model->mistake_count >= 2 ? 'warning' : 'default')) . '">' . $model->mistake_count . '次</span>';
                            }
                        ],
                        [
                            'attribute' => 'mastered',
                            'label' => '状态',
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
                            'headerOptions' => ['style' => 'width:100px;'],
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
            <div class="box-footer">
                <?= Html::a('<i class="fa fa-check"></i> 批量标记已掌握', ['batch-mastered'], [
                    'class' => 'btn btn-success',
                    'id' => 'batch-mastered-btn'
                ]) ?>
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
