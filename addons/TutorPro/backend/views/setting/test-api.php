<?php

use common\helpers\Html;
use addons\TutorPro\common\services\EduTutorService;

/* @var $this yii\web\View */

$this->title = 'API测试';
$this->params['breadcrumbs'][] = ['label' => '教师辅助系统', 'url' => ['/tutor-pro/default/index']];
$this->params['breadcrumbs'][] = ['label' => '设置', 'url' => ['/tutor-pro/setting/config']];
$this->params['breadcrumbs'][] = $this->title;

// 检查配置状态
$isConfigured = EduTutorService::isConfigured();
$creds = EduTutorService::getCredentials();
?>

<div class="row">
    <div class="col-md-12">
        <!-- 配置状态 -->
        <div class="box <?= $isConfigured ? 'box-success' : 'box-warning' ?>">
            <div class="box-header with-border">
                <h3 class="box-title">配置状态</h3>
            </div>
            <div class="box-body">
                <table class="table table-bordered">
                    <tr>
                        <th style="width: 150px;">配置项</th>
                        <th>状态</th>
                    </tr>
                    <tr>
                        <td>AccessKey ID</td>
                        <td>
                            <?php if (!empty($creds['access_key_id'])): ?>
                                <span class="label label-success"><i class="fa fa-check"></i> 已配置</span>
                                <?= Html::encode(substr($creds['access_key_id'], 0, 10)) ?>...
                            <?php else: ?>
                                <span class="label label-danger"><i class="fa fa-times"></i> 未配置</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <td>AccessKey Secret</td>
                        <td>
                            <?php if (!empty($creds['access_key_secret'])): ?>
                                <span class="label label-success"><i class="fa fa-check"></i> 已配置</span>
                                ********
                            <?php else: ?>
                                <span class="label label-danger"><i class="fa fa-times"></i> 未配置</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <td>Workspace ID</td>
                        <td>
                            <?php if (!empty($creds['workspace_id'])): ?>
                                <span class="label label-success"><i class="fa fa-check"></i> 已配置</span>
                                <?= Html::encode($creds['workspace_id']) ?>
                            <?php else: ?>
                                <span class="label label-danger"><i class="fa fa-times"></i> 未配置</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
                
                <?php if (!$isConfigured): ?>
                    <div class="alert alert-warning">
                        <i class="fa fa-warning"></i> 请先在 <a href="<?= \yii\helpers\Url::to(['config']) ?>#tab_2">阿里云配置</a> 中完成配置。
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- 切题测试 -->
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">1. 试卷切题测试</h3>
            </div>
            <div class="box-body">
                <p class="text-muted">
                    输入试卷图片URL，系统将自动识别并切分出各个题目。
                </p>
                
                <div class="row">
                    <div class="col-md-8">
                        <div class="form-group">
                            <label>图片URL</label>
                            <input type="text" id="cut-image-url" class="form-control" 
                                placeholder="请输入OSS图片URL或公网图片URL"
                                value="https://help.aliyun.com/images/tongyi/lab/images/cutQuestions.jpg">
                        </div>
                        <div class="form-group">
                            <button type="button" class="btn btn-primary" onclick="testCutQuestions()">
                                <i class="fa fa-cut"></i> 提交切题测试
                            </button>
                        </div>
                    </div>
                </div>
                
                <div id="cut-result" class="hidden">
                    <hr>
                    <h4>切题结果</h4>
                    <pre id="cut-result-content" style="max-height: 400px; overflow-y: auto;"></pre>
                </div>
            </div>
        </div>

        <!-- 解题测试 -->
        <div class="box box-success">
            <div class="box-header with-border">
                <h3 class="box-title">2. 解题辅导测试</h3>
            </div>
            <div class="box-body">
                <p class="text-muted">
                    输入题目文本，系统将返回详细的解题步骤和答案。
                </p>
                
                <div class="row">
                    <div class="col-md-8">
                        <div class="form-group">
                            <label>题目内容</label>
                            <textarea id="question-text" class="form-control" rows="3"
                                placeholder="请输入题目内容，例如：已知a+b=-1，ab=4，求(4a-5b-3ab)-(3a-6b+ab)的值">已知 a+b=-1，ab=4，求 (4a-5b-3ab)-(3a-6b+ab) 的值</textarea>
                        </div>
                        <div class="form-group">
                            <label>年级</label>
                            <select id="question-grade" class="form-control" style="width: 200px; display: inline-block;">
                                <?php foreach (EduTutorService::getGradeOptions() as $value => $label): ?>
                                    <option value="<?= $value ?>" <?= $value == 8 ? 'selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label>学科</label>
                            <select id="question-subject" class="form-control" style="width: 150px; display: inline-block;">
                                <?php foreach (EduTutorService::getSubjectOptions() as $value => $label): ?>
                                    <option value="<?= $value ?>" <?= $value == '数学' ? 'selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <button type="button" class="btn btn-success" onclick="testAnswer()">
                                <i class="fa fa-lightbulb-o"></i> 提交解题测试
                            </button>
                        </div>
                    </div>
                </div>
                
                <div id="answer-result" class="hidden">
                    <hr>
                    <h4>解题结果</h4>
                    <div id="answer-result-content" style="background: #f9f9f9; padding: 15px; border-radius: 5px; white-space: pre-wrap; font-size: 14px;"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function testCutQuestions() {
    var imageUrl = $('#cut-image-url').val();
    if (!imageUrl) {
        alert('请输入图片URL');
        return;
    }
    
    $('#cut-result').removeClass('hidden');
    $('#cut-result-content').html('正在调用API，请稍候...\n');
    
    $.ajax({
        url: '<?= \yii\helpers\Url::to(['/tutor-pro/api/cut-questions']) ?>',
        type: 'POST',
        data: {image_url: imageUrl},
        dataType: 'json',
        success: function(res) {
            if (res.success) {
                $('#cut-result-content').html(JSON.stringify(res.data, null, 2));
            } else {
                $('#cut-result-content').html('<span style="color: red;">错误: ' + res.message + '</span>');
            }
        },
        error: function(xhr) {
            $('#cut-result-content').html('<span style="color: red;">请求失败: ' + xhr.responseText + '</span>');
        }
    });
}

function testAnswer() {
    var question = $('#question-text').val();
    var grade = $('#question-grade').val();
    var subject = $('#question-subject').val();
    
    if (!question) {
        alert('请输入题目内容');
        return;
    }
    
    $('#answer-result').removeClass('hidden');
    $('#answer-result-content').html('正在调用API，请稍候...\n');
    
    $.ajax({
        url: '<?= \yii\helpers\Url::to(['/tutor-pro/api/answer']) ?>',
        type: 'POST',
        data: {
            question: question,
            grade: grade,
            subject: subject
        },
        dataType: 'json',
        success: function(res) {
            if (res.success) {
                $('#answer-result-content').html(res.answer);
            } else {
                $('#answer-result-content').html('<span style="color: red;">错误: ' + res.message + '</span>');
            }
        },
        error: function(xhr) {
            $('#answer-result-content').html('<span style="color: red;">请求失败: ' + xhr.responseText + '</span>');
        }
    });
}
</script>
