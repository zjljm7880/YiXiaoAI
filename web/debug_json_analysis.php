<?php
/**
 * 文档解析JSON数据分析脚本
 * 用于调试应用题题干丢失和题目数量问题
 */

// 读取JSON文件
$jsonFile = 'C:/Users/Administrator/Downloads/file-hlOrsc2QdFrQscs0QZ8aL05skW9MqvKP.json';
$jsonContent = file_get_contents($jsonFile);
$data = json_decode($jsonContent, true);

if (!$data) {
    die("JSON解析失败\n");
}

echo "=" . str_repeat("=", 60) . "\n";
echo "文档解析JSON数据分析\n";
echo "=" . str_repeat("=", 60) . "\n\n";

// 1. 基本信息
echo "【基本信息】\n";
echo "文件名: " . ($data['file_name'] ?? 'N/A') . "\n";
echo "文件ID: " . ($data['file_id'] ?? 'N/A') . "\n";
echo "页数: " . count($data['pages'] ?? []) . "\n\n";

// 2. 统计各类型的layouts
echo "【Layouts 统计】\n";
$page = $data['pages'][0] ?? [];
$layouts = $page['layouts'] ?? [];
$typeCount = [];
foreach ($layouts as $layout) {
    $type = $layout['type'] ?? 'unknown';
    if (!isset($typeCount[$type])) {
        $typeCount[$type] = 0;
    }
    $typeCount[$type]++;
}
foreach ($typeCount as $type => $count) {
    echo "  - {$type}: {$count}个\n";
}
echo "\n";

// 3. 所有文本layouts详情
echo "【所有 Layouts 详情】\n";
$textLayouts = [];
foreach ($layouts as $i => $layout) {
    $type = $layout['type'] ?? 'unknown';
    $text = $layout['text'] ?? '';
    $pos = $layout['position'] ?? [];
    $layoutId = $layout['layout_id'] ?? "layout-{$i}";
    
    if ($type === 'text' || $type === 'paragraph_title') {
        $textLayouts[] = [
            'id' => $layoutId,
            'num' => $i + 1,
            'type' => $type,
            'text' => $text,
            'position' => $pos,
            'top' => $pos[1] ?? 0,
            'bottom' => ($pos[1] ?? 0) + ($pos[3] ?? 0),
        ];
    }
}

// 按top排序
usort($textLayouts, function($a, $b) {
    return $a['top'] - $b['top'];
});

foreach ($textLayouts as $tl) {
    $preview = mb_substr($tl['text'], 0, 40);
    if (mb_strlen($tl['text']) > 40) {
        $preview .= "...";
    }
    $preview = str_replace(["\n", "\r"], " ", $preview);
    printf("  [%2d] %-15s top=%-5d %s\n", 
        $tl['num'], 
        $tl['type'], 
        $tl['top'],
        $preview
    );
}
echo "\n";

// 4. 分析题目分布
echo "【题目分布分析】\n";

// 计算题（用竖式计算）
$calc2Layouts = array_filter($textLayouts, function($t) {
    return $t['type'] === 'text' && strpos($t['text'], '用竖式计算') !== false;
});
echo "2. 用竖式计算（8分）\n";
if (!empty($calc2Layouts)) {
    $calc2 = array_values($calc2Layouts)[0];
    echo "  - 标题位置: top={$calc2['top']}\n";
    echo "  - 标题文本: {$calc2['text']}\n";
    echo "  - 后续display_formula layouts:\n";
    foreach ($layouts as $l) {
        if ($l['type'] === 'display_formula') {
            $pos = $l['position'] ?? [];
            $top = $pos[1] ?? 0;
            if ($top > $calc2['top'] && $top < 700) {
                echo "    * layout {$l['layout_id']}: top={$top}\n";
            }
        }
    }
}

// 计算题（计算下面各题）
$calc3Layouts = array_filter($textLayouts, function($t) {
    return $t['type'] === 'text' && strpos($t['text'], '计算下面') !== false;
});
echo "3. 计算下面各题（9分）\n";
if (!empty($calc3Layouts)) {
    $calc3 = array_values($calc3Layouts)[0];
    echo "  - 标题位置: top={$calc3['top']}\n";
    echo "  - 标题文本: {$calc3['text']}\n";
    echo "  - 后续display_formula layouts:\n";
    foreach ($layouts as $l) {
        if ($l['type'] === 'display_formula') {
            $pos = $l['position'] ?? [];
            $top = $pos[1] ?? 0;
            if ($top > $calc3['top'] && $top < 900) {
                echo "    * layout {$l['layout_id']}: top={$top}\n";
            }
        }
    }
}

// 应用题
$appLayouts = array_filter($textLayouts, function($t) {
    return $t['type'] === 'text' && (
        strpos($t['text'], '乡村电商') !== false || 
        strpos($t['text'], '星星和爸爸') !== false ||
        strpos($t['text'], '解答问题') !== false
    );
});
echo "4. 解答问题（31分）\n";
foreach ($appLayouts as $al) {
    $preview = mb_substr($al['text'], 0, 60);
    if (mb_strlen($al['text']) > 60) {
        $preview .= "...";
    }
    $preview = str_replace(["\n", "\r"], " ", $preview);
    echo "  - layout {$al['id']}: top={$al['top']}\n";
    echo "    文本: {$preview}\n";
}
echo "\n";

// 5. 模拟问题：Y距离分析
echo "【Y距离分析 - 题干匹配问题】\n";
$maxYDistThreshold = 300;

// 假设批改slot在y=1700-2100位置（学生作答区域）
$假设SlotYPositions = [1700, 1800, 1900, 2000, 2100];

foreach ($假设SlotYPositions as $slotY) {
    echo "如果批改slot在 y={$slotY}:\n";
    
    foreach ($appLayouts as $al) {
        $yDist = $slotY - $al['bottom'];
        $status = ($yDist <= $maxYDistThreshold) ? "✓ 可以匹配" : "✗ 距离太远";
        echo "  - 题干({$al['id']}, top={$al['top']}, bottom={$al['bottom']}): Y距离={$yDist} {$status}\n";
    }
    echo "\n";
}

echo "=" . str_repeat("=", 60) . "\n";
echo "结论: 需要增加Y距离阈值或改进匹配策略\n";
echo "=" . str_repeat("=", 60) . "\n";
