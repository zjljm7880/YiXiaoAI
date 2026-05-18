<?php
/**
 * 批改结果页面
 * 
 * @var $this \yii\web\View
 * @var $task_id string
 * @var $result array
 */

use yii\helpers\Html;
use yii\helpers\Json;

$this->title = '批改结果';

if (empty($result) || empty($result['results'])) {
    echo '<div class="container" style="padding: 20px;">';
    echo '<h2>暂无结果</h2>';
    echo '<p>任务ID: ' . Html::encode($task_id) . '</p>';
    echo '<p>可能原因：任务不存在、未登录、或任务未完成</p>';
    echo '<p><a href="/tutor/">返回首页</a></p>';
    echo '</div>';
    return;
}

$results = $result['results'];
$slots = $results['slots'] ?? $results['questions'] ?? [];

?>
<div class="container" style="padding: 20px; font-family: Arial, sans-serif;">
    <h2>批改结果</h2>
    <p><strong>任务ID：</strong><?= Html::encode($task_id) ?></p>
    <p><strong>状态：</strong><?= Html::encode($result['status'] ?? 'N/A') ?></p>
    
    <?php if (!empty($slots)): ?>
        <table border="1" cellpadding="8" cellspacing="0" style="border-collapse: collapse; width: 100%; margin-top: 20px;">
            <thead style="background-color: #f5f5f5;">
                <tr>
                    <th>序号</th>
                    <th>题目</th>
                    <th>正确答案</th>
                    <th>学生答案</th>
                    <th>是否正确</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($slots as $index => $slot): 
                    $stem = $slot['stem'] ?? $slot['question'] ?? 'N/A';
                    $correct = $slot['correct_answer'] ?? 'N/A';
                    $student = $slot['student_answer'] ?? 'N/A';
                    $isCorrect = $slot['correct_result'] ?? $slot['is_correct'] ?? null;
                ?>
                    <tr>
                        <td><?= $index + 1 ?></td>
                        <td><?= Html::encode(mb_substr($stem, 0, 100)) ?></td>
                        <td style="color: green; font-weight: bold;"><?= Html::encode($correct) ?></td>
                        <td style="color: <?= ($isCorrect === 1 || $isCorrect === true) ? 'green' : 'red' ?>;">
                            <?= Html::encode($student) ?>
                        </td>
                        <td>
                            <?php if ($isCorrect === 1 || $isCorrect === true): ?>
                                <span style="color: green;">✓ 正确</span>
                            <?php elseif ($isCorrect === 0 || $isCorrect === false): ?>
                                <span style="color: red;">✗ 错误</span>
                            <?php else: ?>
                                <span style="color: gray;">未知</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p style="color: orange;">没有找到题目数据</p>
        <pre style="background: #f5f5f5; padding: 10px; overflow: auto;"><?= Html::encode(Json::encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
    <?php endif; ?>
    
    <p style="margin-top: 20px;"><a href="/tutor/">返回首页</a></p>
</div>
