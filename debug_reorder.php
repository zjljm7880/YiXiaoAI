<?php
/**
 * 独立测试 convertStandardV2ToLegacy() 逻辑 
 * 不依赖 Yii2，直接模拟调用
 */

// 1. 从 DB 读取 task 160 的 standard_result
$pdo = new PDO("mysql:host=127.0.0.1;port=8889;dbname=yixiaoai;charset=utf8mb4", "root", "root");
$stmt = $pdo->prepare("SELECT standard_result FROM rf_addon_tutor_task WHERE id = 160");
$stmt->execute();
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row || empty($row['standard_result'])) {
    echo "No standard_result found\n";
    exit(1);
}

$standardData = json_decode($row['standard_result'], true);
if (!$standardData || !isset($standardData['questions'])) {
    echo "Invalid standard_result format\n";
    exit(1);
}

echo "=== standard_result has " . count($standardData['questions']) . " parent questions ===\n\n";

// 2. 模拟 convertStandardV2ToLegacy() 的精简版
// 只关注 Q1 (竖式计算) 的 slot 排序问题

$questionsV2 = $standardData['questions'];
$q = $questionsV2[0];  // Q1: "用竖式计算。 260×3= ..."

$parentStem = $q['stem'] ?? '';
$correctSlots = $q['correct_slots'] ?? [];
$subStems = extractSubQuestionStems($parentStem, $parentStem);

echo "Parent stem: " . mb_substr($parentStem, 0, 50) . "\n";
echo "SubStems (" . count($subStems) . "):\n";
foreach ($subStems as $i => $s) {
    echo "  [$i] $s\n";
}

echo "\nCorrect Slots (" . count($correctSlots) . "):\n";
foreach ($correctSlots as $si => $slot) {
    $reason = $slot['merged_reason'] ?? $slot['reason'] ?? '';
    echo "  Slot [$si] reason: " . mb_substr($reason, 0, 60) . "\n";
}

// 3. 测试 matchSlotToSubStemByExpr() 逻辑（不依赖 $this）
echo "\n=== Testing re-ordering ===\n";
if (!empty($subStems) && count($subStems) === count($correctSlots)) {
    $reorderedSlots = [];
    foreach ($correctSlots as $cs) {
        $csReason = $cs['merged_reason'] ?? $cs['reason'] ?? '';
        $matchedIndex = matchSlotToSubStemByExpr($csReason, $subStems);
        echo "  Slot reason: " . mb_substr($csReason, 0, 40) . "\n";
        echo "    -> matchedSubIndex = " . var_export($matchedIndex, true) . "\n";
        if ($matchedIndex !== null) {
            $reorderedSlots[$matchedIndex] = $cs;
        }
    }
    ksort($reorderedSlots);
    echo "\nRe-ordered slots:\n";
    foreach ($reorderedSlots as $i => $slot) {
        $r = $slot['merged_reason'] ?? '';
        echo "  [$i] " . mb_substr($r, 0, 50) . "\n";
    }
} else {
    echo "SKIPPED: subStems count != correctSlots count\n";
}

// ========== 辅助函数（从 Task.php 复制逻辑，改为独立函数）==========

function extractSubQuestionStems($parentStem, $parentFullStem = '') {
    $text = $parentStem ?: $parentFullStem;
    if (empty($text)) return [];
    $text = preg_replace('/^\d+[\.、]\s*/u', '', $text);
    $text = preg_replace('/用竖式计算[。\.]\s*/u', '', $text);
    $text = preg_replace('/计算下面各题[。\.]\s*/u', '', $text);
    $subStems = [];
    if (preg_match_all('/(\d+\s*[×\*×xX]\s*\d+\s*=)/u', $text, $matches)) {
        foreach ($matches[1] as $match) {
            $cleaned = preg_replace('/(\d)\s+([×\*×xX=])/u', '$1$2', trim($match));
            $cleaned = preg_replace('/([×\*×xX])\s+(\d)/u', '$1$2', $cleaned);
            $subStems[] = $cleaned;
        }
    }
    return $subStems;
}

function matchSlotToSubStemByExpr($slotReason, $subStems) {
    if (empty($slotReason) || empty($subStems)) return null;
    
    $exprPatterns = [
        '/(\d+\s*[×\*×xX]\s*\d+)/u',
        '/(\d+\s*[＋+]\s*\d+)/u',
        '/(\d+\s*[－－]\s*\d+)/u',
        '/(\d+\s*[÷\/?\/]\s*\d+)/u',
    ];
    
    $reasonExprs = [];
    foreach ($exprPatterns as $p) {
        if (preg_match_all($p, $slotReason, $m)) {
            foreach ($m[1] as $expr) {
                $reasonExprs[] = preg_replace('/\s+/u', '', $expr);
            }
        }
    }
    if (empty($reasonExprs)) return null;
    
    $normalizedSubStems = [];
    foreach ($subStems as $i => $stem) {
        $normalizedSubStems[$i] = preg_replace('/\s+/u', '', $stem);
    }
    
    foreach ($reasonExprs as $rExpr) {
        foreach ($normalizedSubStems as $i => $nStem) {
            if (strpos($nStem, $rExpr) !== false) {
                return $i;
            }
        }
    }
    return null;
}
