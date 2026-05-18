<?php

use common\helpers\Url;
use addons\TutorPro\backend\assets\TutorProAsset;

// 注册自定义样式
TutorProAsset::register($this);

/* @var $this yii\web\View */
/* @var $stats array */

$this->title = '教师辅助系统';
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <!-- 统计卡片 -->
    <div class="col-lg-3 col-xs-6">
        <div class="small-box bg-aqua">
            <div class="inner">
                <h3><?= $stats['question_count'] ?></h3>
                <p>题目总数</p>
            </div>
            <div class="icon">
                <i class="fa fa-book"></i>
            </div>
            <a href="<?= Url::to(['/tutor-pro/teacher/question']) ?>" class="small-box-footer">
                查看更多 <i class="fa fa-arrow-circle-right"></i>
            </a>
        </div>
    </div>
    
    <div class="col-lg-3 col-xs-6">
        <div class="small-box bg-green">
            <div class="inner">
                <h3><?= $stats['answer_count'] ?></h3>
                <p>批改总数</p>
            </div>
            <div class="icon">
                <i class="fa fa-check-circle"></i>
            </div>
            <a href="<?= Url::to(['/tutor-pro/correction/index']) ?>" class="small-box-footer">
                查看更多 <i class="fa fa-arrow-circle-right"></i>
            </a>
        </div>
    </div>
    
    <div class="col-lg-3 col-xs-6">
        <div class="small-box bg-yellow">
            <div class="inner">
                <h3><?= $stats['correct_rate'] ?>%</h3>
                <p>正确率</p>
            </div>
            <div class="icon">
                <i class="fa fa-line-chart"></i>
            </div>
            <a href="<?= Url::to(['/tutor-pro/report/index']) ?>" class="small-box-footer">
                查看报告 <i class="fa fa-arrow-circle-right"></i>
            </a>
        </div>
    </div>
    
    <div class="col-lg-3 col-xs-6">
        <div class="small-box bg-red">
            <div class="inner">
                <h3><?= $stats['mistake_count'] ?></h3>
                <p>待复习错题</p>
            </div>
            <div class="icon">
                <i class="fa fa-exclamation-triangle"></i>
            </div>
            <a href="<?= Url::to(['/tutor-pro/mistake/index']) ?>" class="small-box-footer">
                查看更多 <i class="fa fa-arrow-circle-right"></i>
            </a>
        </div>
    </div>
</div>

<div class="row">
    <!-- 快捷入口 -->
    <div class="col-md-12">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">快捷入口</h3>
            </div>
            <div class="box-body">
                <div class="row">
                    <div class="col-md-3 col-sm-6 col-xs-12">
                        <a href="<?= Url::to(['/tutor-pro/correction/index']) ?>" class="btn btn-app">
                            <span class="badge bg-green"><?= $stats['today_count'] ?></span>
                            <i class="fa fa-camera"></i> 拍照批改
                        </a>
                    </div>
                    <div class="col-md-3 col-sm-6 col-xs-12">
                        <a href="<?= Url::to(['/tutor-pro/correction/pending']) ?>" class="btn btn-app">
                            <i class="fa fa-clock-o"></i> 待批改
                        </a>
                    </div>
                    <div class="col-md-3 col-sm-6 col-xs-12">
                        <a href="<?= Url::to(['/tutor-pro/mistake/pending']) ?>" class="btn btn-app">
                            <span class="badge bg-red"><?= $stats['mistake_count'] ?></span>
                            <i class="fa fa-repeat"></i> 错题复习
                        </a>
                    </div>
                    <div class="col-md-3 col-sm-6 col-xs-12">
                        <a href="<?= Url::to(['/tutor-pro/teacher/lesson-plan']) ?>" class="btn btn-app">
                            <i class="fa fa-file-text"></i> 教案生成
                        </a>
                    </div>
                    <div class="col-md-3 col-sm-6 col-xs-12">
                        <a href="<?= Url::to(['/tutor-pro/teacher/exam-compose']) ?>" class="btn btn-app">
                            <i class="fa fa-file"></i> 智能组卷
                        </a>
                    </div>
                    <div class="col-md-3 col-sm-6 col-xs-12">
                        <a href="<?= Url::to(['/tutor-pro/report/index']) ?>" class="btn btn-app">
                            <i class="fa fa-bar-chart"></i> 学习报告
                        </a>
                    </div>
                    <div class="col-md-3 col-sm-6 col-xs-12">
                        <a href="<?= Url::to(['/tutor-pro/setting/config']) ?>" class="btn btn-app">
                            <i class="fa fa-gear"></i> 参数设置
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- 使用说明 -->
    <div class="col-md-6">
        <div class="box box-info">
            <div class="box-header with-border">
                <h3 class="box-title">功能介绍</h3>
            </div>
            <div class="box-body">
                <div class="list-group">
                    <a href="#" class="list-group-item">
                        <i class="fa fa-camera text-aqua"></i>
                        <strong>拍照批改</strong>
                        <p class="text-muted">学生拍照上传作业，AI自动批改并返回结果</p>
                    </a>
                    <a href="#" class="list-group-item">
                        <i class="fa fa-exclamation-triangle text-yellow"></i>
                        <strong>错题本</strong>
                        <p class="text-muted">自动收集错题，支持艾宾浩斯遗忘曲线复习</p>
                    </a>
                    <a href="#" class="list-group-item">
                        <i class="fa fa-file-text text-green"></i>
                        <strong>教案生成</strong>
                        <p class="text-muted">AI自动生成教案模板，节省备课时间</p>
                    </a>
                    <a href="#" class="list-group-item">
                        <i class="fa fa-file text-primary"></i>
                        <strong>智能组卷</strong>
                        <p class="text-muted">根据知识点和难度智能组卷</p>
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 待办事项 -->
    <div class="col-md-6">
        <div class="box box-warning">
            <div class="box-header with-border">
                <h3 class="box-title">今日待办</h3>
            </div>
            <div class="box-body">
                <ul class="todo-list">
                    <?php if ($stats['mistake_count'] > 0): ?>
                    <li>
                        <input type="checkbox" id="todo1">
                        <label for="todo1">有 <?= $stats['mistake_count'] ?> 道错题待复习</label>
                    </li>
                    <?php endif; ?>
                    <?php if ($stats['today_count'] > 0): ?>
                    <li>
                        <input type="checkbox" id="todo2">
                        <label for="todo2">今日已批改 <?= $stats['today_count'] ?> 份作业</label>
                    </li>
                    <?php endif; ?>
                    <li>
                        <input type="checkbox" id="todo3" checked>
                        <label for="todo3">配置阿里云API Key</label>
                    </li>
                </ul>
            </div>
        </div>
    </div>
</div>
