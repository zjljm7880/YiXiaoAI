#!/usr/bin/env php
<?php
/**
 * 修复 task_1778976024_9639 的应用题题干（stem）为空的问题
 * 
 * 从 raw_paper_cut 中提取应用题题干，填入 standard_result.slots 和 results.slots
 * 纯 PHP + PDO，无需 Yii2 环境
 */

$dbHost = '127.0.0.1';
$dbPort = 8889;
$dbName = 'yixiaoai';
$dbUser = 'root';
$dbPass = 'root';

$pdo = new PDO(
    "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4",
    $dbUser,
    $dbPass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$taskId = 'task_1778976024_9639';

// 1. 读取任务数据
$stmt = $pdo->prepare("SELECT id, task_id, standard_result, results, raw_paper_cut FROM rf_addon_tutor_task WHERE task_id = ? LIMIT 1");
$stmt->execute([$taskId]);
$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    die("任务 {$taskId} 不存在\n");
}

$standardResult = json_decode($task['standard_result'], true);
$resultsData   = json_decode($task['results'], true);
$rawPaperCut   = json_decode($task['raw_paper_cut'], true);

if (!$standardResult || !$resultsData || !$rawPaperCut) {
    die("JSON 解码失败，请检查数据库字段\n");
}

// 2. 从 raw_paper_cut 提取应用题题干
$paperCutQuestions = $rawPaperCut['qus_result'] ?? $rawPaperCut['questions'] ?? [];
$appStems = [];

foreach ($paperCutQuestions as $pq) {
    // 优先用 content，其次用 stem
    $content = $pq['content'] ?? ($pq['stem'] ?? '');
    if (empty($content) || mb_strlen($content) < 20) continue;

    $punctCount = preg_match_all('/[，。、！？；：,]/u', $content);
    $hasAppKeyword = preg_match('/共卖出|共买了?|更省钱|哪种|还剩|相差|一共|每[天个只箱千克元]|多少[钱千克米元个]|付费|直播|团购|自助餐|卖出/u', $content);

    if (($punctCount >= 3 && mb_strlen($content) > 40) || ($hasAppKeyword && mb_strlen($content) > 30)) {
        $appStems[] = $content;
        echo "找到应用题题干: " . mb_substr($content, 0, 60) . "\n";
    }
}

if (empty($appStems)) {
    die("未在 raw_paper_cut 中找到应用题题干\n");
}

echo "\n共找到 " . count($appStems) . " 道应用题题干\n\n";

// 3. 修复 standard_result.slots 中的空 stem
$appIndex = 0;
if (isset($standardResult['slots']) && is_array($standardResult['slots'])) {
    foreach ($standardResult['slots'] as $i => $slot) {
        if (empty($slot['stem']) && $appIndex < count($appStems)) {
            $standardResult['slots'][$i]['stem'] = $appStems[$appIndex];
            echo "修复 standard_result.slots[{$i}] stem: " . mb_substr($appStems[$appIndex], 0, 60) . "\n";
            $appIndex++;
        }
    }
}

// 4. 修复 results.slots 中的空 stem
$appIndex = 0;
if (isset($resultsData['slots']) && is_array($resultsData['slots'])) {
    foreach ($resultsData['slots'] as $i => $slot) {
        if (empty($slot['stem']) && $appIndex < count($appStems)) {
            $resultsData['slots'][$i]['stem'] = $appStems[$appIndex];
            echo "修复 results.slots[{$i}] stem\n";
            $appIndex++;
        }
    }
}

// 同时修复 results.questions（如果存在）
if (isset($resultsData['questions']) && is_array($resultsData['questions'])) {
    $appIndex = 0;
    foreach ($resultsData['questions'] as $i => $q) {
        if ((empty($q['stem']) || ($q['stem'] ?? '') === '') && $appIndex < count($appStems)) {
            $resultsData['questions'][$i]['stem'] = $appStems[$appIndex];
            $appIndex++;
        }
    }
}

// 5. 保存回数据库
$stmt = $pdo->prepare("UPDATE rf_addon_tutor_task SET standard_result = ?, results = ? WHERE task_id = ?");
$stmt->execute([
    json_encode($standardResult, JSON_UNESCAPED_UNICODE),
    json_encode($resultsData, JSON_UNESCAPED_UNICODE),
    $taskId
]);

echo "\n✅ 数据库已更新\n";
echo "  - standard_result.slots 已修复\n";
echo "  - results.slots / results.questions 已修复\n";
