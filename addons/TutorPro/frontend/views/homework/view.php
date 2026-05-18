<?php

use common\helpers\Url;
use common\helpers\Html;
use addons\TutorPro\common\models\Homework;
use addons\TutorPro\common\models\HomeworkSubmission;

/* @var $this yii\web\View */
/* @var $homework Homework */
/* @var $submission HomeworkSubmission */
/* @var $student TutorStudent */

$this->title = $homework->title;
$this->params['breadcrumbs'][] = ['label' => '我的作业', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;

$questions = $homework->questions ? json_decode($homework->questions, true) : [];
$attachments = $homework->getAttachmentsArray();
$submitImages = $submission ? $submission->getSubmitImagesArray() : [];

$isExpired = $homework->isExpired();
$canSubmit = !$submission || $submission->submit_status != 1;
?>

<div class="student-homework-view">
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title"><?= Html::encode($homework->title) ?></h3>
            <div class="pull-right">
                <a class="btn btn-default btn-sm" href="<?= Url::to(['index']) ?>">
                    <i class="fa fa-arrow-left"></i> 返回
                </a>
            </div>
        </div>

        <!-- 基本信息 -->
        <div class="box-body">
            <div class="row">
                <div class="col-sm-3">
                    <strong>作业类型:</strong> <?= Html::tag('span', $homework->getTypeName(), ['class' => 'label label-info']) ?>
                </div>
                <div class="col-sm-3">
                    <strong>科目:</strong> <?= $homework->subject ? Html::encode($homework->subject->name) : '-' ?>
                </div>
                <div class="col-sm-3">
                    <strong>发布时间:</strong> <?= $homework->published_at ? date('Y-m-d H:i', $homework->published_at) : '-' ?>
                </div>
                <div class="col-sm-3">
                    <strong>截止时间:</strong> <?= $homework->deadline ? date('Y-m-d H:i', $homework->deadline) : '无' ?>
                    <?php if ($isExpired): ?>
                        <span class="label label-danger" style="margin-left:5px;">已截止</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- 作业内容 -->
    <?php if ($homework->content): ?>
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">作业内容</h3>
        </div>
        <div class="box-body">
            <div style="white-space:pre-wrap;"><?= nl2br(Html::encode($homework->content)) ?></div>
        </div>
    </div>
    <?php endif; ?>

    <!-- 题目列表 -->
    <?php if (!empty($questions)): ?>
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">题目 (<?= count($questions) ?>题)</h3>
        </div>
        <div class="box-body">
            <?php foreach ($questions as $q): ?>
            <div class="panel panel-default" style="margin-bottom:10px;">
                <div class="panel-heading">
                    <strong>第 <?= $q['num'] ?? '?' ?>题</strong>
                    <span class="label label-default pull-right"><?= $q['type'] ?? '' ?></span>
                </div>
                <div class="panel-body">
                    <p><?= Html::encode($q['stem'] ?? '') ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- 附件 -->
    <?php if (!empty($attachments)): ?>
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">附件</h3>
        </div>
        <div class="box-body">
            <ul class="list-unstyled">
                <?php foreach ($attachments as $att): ?>
                <li style="margin-bottom:5px;">
                    <i class="fa fa-paperclip"></i>
                    <?= Html::encode($att['name'] ?? '文件') ?>
                    <?php if (!empty($att['url'])): ?>
                        <a href="<?= $att['url'] ?>" target="_blank" class="btn btn-xs btn-default">下载</a>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <!-- 提交状态 -->
    <?php if ($submission && $submission->submit_status == 1): ?>
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">提交状态</h3>
        </div>
        <div class="box-body">
            <div class="row">
                <div class="col-sm-3">
                    <strong>提交状态:</strong>
                    <?= Html::tag('span', $submission->getSubmitStatusName(), ['class' => 'label label-success']) ?>
                </div>
                <div class="col-sm-3">
                    <strong>提交时间:</strong> <?= date('Y-m-d H:i', $submission->submit_at) ?>
                </div>
                <div class="col-sm-3">
                    <strong>批改状态:</strong>
                    <?= Html::tag('span', $submission->getCorrectionStatusName(), [
                        'class' => 'label label-' . ($submission->correction_status == 2 ? 'success' : ($submission->correction_status == 1 ? 'info' : 'default'))
                    ]) ?>
                </div>
                <div class="col-sm-3">
                    <strong>批改进度:</strong> <?= Html::encode($submission->correction_progress) ?>
                </div>
            </div>
            <?php if ($submission->total_score > 0): ?>
            <div class="row" style="margin-top:10px;">
                <div class="col-sm-3">
                    <strong>得分:</strong>
                    <span style="font-size:24px; color:#00a65a; font-weight:bold;"><?= number_format($submission->total_score, 1) ?></span>
                    <span class="text-muted">/ <?= number_format($submission->max_score, 1) ?></span>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 批改详情（异步加载） -->
    <div class="box" id="correction-detail" style="display:none;">
        <div class="box-header with-border">
            <h3 class="box-title">批改详情</h3>
        </div>
        <div class="box-body" id="correction-content">
            <div class="text-center">
                <i class="fa fa-spinner fa-spin fa-3x"></i>
                <p>加载中...</p>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- 提交作业 -->
    <?php if ($canSubmit && !$isExpired): ?>
    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">提交作业</h3>
        </div>
        <div class="box-body">
            <?= Html::beginForm(['submit'], 'post', ['enctype' => 'multipart/form-data', 'class' => 'form-horizontal']) ?>
            <input type="hidden" name="homework_id" value="<?= $homework->id ?>">

            <div class="form-group">
                <?= Html::label('上传作业图片', 'submit_images', ['class' => 'col-sm-3 control-label']) ?>
                <div class="col-sm-9">
                    <input type="file" class="form-control" name="submit_images[]" multiple accept="image/*">
                    <small class="text-muted">支持多张图片上传，可拍照上传</small>
                </div>
            </div>

            <div class="form-group">
                <?= Html::label('文字答案', 'submit_text', ['class' => 'col-sm-3 control-label']) ?>
                <div class="col-sm-9">
                    <?= Html::textarea('submit_text', '', [
                        'class' => 'form-control', 'rows' => 5, 'placeholder' => '请输入文字答案（如有）'
                    ]) ?>
                </div>
            </div>

            <div class="form-group">
                <div class="col-sm-9 col-sm-offset-3">
                    <button type="submit" class="btn btn-success btn-lg">
                        <i class="fa fa-paper-plane"></i> 提交作业
                    </button>
                    <a class="btn btn-default btn-lg" href="<?= Url::to(['index']) ?>">
                        <i class="fa fa-times"></i> 取消
                    </a>
                </div>
            </div>

            <?= Html::endForm() ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- 已截止提示 -->
    <?php if ($isExpired): ?>
    <div class="alert alert-warning">
        <i class="fa fa-exclamation-triangle"></i>
        该作业已截止，无法再提交。
    </div>
    <?php endif; ?>
</div>

<script>
// 自动刷新批改状态
var homeworkId = <?= $homework->id ?>;
var checkInterval = null;

function checkCorrectionStatus() {
    $.ajax({
        url: '/tutor/homework/get-result',
        data: { homework_id: homeworkId },
        dataType: 'json',
        success: function(res) {
            if (res.code === 200) {
                var data = res.data;
                // 更新批改状态
                if (data.correction_status === 2) {
                    // 批改完成
                    showCorrectionDetail(data);
                    clearInterval(checkInterval);
                } else if (data.correction_status === 1) {
                    // 批改中
                    updateProgressBar(data.correction_progress);
                }
            }
        }
    });
}

function updateProgressBar(progress) {
    var parts = progress.split('/');
    if (parts.length === 2) {
        var percent = Math.round(parts[0] / parts[1] * 100);
        $('#correction-detail').show();
        $('#correction-content').html(
            '<div class="progress" style="height:30px;">' +
            '<div class="progress-bar progress-bar-info progress-bar-striped active" style="width:' + percent + '%">' +
            '批改中: ' + progress + '</div></div>'
        );
    }
}

function showCorrectionDetail(data) {
    var html = '<div class="row">' +
        '<div class="col-sm-3"><strong>总分:</strong> <span style="font-size:24px;color:#00a65a;">' + data.total_score + '</span> / ' + data.max_score + '</div>' +
        '<div class="col-sm-3"><strong>正确:</strong> ' + data.correct_count + ' / ' + data.total_questions + '</div></div>';
    
    if (data.questions && data.questions.length > 0) {
        html += '<h4 style="margin-top:20px;">逐题批改</h4>';
        html += '<table class="table table-striped"><thead><tr><th>题号</th><th>学生答案</th><th>参考答案</th><th>结果</th><th>得分</th><th>评语</th></tr></thead><tbody>';
        data.questions.forEach(function(q) {
            var resultHtml = q.is_correct ? '<span class="label label-success">正确</span>' : '<span class="label label-danger">错误</span>';
            html += '<tr>' +
                '<td>' + q.question_num + '</td>' +
                '<td>' + (q.student_answer || '-') + '</td>' +
                '<td>' + (q.correct_answer || '-') + '</td>' +
                '<td>' + resultHtml + '</td>' +
                '<td>' + (q.score || 0) + '</td>' +
                '<td>' + (q.correction_comment || '-') + '</td>' +
                '</tr>';
        });
        html += '</tbody></table>';
    }
    
    $('#correction-detail').show();
    $('#correction-content').html(html);
}

// 批改完成后每5秒检查一次
<?php if ($submission && $submission->submit_status == 1): ?>
checkInterval = setInterval(checkCorrectionStatus, 5000);
<?php endif; ?>
</script>

<?= \common\widgets\Alert::widget() ?>
