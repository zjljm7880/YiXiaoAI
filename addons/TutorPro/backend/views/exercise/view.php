<?php

use common\helpers\Url;
use common\helpers\Html;

/* @var $homework \addons\TutorPro\common\models\Homework */
/* @var $questions array */

$this->title = $homework->title;
$this->params['breadcrumbs'][] = ['label' => '练习列表', 'url' => Url::to(['index'])];
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="row">
    <div class="col-lg-8">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title"><?= Html::encode($homework->title) ?></h3>
                <div class="box-tools pull-right">
                    <a href="<?= Url::to(['delete', 'id' => $homework->id]) ?>" class="btn btn-danger btn-sm"
                       onclick="return confirm('确定要删除吗？')">
                        删除
                    </a>
                </div>
            </div>
            <div class="box-body">
                <table class="table table-striped">
                    <tr>
                        <td width="30%"><strong>学生</strong></td>
                        <td><?= $homework->student ? Html::encode($homework->student->name) : '-' ?></td>
                    </tr>
                    <tr>
                        <td><strong>班级</strong></td>
                        <td><?= $homework->class ? Html::encode($homework->class->name) : '-' ?></td>
                    </tr>
                    <tr>
                        <td><strong>科目</strong></td>
                        <td><?= $homework->subject ? Html::encode($homework->subject->name) : '-' ?></td>
                    </tr>
                    <tr>
                        <td><strong>类型</strong></td>
                        <td><?= $homework->getTypeName() ?></td>
                    </tr>
                    <tr>
                        <td><strong>状态</strong></td>
                        <td>
                            <?php if ($homework->is_completed): ?>
                                <span class="label label-success">已完成</span>
                            <?php elseif ($homework->is_read): ?>
                                <span class="label label-info">已读</span>
                            <?php else: ?>
                                <span class="label label-default">未读</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <td><strong>发送时间</strong></td>
                        <td><?= date('Y-m-d H:i', $homework->created_at) ?></td>
                    </tr>
                    <?php if ($homework->deadline): ?>
                    <tr>
                        <td><strong>截止时间</strong></td>
                        <td><?= date('Y-m-d H:i', $homework->deadline) ?></td>
                    </tr>
                    <?php endif; ?>
                </table>
                
                <?php if ($homework->content): ?>
                <hr>
                <h4>练习说明</h4>
                <div class="well">
                    <?= nl2br(Html::encode($homework->content)) ?>
                </div>
                <?php endif; ?>
                
                <hr>
                <h4>题目列表</h4>
                <?php if (!empty($questions)): ?>
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th width="60px">题号</th>
                            <th>题目</th>
                            <th width="80px">难度</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($questions as $i => $q): ?>
                        <tr>
                            <td class="text-center"><?= $i + 1 ?></td>
                            <td><?= Html::encode($q['question'] ?? '') ?></td>
                            <td class="text-center">
                                <?php 
                                $level = $q['level'] ?? 1;
                                $colors = [1 => 'success', 2 => 'warning', 3 => 'danger'];
                                $labels = [1 => '简单', 2 => '中等', 3 => '困难'];
                                ?>
                                <span class="label label-<?= $colors[$level] ?>"><?= $labels[$level] ?></span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <p class="text-muted">暂无题目</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
