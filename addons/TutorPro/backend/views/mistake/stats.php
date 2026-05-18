<?php

use common\helpers\Html;
use common\helpers\Url;
use addons\TutorPro\common\models\Mistake;

/* @var $this yii\web\View */
/* @var $total int */
/* @var $unmastered int */
/* @var $mastered int */
/* @var $bySubject array */
/* @var $byStudent array */

$this->title = '错题统计';
$this->params['breadcrumbs'][] = ['label' => '错题本', 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
?>

<div class="row">
    <!-- 总体统计 -->
    <div class="col-md-12">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-pie-chart"></i> 错题本统计</h3>
            </div>
            <div class="box-body">
                <div class="row">
                    <div class="col-md-4">
                        <div class="info-box bg-aqua">
                            <div class="info-box-icon"><i class="fa fa-book"></i></div>
                            <div class="info-box-content">
                                <span class="info-box-text">错题总数</span>
                                <span class="info-box-number"><?= $total ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="info-box bg-yellow">
                            <div class="info-box-icon"><i class="fa fa-clock-o"></i></div>
                            <div class="info-box-content">
                                <span class="info-box-text">未掌握</span>
                                <span class="info-box-number"><?= $unmastered ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="info-box bg-green">
                            <div class="info-box-icon"><i class="fa fa-check"></i></div>
                            <div class="info-box-content">
                                <span class="info-box-text">已掌握</span>
                                <span class="info-box-number"><?= $mastered ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 按科目统计 -->
    <div class="col-md-6">
        <div class="box box-info">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-book"></i> 按科目统计</h3>
            </div>
            <div class="box-body table-responsive">
                <?php if (empty($bySubject)): ?>
                    <p class="text-muted text-center">暂无数据</p>
                <?php else: ?>
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>科目</th>
                                <th class="text-center">错题数</th>
                                <th class="text-center">未掌握</th>
                                <th class="text-center">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bySubject as $item): ?>
                            <tr>
                                <td>
                                    <span class="label label-primary">
                                        <?= Mistake::$subjectNames[$item['subject']] ?? $item['subject'] ?>
                                    </span>
                                </td>
                                <td class="text-center"><?= $item['count'] ?></td>
                                <td class="text-center">
                                    <?php if ($item['unmastered'] > 0): ?>
                                        <span class="badge bg-yellow"><?= $item['unmastered'] ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-green">0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?= Html::a('查看', ['index', 'subject' => $item['subject']], [
                                        'class' => 'btn btn-xs btn-primary'
                                    ]) ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- 按学生统计 -->
    <div class="col-md-6">
        <div class="box box-success">
            <div class="box-header with-border">
                <h3 class="box-title"><i class="fa fa-users"></i> 按学生统计</h3>
            </div>
            <div class="box-body table-responsive">
                <?php if (empty($byStudent)): ?>
                    <p class="text-muted text-center">暂无数据</p>
                <?php else: ?>
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>学生</th>
                                <th class="text-center">错题数</th>
                                <th class="text-center">未掌握</th>
                                <th class="text-center">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($byStudent as $item): ?>
                            <tr>
                                <td>
                                    <i class="fa fa-user text-primary"></i>
                                    <?= Html::encode($item['student_name']) ?>
                                </td>
                                <td class="text-center"><?= $item['count'] ?></td>
                                <td class="text-center">
                                    <?php if ($item['unmastered'] > 0): ?>
                                        <span class="badge bg-yellow"><?= $item['unmastered'] ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-green">0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?= Html::a('查看', ['student', 'student_id' => $item['student_id']], [
                                        'class' => 'btn btn-xs btn-primary'
                                    ]) ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="box-footer">
    <?= Html::a('<i class="fa fa-arrow-left"></i> 返回错题本', ['index'], ['class' => 'btn btn-default']) ?>
</div>
