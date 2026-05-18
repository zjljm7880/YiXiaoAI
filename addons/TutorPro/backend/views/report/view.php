<?php

use common\helpers\Url;
use common\helpers\Html;
use addons\TutorPro\common\models\StudentReport;

/* @var $report \addons\TutorPro\common\models\StudentReport */

$this->title = '学生分析报告';
$this->params['breadcrumbs'][] = ['label' => '报告列表', 'url' => Url::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="row">
    <div class="col-lg-8">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <?= $report->student ? Html::encode($report->student->name) : '' ?> - 
                    <?= $report->subject ? Html::encode($report->subject->name) : '' ?> - 
                    <?= StudentReport::getPeriodOptions()[$report->period] ?? $report->period ?>学习报告
                </h3>
                <div class="box-tools pull-right">
                    <a href="<?= Url::to(['student-history', 'student_id' => $report->student_id]) ?>" class="btn btn-info btn-sm">
                        历史报告
                    </a>
                    <a href="<?= Url::to(['delete', 'id' => $report->id]) ?>" class="btn btn-danger btn-sm"
                       onclick="return confirm('确定要删除吗？')">
                        删除
                    </a>
                </div>
            </div>
            <div class="box-body">
                
                <!-- 基本统计 -->
                <div class="row">
                    <div class="col-sm-4">
                        <div class="info-box">
                            <span class="info-box-icon bg-aqua">
                                <i class="fa fa-tasks"></i>
                            </span>
                            <div class="info-box-content">
                                <span class="info-box-text">完成作业</span>
                                <span class="info-box-number"><?= $report->total_tasks ?> 题</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="info-box">
                            <span class="info-box-icon <?= $report->correct_rate >= 80 ? 'bg-green' : ($report->correct_rate >= 60 ? 'bg-yellow' : 'bg-red') ?>">
                                <i class="fa fa-check-circle"></i>
                            </span>
                            <div class="info-box-content">
                                <span class="info-box-text">正确率</span>
                                <span class="info-box-number"><?= $report->correct_rate ?>%</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="info-box">
                            <span class="info-box-icon bg-blue">
                                <i class="fa fa-calendar"></i>
                            </span>
                            <div class="info-box-content">
                                <span class="info-box-text">报告日期</span>
                                <span class="info-box-number"><?= $report->report_date ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <hr>
                
                <!-- 薄弱知识点 -->
                <?php if ($report->weak_points): ?>
                <div class="alert alert-danger">
                    <h4><i class="icon fa fa-exclamation-triangle"></i> 薄弱知识点</h4>
                    <p><?= Html::encode($report->weak_points) ?></p>
                </div>
                <?php endif; ?>
                
                <!-- 擅长知识点 -->
                <?php if ($report->strong_points): ?>
                <div class="alert alert-success">
                    <h4><i class="icon fa fa-star"></i> 擅长知识点</h4>
                    <p><?= Html::encode($report->strong_points) ?></p>
                </div>
                <?php endif; ?>
                
                <!-- 学习建议 -->
                <?php if ($report->suggestions): ?>
                <div class="alert alert-info">
                    <h4><i class="icon fa fa-lightbulb"></i> 学习建议</h4>
                    <p><?= Html::encode($report->suggestions) ?></p>
                </div>
                <?php endif; ?>
                
                <!-- AI分析详情 -->
                <?php if ($report->ai_analysis): ?>
                <hr>
                <h4>AI分析详情</h4>
                <div class="well">
                    <?= nl2br(Html::encode($report->ai_analysis)) ?>
                </div>
                <?php endif; ?>
                
                <hr>
                <div class="text-muted">
                    <small>
                        报告教师：<?= $report->teacher ? Html::encode($report->teacher->name) : '-' ?> |
                        生成时间：<?= date('Y-m-d H:i', $report->created_at) ?>
                    </small>
                </div>
                
            </div>
        </div>
    </div>
</div>
