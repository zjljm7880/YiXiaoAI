<?php

use common\helpers\Url;
use common\helpers\Html;
use addons\TutorPro\common\models\TutorClass;

/* @var $class \addons\TutorPro\common\models\TutorClass */
/* @var $classTeachers array */
/* @var $headTeacher \addons\TutorPro\common\models\ClassTeacher */
/* @var $students array */

$this->title = $class->name . ' - 班级详情';
$this->params['breadcrumbs'][] = ['label' => '班级列表', 'url' => Url::to(['index'])];
$this->params['breadcrumbs'][] = '班级详情';

?>

<div class="row">
    <!-- 班级基本信息 -->
    <div class="col-lg-4">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">班级信息</h3>
                <div class="box-tools pull-right">
                    <a href="<?= Url::to(['edit', 'id' => $class->id]) ?>" class="btn btn-primary btn-sm">
                        编辑班级
                    </a>
                </div>
            </div>
            <div class="box-body">
                <table class="table table-striped">
                    <tr>
                        <td width="40%"><strong>班级名称</strong></td>
                        <td><?= Html::encode($class->name) ?></td>
                    </tr>
                    <tr>
                        <td><strong>年级</strong></td>
                        <td><?= TutorClass::getGradeOptions()[$class->grade] ?? '-' ?></td>
                    </tr>
                    <tr>
                        <td><strong>班主任</strong></td>
                        <td>
                            <?php if ($headTeacher && $headTeacher->teacher): ?>
                                <span class="label label-success"><?= Html::encode($headTeacher->teacher->name) ?></span>
                            <?php else: ?>
                                <span class="text-muted">未设置</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <td><strong>学生人数</strong></td>
                        <td><?= count($students) ?> 人</td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
    
    <!-- 任课教师 -->
    <div class="col-lg-4">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">任课教师</h3>
            </div>
            <div class="box-body table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>科目</th>
                            <th>教师</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($classTeachers)): ?>
                            <tr>
                                <td colspan="2" class="text-center text-muted">暂无任课教师</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($classTeachers as $ct): ?>
                                <?php if ($ct['subject'] && $ct['teacher']): ?>
                                    <tr>
                                        <td>
                                            <?= Html::encode($ct['subject']['name']) ?>
                                            <?php if ($ct['is_class_teacher'] == 1): ?>
                                                <span class="label label-warning">班主任</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= Html::encode($ct['teacher']['name']) ?></td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- 学生列表 -->
    <div class="col-lg-4">
        <div class="box">
            <div class="box-header with-border">
                <h3 class="box-title">学生列表</h3>
                <div class="box-tools pull-right">
                    <a href="<?= Url::to(['students', 'class_id' => $class->id]) ?>" class="btn btn-primary btn-sm">
                        管理学生
                    </a>
                </div>
            </div>
            <div class="box-body table-responsive" style="max-height: 400px;">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>学号</th>
                            <th>姓名</th>
                            <th>性别</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students)): ?>
                            <tr>
                                <td colspan="3" class="text-center text-muted">暂无学生</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach (array_slice($students, 0, 20) as $student): ?>
                                <tr>
                                    <td><?= Html::encode($student->student_no ?: '-') ?></td>
                                    <td><?= Html::encode($student->name) ?></td>
                                    <td><?= $student->gender == 1 ? '男' : '女' ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (count($students) > 20): ?>
                                <tr>
                                    <td colspan="3" class="text-center text-muted">
                                        ... 共 <?= count($students) ?> 名学生
                                    </td>
                                </tr>
                            <?php endif; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
