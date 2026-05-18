<?php
/**
 * TutorPro 前台布局文件
 */
use yii\helpers\Html;

/* @var $this \yii\web\View */
/* @var $content string */

$this->title = $this->title ?: '教师辅助系统';
?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="<?= Yii::$app->charset ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= Html::encode($this->title) ?></title>
    <?php $this->head() ?>
    <style>
        body { font-family: Arial, 'Microsoft YaHei', sans-serif; margin: 0; padding: 0; background: #f5f5f5; }
        .header { background: #2c3e50; color: white; padding: 15px 20px; }
        .header a { color: white; text-decoration: none; margin-right: 20px; }
        .container { max-width: 1200px; margin: 20px auto; padding: 0 20px; }
    </style>
</head>
<body>
<?php $this->beginBody() ?>

<header class="header">
    <a href="/tutor-pro/"><strong>教师辅助系统</strong></a>
    <a href="/tutor-pro/correction/">拍照批改</a>
    <a href="/tutor-pro/correction/history">历史记录</a>
</header>

<main class="container">
    <?= $content ?>
</main>

<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage() ?>
