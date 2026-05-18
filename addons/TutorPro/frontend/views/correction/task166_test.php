<?php
/**
 * 任务166测试页视图
 * 
 * @var $this \yii\web\View
 * @var $benchmark_task_id string
 * @var $test_task_id string
 * @var $benchmark_result array
 * @var $test_result array
 */

use yii\helpers\Html;
use yii\helpers\Json;

$this->title = '任务166测试结果';

// 提取slots数据
$benchmarkSlots = [];
$testSlots = [];

if (!empty($benchmark_result) && !empty($benchmark_result['results'])) {
    $benchmarkSlots = $benchmark_result['results']['slots'] ?? $benchmark_result['results']['questions'] ?? [];
}

if (!empty($test_result) && !empty($test_result['results'])) {
    $testSlots = $test_result['results']['slots'] ?? $test_result['results']['questions'] ?? [];
}

// 计算正确率
function calcAccuracy($slots) {
    if (empty($slots)) return ['correct' => 0, 'wrong' => 0, 'total' => 0, 'rate' => 0];
    $correct = 0;
    $wrong = 0;
    foreach ($slots as $slot) {
        $isCorrect = $slot['correct_result'] ?? $slot['is_correct'] ?? null;
        if ($isCorrect === 1 || $isCorrect === true) $correct++;
        elseif ($isCorrect === 0 || $isCorrect === false) $wrong++;
    }
    $total = count($slots);
    $rate = $total > 0 ? round($correct / $total * 100, 1) : 0;
    return ['correct' => $correct, 'wrong' => $wrong, 'total' => $total, 'rate' => $rate];
}

$benchStats = calcAccuracy($benchmarkSlots);
$testStats = calcAccuracy($testSlots);

?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Html::encode($this->title) ?></title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
        .container { max-width: 1400px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        h1 { color: #333; border-bottom: 2px solid #4CAF50; padding-bottom: 10px; }
        h2 { color: #555; margin-top: 30px; }
        h3 { color: #666; }
        .task-info { background: #e8f5e9; padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .task-info p { margin: 5px 0; }
        table { border-collapse: collapse; width: 100%; margin: 15px 0; }
        th { background: #4CAF50; color: white; padding: 10px; text-align: left; }
        td { padding: 8px 10px; border-bottom: 1px solid #ddd; }
        tr:hover { background: #f5f5f5; }
        .correct { color: green; font-weight: bold; }
        .wrong { color: red; font-weight: bold; }
        .unknown { color: gray; }
        .status-badge { display: inline-block; padding: 3px 8px; border-radius: 3px; font-size: 12px; }
        .status-completed { background: #4CAF50; color: white; }
        .status-pending { background: #ff9800; color: white; }
        .status-failed { background: #f44336; color: white; }
        .alert { padding: 15px; border-radius: 5px; margin: 15px 0; }
        .alert-warning { background: #fff3cd; border: 1px solid #ffc107; }
        .alert-danger { background: #f8d7da; border: 1px solid #dc3545; }
        .alert-success { background: #d4edda; border: 1px solid #28a745; }
        .stats { display: flex; gap: 20px; margin: 15px 0; }
        .stat-box { flex: 1; padding: 15px; border-radius: 5px; text-align: center; }
        .stat-box.benchmark { background: #e8f5e9; border: 2px solid #4CAF50; }
        .stat-box.test { background: #e3f2fd; border: 2px solid #2196F3; }
        .stat-number { font-size: 32px; font-weight: bold; margin: 10px 0; }
        .compare-table td { vertical-align: top; }
        .stem-cell { max-width: 300px; word-wrap: break-word; }
        .refresh-btn { display: inline-block; padding: 10px 20px; background: #4CAF50; color: white; text-decoration: none; border-radius: 5px; margin: 10px 0; }
        .refresh-btn:hover { background: #45a049; }
        pre { background: #f5f5f5; padding: 10px; overflow: auto; max-height: 400px; font-size: 12px; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🧪 任务166测试结果对比</h1>
        
        <div class="task-info">
            <p><strong>基准任务：</strong><?= Html::encode($benchmark_task_id) ?></p>
            <p><strong>测试任务：</strong><?= Html::encode($test_task_id) ?> (任务ID: 166)</p>
            <p><strong>测试时间：</strong><?= date('Y-m-d H:i:s') ?></p>
            <p><a href="/tutor-pro/correction/test-task-166" class="refresh-btn">🔄 刷新结果</a></p>
        </div>
        
        <?php if (empty($benchmark_result)): ?>
            <div class="alert alert-danger">
                <strong>⚠️ 基准任务数据缺失！</strong>
                <p>无法加载基准任务 <?= Html::encode($benchmark_task_id) ?> 的数据。</p>
            </div>
        <?php endif; ?>
        
        <?php if (empty($test_result)): ?>
            <div class="alert alert-warning">
                <strong>⚠️ 测试任务数据缺失！</strong>
                <p>任务166 (<?= Html::encode($test_task_id) ?>) 的数据尚未准备好。</p>
                <p>可能原因：</p>
                <ul>
                    <li>任务还在处理中（请等待10-30秒）</li>
                    <li>任务处理失败（<a href="/api/v1/tutor/correction/detail?id=166">查看API返回</a>）</li>
                    <li>代码未重启（需要重启MAMP使修改生效）</li>
                </ul>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($test_result)): ?>
            <?php 
                $testStatus = $test_result['status'] ?? 'unknown';
                $testResults = $test_result['results'] ?? [];
                // 兼容 "success" 和 "completed" 两种状态
                $isCompleted = in_array($testStatus, ['success', 'completed']);
            ?>
            <div class="alert alert-<?= $isCompleted ? 'success' : 'warning' ?>">
                <strong>测试任务状态：</strong>
                <span class="status-badge status-<?= $testStatus ?>"><?= Html::encode($testStatus) ?></span>
                
                <?php if (!$isCompleted): ?>
                    <p>任务尚未完成，请稍后刷新页面。</p>
                <?php endif; ?>
            </div>
            
            <?php if ($isCompleted && empty($testSlots)): ?>
                <div class="alert alert-danger">
                    <strong>❌ 任务完成了，但没有题目数据！</strong>
                    <p>这表明批改API调用失败，但没有正确保存错误信息。</p>
                    <p>请检查：</p>
                    <ol>
                        <li>百度API配置是否正确（<a href="/tutor-pro/config/">后台配置</a>）</li>
                        <li>查看 <code>runtime/logs/app.log</code> 中的错误信息</li>
                        <li>访问 <a href="/api/v1/tutor/correction/detail?id=166">API详情</a> 查看 correct_success 字段</li>
                    </ol>
                    
                    <?php if (!empty($testResults)): ?>
                        <h3>results 字段内容：</h3>
                        <pre><?= Html::encode(Json::encode($testResults, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <?php if (!empty($benchmarkSlots) || !empty($testSlots)): ?>
            <div class="stats">
                <div class="stat-box benchmark">
                    <h3>基准任务</h3>
                    <div class="stat-number"><?= $benchStats['total'] ?></div>
                    <p>总题数: <?= $benchStats['total'] ?></p>
                    <p class="correct">正确: <?= $benchStats['correct'] ?></p>
                    <p class="wrong">错误: <?= $benchStats['wrong'] ?></p>
                    <p>正确率: <?= $benchStats['rate'] ?>%</p>
                </div>
                
                <div class="stat-box test">
                    <h3>测试任务166</h3>
                    <div class="stat-number"><?= $testStats['total'] ?></div>
                    <p>总题数: <?= $testStats['total'] ?></p>
                    <p class="correct">正确: <?= $testStats['correct'] ?></p>
                    <p class="wrong">错误: <?= $testStats['wrong'] ?></p>
                    <p>正确率: <?= $testStats['rate'] ?>%</p>
                </div>
            </div>
            
            <h2>📊 题目对比</h2>
            
            <?php if (empty($testSlots)): ?>
                <div class="alert alert-warning">
                    测试任务没有题目数据，无法对比。
                </div>
            <?php else: ?>
                <table class="compare-table">
                    <thead>
                        <tr>
                            <th>序号</th>
                            <th>基准: stem</th>
                            <th>基准: correct_answer</th>
                            <th>基准: student_answer</th>
                            <th>测试: stem</th>
                            <th>测试: correct_answer</th>
                            <th>测试: student_answer</th>
                            <th>对比</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $maxCount = max(count($benchmarkSlots), count($testSlots));
                        for ($i = 0; $i < $maxCount; $i++): 
                            $benchSlot = $benchmarkSlots[$i] ?? null;
                            $testSlot = $testSlots[$i] ?? null;
                            
                            $benchStem = $benchSlot['stem'] ?? $benchSlot['question'] ?? 'N/A';
                            $benchCorrect = $benchSlot['correct_answer'] ?? 'N/A';
                            $benchStudent = $benchSlot['student_answer'] ?? 'N/A';
                            
                            $testStem = $testSlot['stem'] ?? $testSlot['question'] ?? 'N/A';
                            $testCorrect = $testSlot['correct_answer'] ?? 'N/A';
                            $testStudent = $testSlot['student_answer'] ?? 'N/A';
                            
                            // 对比 correct_answer 是否一致
                            $match = '';
                            if ($benchSlot && $testSlot) {
                                $match = ($benchCorrect === $testCorrect) ? 
                                    '<span class="correct">✓ 一致</span>' : 
                                    '<span class="wrong">✗ 不一致</span>';
                            } elseif ($testSlot && !$benchSlot) {
                                $match = '<span class="unknown">仅测试有</span>';
                            } elseif ($benchSlot && !$testSlot) {
                                $match = '<span class="unknown">仅基准有</span>';
                            }
                        ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td class="stem-cell"><?= Html::encode(mb_substr($benchStem, 0, 50)) ?></td>
                                <td><?= Html::encode($benchCorrect) ?></td>
                                <td><?= Html::encode($benchStudent) ?></td>
                                <td class="stem-cell"><?= Html::encode(mb_substr($testStem, 0, 50)) ?></td>
                                <td><?= Html::encode($testCorrect) ?></td>
                                <td><?= Html::encode($testStudent) ?></td>
                                <td><?= $match ?></td>
                            </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        <?php endif; ?>
        
        <?php if (!empty($test_result) && !empty($testResults)): ?>
            <h2>📝 原始数据 (测试任务)</h2>
            <p>以下是从 <code>results</code> 字段提取的原始数据：</p>
            <pre><?= Html::encode(Json::encode($testResults, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
        <?php endif; ?>
        
        <p style="margin-top: 30px;">
            <a href="/tutor-pro/">← 返回首页</a> | 
            <a href="/api/v1/tutor/correction/detail?id=166">查看API详情</a> |
            <a href="/tutor-pro/correction-test/task-166">刷新本页</a>
        </p>
    </div>
</body>
</html>
