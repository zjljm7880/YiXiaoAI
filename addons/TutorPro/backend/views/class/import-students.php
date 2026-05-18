<?php

use common\helpers\Url;
use common\helpers\Html;

$this->title = '批量导入学生';
$this->params['breadcrumbs'][] = ['label' => '班级列表', 'url' => Url::to(['index'])];
$this->params['breadcrumbs'][] = ['label' => '学生管理', 'url' => Url::to(['students', 'class_id' => $classId])];
$this->params['breadcrumbs'][] = $this->title;

?>

<div class="wrapper wrapper-content animated fadeInRight">
    <div class="row">
        <div class="col-sm-8">
            <div class="ibox float-e-margins">
                <div class="ibox-title">
                    <h5><?= $this->title ?></h5>
                </div>
                <div class="ibox-content">
                    <div class="alert alert-info">
                        <p><i class="fa fa-info-circle"></i> 支持 CSV 格式导入，每行一个学生。</p>
                        <p>格式：姓名,学号,性别(1男/2女),手机（可选）</p>
                        <p>示例：<code>张三,001,1,13800138000</code></p>
                    </div>

                    <form action="<?= Url::to(['import-students', 'class_id' => $classId]) ?>" 
                          method="post" enctype="multipart/form-data">
                        <input name="_csrf-backend" type="hidden" value="<?= Yii::$app->request->csrfToken ?>">

                        <div class="form-group">
                            <label class="col-sm-3 control-label">选择 CSV 文件</label>
                            <div class="col-sm-9">
                                <input type="file" name="csv_file" accept=".csv" class="form-control" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <div class="col-sm-9 col-sm-offset-3">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fa fa-upload"></i> 导入
                                </button>
                                <a href="<?= Url::to(['students', 'class_id' => $classId]) ?>" class="btn btn-default">
                                    返回
                                </a>
                            </div>
                        </div>
                    </form>

                    <hr>

                    <h4>手动输入</h4>
                    <p class="text-muted">如果不想使用文件导入，也可以手动逐个添加学生：</p>
                    <a href="<?= Url::to(['student-edit', 'class_id' => $classId]) ?>" class="btn btn-success">
                        <i class="fa fa-plus"></i> 添加单个学生
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
