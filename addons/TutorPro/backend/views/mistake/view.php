<?php

use common\helpers\Html;
use common\helpers\Url;
use addons\TutorPro\common\models\Mistake;

/* @var $this yii\web\View */
/* @var $model Mistake */

$this->title = '错题详情';
$this->params['breadcrumbs'][] = ['label' => '错题本', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <div class="col-md-8">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-file-text-o"></i> 错题详情</h3>
                <div class="box-tools pull-right">
                    <?php if ($model->mastered): ?>
                        <?= Html::a('<i class="fa fa-undo"></i> 取消掌握', ['unmastered', 'id' => $model->id], [
                            'class' => 'btn btn-warning btn-sm',
                            'data-confirm' => '确定要取消掌握状态吗？'
                        ]) ?>
                    <?php else: ?>
                        <?= Html::a('<i class="fa fa-check"></i> 标记已掌握', ['mastered', 'id' => $model->id], [
                            'class' => 'btn btn-success btn-sm',
                            'data-confirm' => '确定要标记为已掌握吗？'
                        ]) ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="box-body">
                <!-- 基本信息 -->
                <table class="table table-bordered">
                    <tr>
                        <th style="width:100px;">学生姓名</th>
                        <td><?= Html::encode($model->student_name) ?></td>
                        <th style="width:100px;">科目</th>
                        <td><?= $model->getSubjectName() ?></td>
                    </tr>
                    <tr>
                        <th>年级</th>
                        <td><?= $model->getGradeName() ?></td>
                        <th>错误次数</th>
                        <td><span class="label label-<?= $model->mistake_count >= 3 ? 'danger' : ($model->mistake_count >= 2 ? 'warning' : 'default') ?>">
                            <?= $model->mistake_count ?>次
                        </span></td>
                    </tr>
                    <tr>
                        <th>掌握状态</th>
                        <td colspan="3">
                            <?php if ($model->mastered): ?>
                                <span class="label label-success"><i class="fa fa-check"></i> 已掌握</span>
                            <?php else: ?>
                                <span class="label label-warning"><i class="fa fa-clock-o"></i> 未掌握</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>添加时间</th>
                        <td colspan="3"><?= date('Y-m-d H:i:s', $model->created_at) ?></td>
                    </tr>
                </table>

                <!-- 题目图片 -->
                <?php if (!empty($model->image_url)): ?>
                <div class="form-group">
                    <label>题目图片</label>
                    <div>
                        <img src="<?= Html::encode($model->image_url) ?>" style="max-width: 100%; border: 1px solid #ddd; border-radius: 4px;" />
                    </div>
                </div>
                <?php endif; ?>

                <!-- 题目内容 -->
                <div class="form-group">
                    <label>题目内容</label>
                    <div class="well" style="background: #f9f9f9;">
                        <?= nl2br(Html::encode($model->question_content)) ?: '<span class="text-muted">无</span>' ?>
                    </div>
                </div>

                <!-- 答案对比 -->
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>学生答案</label>
                            <div class="well" style="background: #fff0f0; border-color: #f5c6cb;">
                                <span style="color: #dc3545; font-size: 18px;">
                                    <?= nl2br(Html::encode($model->student_answer)) ?: '<span class="text-muted">无</span>' ?>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>正确答案</label>
                            <div class="well" style="background: #f0f8ff; border-color: #bee5eb;">
                                <span style="color: #28a745; font-size: 18px;">
                                    <?= nl2br(Html::encode($model->correct_answer)) ?: '<span class="text-muted">无</span>' ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 解题思路 -->
                <div class="form-group">
                    <label>解题思路</label>
                    <div class="well">
                        <?= nl2br(Html::encode($model->reason)) ?: '<span class="text-muted">无</span>' ?>
                    </div>
                </div>

                <!-- 老师备注 -->
                <div class="form-group">
                    <label>老师备注</label>
                    <div class="well" style="background: #fffde7;">
                        <div id="notes-display">
                            <?= nl2br(Html::encode($model->notes)) ?: '<span class="text-muted click-to-edit" style="cursor:pointer;">点击添加备注...</span>' ?>
                        </div>
                    </div>
                    <div id="notes-edit" style="display:none;">
                        <textarea id="notes-input" class="form-control" rows="3" placeholder="请输入备注..."><?= Html::encode($model->notes) ?></textarea>
                        <div style="margin-top: 10px;">
                            <button type="button" class="btn btn-primary btn-sm" id="save-notes-btn">
                                <i class="fa fa-save"></i> 保存
                            </button>
                            <button type="button" class="btn btn-default btn-sm" id="cancel-notes-btn" style="margin-left: 5px;">
                                取消
                            </button>
                        </div>
                    </div>
                    <?php if (!empty($model->notes)): ?>
                    <a href="javascript:;" id="edit-notes-btn" style="margin-top: 5px; display:inline-block;">
                        <i class="fa fa-edit"></i> 编辑备注
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="box-footer">
                <?= Html::a('<i class="fa fa-arrow-left"></i> 返回列表', ['index'], ['class' => 'btn btn-default']) ?>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <!-- 错题操作记录 -->
        <div class="box box-info">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-history"></i> 操作记录</h3>
            </div>
            <div class="box-body">
                <table class="table table-condensed">
                    <tr>
                        <td><i class="fa fa-clock-o"></i> 创建时间</td>
                        <td><?= date('Y-m-d H:i', $model->created_at) ?></td>
                    </tr>
                    <tr>
                        <td><i class="fa fa-edit"></i> 更新时间</td>
                        <td><?= date('Y-m-d H:i', $model->updated_at) ?></td>
                    </tr>
                    <?php if ($model->mistake_count > 1): ?>
                    <tr>
                        <td><i class="fa fa-repeat"></i> 累计错误</td>
                        <td><span class="badge bg-red"><?= $model->mistake_count ?> 次</span></td>
                    </tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>

        <!-- 快捷操作 -->
        <div class="box box-success">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-bolt"></i> 快捷操作</h3>
            </div>
            <div class="box-body">
                <?= Html::a('<i class="fa fa-user"></i> 查看学生错题', ['student', 'student_id' => $model->student_id], ['class' => 'btn btn-block btn-default']) ?>
                <?= Html::a('<i class="fa fa-plus"></i> 生成相似题', ['#'], ['class' => 'btn btn-block btn-default', 'disabled' => true]) ?>
                <?= Html::a('<i class="fa fa-print"></i> 打印错题', ['#'], ['class' => 'btn btn-block btn-default', 'disabled' => true]) ?>
            </div>
        </div>
    </div>
</div>

<script>
$(function() {
    // 编辑备注
    $('#notes-display, #edit-notes-btn').click(function() {
        $('#notes-display').hide();
        $('#notes-edit').show();
        $('#notes-input').focus();
    });

    $('#cancel-notes-btn').click(function() {
        $('#notes-edit').hide();
        $('#notes-display').show();
    });

    $('#save-notes-btn').click(function() {
        var notes = $('#notes-input').val();
        $.post('<?= Url::to(['update-notes']) ?>', {
            id: <?= $model->id ?>,
            notes: notes
        }, function(res) {
            res = JSON.parse(res);
            if (res.code === 0) {
                location.reload();
            } else {
                alert(res.msg);
            }
        });
    });
});
</script>

<style>
.click-to-edit:hover {
    text-decoration: underline;
}
</style>
