<?php
/**
 * 修复 task_1778981337_3280 的 stem 缺失问题
 * 直接从 raw_paper_cut 读取题干，写入 results.slots 和 standard_result.slots
 * 用法：php fix_stem_task164.php
 */

$db = new PDO('mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$taskId = 'task_1778981337_3280';

// 1. 读取 raw_paper_cut, results, standard_result
$stmt = $db->prepare("SELECT raw_paper_cut, results, standard_result FROM rf_addon_tutor_task WHERE task_id = ?");
$stmt->execute([$taskId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$row) die("Task not found: {$taskId}\n");

$rawPaperCut = json_decode($row['raw_paper_cut'], true);
$results = json_decode($row['results'], true);
$standardResult = json_decode($row['standard_result'], true);

if (!isset($rawPaperCut['questions'])) {
    die("raw_paper_cut.questions not found\n");
}

// 2. 从 raw_paper_cut.questions 提取所有题干文本
$allStems = [];
foreach ($rawPaperCut['questions'] as $q) {
    $content = $q['content'] ?? $q['stem'] ?? '';
    if (!empty($content)) {
        $allStems[] = trim($content);
    }
}
echo "从 raw_paper_cut 提取到 " . count($allStems) . " 个题干：\n";
foreach ($allStems as $i => $s) {
    echo "  [{$i}] " . mb_substr($s, 0, 50) . "\n";
}
echo "\n";

// 3. 对每个 stem 为空的 slot，从 allStems 中找到最佳匹配
function findBestStemForSlot($slot, $allStems) {
    $reason = $slot['reason'] ?? '';
    $correctAnswer = $slot['correct_answer'] ?? '';
    $type = $slot['type'] ?? '';

    $bestStem = '';
    $bestScore = -1;

    foreach ($allStems as $stem) {
        $score = 0;

        // 策略 A：reason 里的数字在 stem 中出现
        preg_match_all('/\d+/', $reason, $reasonNumbers);
        preg_match_all('/\d+/', $stem, $stemNumbers);
        $common = array_intersect($reasonNumbers[0] ?? [], $stemNumbers[0] ?? []);
        $score += count($common) * 10;

        // 策略 B：correct_answer 里的数字在 stem 中出现
        preg_match_all('/\d+/', $correctAnswer, $caNumbers);
        foreach ($caNumbers[0] ?? [] as $n) {
            if (mb_strpos($stem, $n) !== false) $score += 5;
        }

        // 策略 C：算式匹配（短题干如 "85×7"）
        if (mb_strlen($stem) < 20 && preg_match('/[\d×÷+\-=]/', $stem)) {
            if (preg_match('/[\d×÷+\-=]/', $reason)) {
                // 两个都包含算式，给一定分数
                $score += 3;
            }
        }

        // 策略 D：type 匹配（应用题 vs 计算题）
        $isAppStem = preg_match('/[，。、！？；：]/u', $stem) && mb_strlen($stem) > 30;
        $isAppReason = preg_match('/(更省钱|付费|卖出|共|每千克|自助餐)/u', $reason);
        if ($isAppStem && $isAppReason) $score += 15;
        if (!$isAppStem && !$isAppReason) $score += 5; // 都是简单计算题

        if ($score > $bestScore) {
            $bestScore = $score;
            $bestStem = $stem;
        }
    }

    return $bestScore > 0 ? $bestStem : '';
}

// 4. 修复 results.slots
$slots = $results['slots'] ?? [];
$newSlots = [];
$usedStems = [];  // 记录已被使用的 stem，避免重复匹配

echo "=== 修复 results.slots ===\n";
foreach ($slots as $i => $slot) {
    $newSlot = $slot;
    $origStem = $slot['stem'] ?? '';

    if (empty($origStem) || mb_strlen($origStem) < 3) {
        // 找最佳匹配
        $bestStem = '';
        $bestScore = -1;

        foreach ($allStems as $stem) {
            if (in_array($stem, $usedStems)) continue; // 已使用，跳过

            $score = 0;
            $reason = $slot['reason'] ?? '';
            $ca = $slot['correct_answer'] ?? '';

            // 数字交叉验证
            preg_match_all('/\d+/', $reason, $m1);
            preg_match_all('/\d+/', $stem, $m2);
            $score += count(array_intersect($m1[0] ?? [], $m2[0] ?? [])) * 10;

            // correct_answer 数字在 stem 中
            preg_match_all('/\d+/', $ca, $m3);
            foreach ($m3[0] ?? [] as $n) {
                if (mb_strpos($stem, $n) !== false) $score += 5;
            }

            // 短题干（算式）匹配
            if (mb_strlen($stem) < 15 && mb_strlen($origStem) < 15) {
                // 都是短算式，给分
                if (preg_match('/[\d×÷]/', $stem) && preg_match('/[\d×÷]/', $reason)) {
                    $score += 8;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestStem = $stem;
            }
        }

        if ($bestScore > 0) {
            $newSlot['stem'] = $bestStem;
            $usedStems[] = $bestStem;
            echo "[{$i}] ✅ 匹配到: " . mb_substr($bestStem, 0, 40) . " (score={$bestScore})\n";
        } else {
            echo "[{$i}] ❌ 未找到匹配的 stem\n";
        }
    } else {
        // 原有 stem 非空，保留并标记为已使用
        $usedStems[] = $origStem;
        echo "[{$i}] 已有 stem: " . mb_substr($origStem, 0, 30) . "\n";
    }

    $newSlots[] = $newSlot;
}

// 5. 写回数据库
$results['slots'] = $newSlots;
$standardResult['slots'] = $newSlots;

$stmt = $db->prepare("UPDATE rf_addon_tutor_task SET results = ?, standard_result = ? WHERE task_id = ?");
$stmt->execute([
    json_encode($results, JSON_UNESCAPED_UNICODE),
    json_encode($standardResult, JSON_UNESCAPED_UNICODE),
    $taskId
]);

echo "\n✅ 修复完成！已写回数据库。\n";
echo "=== 修复后 results.slots ===\n";
foreach ($newSlots as $i => $s) {
    echo "[{$i}] stem='" . mb_substr($s['stem'] ?? '', 0, 40) . "'\n";
}
