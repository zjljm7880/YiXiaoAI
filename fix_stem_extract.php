<?php
/**
 * 修复 DataFusionServiceV2.php：
 * 在 reorderSlotsByMathExpression() 方法末尾添加从 reason 提取 stem 的逻辑
 */

$file = "/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/addons/TutorPro/common/services/DataFusionServiceV2.php";
$content = file_get_contents($file);

// 要添加的代码
$newCode = <<<'NEWCODE'
            // 从 reason 文本中提取数学表达式作为 stem（如果还没有 stem）
            foreach ($question['correct_slots'] as &$slot) {
                if (empty($slot['stem'])) {
                    $reason = $slot['merged_reason'] ?? $slot['reason'] ?? '';
                    $expr = $this->extractMathExpression($reason);
                    if (!empty($expr)) {
                        $slot['stem'] = $expr;
                        $slot['stem_source'] = 'reason_extract';
                    }
                }
            }
            unset($slot);
            
NEWCODE;

// 查找插入点：在 "unset($slot); // 解除引用，避免PHP引用陷阱" 之后，"}" 之前
$search = "            unset(\$slot); // 解除引用，避免PHP引用陷阱\n        }\n    }\n    \n    /**\n     * 从文本中提取所有数字";
$replace = "            unset(\$slot); // 解除引用，避免PHP引用陷阱\n            \n" . $newCode . "        }\n    }\n    \n    /**\n     * 从文本中提取所有数字";

if (strpos($content, $search) !== false) {
    $content = str_replace($search, $replace, $content);
    file_put_contents($file, $content);
    echo "✅ 成功添加从 reason 提取 stem 的逻辑\n";
} else {
    echo "❌ 未找到插入点\n";
    // 尝试查找其他可能的位置
    if (strpos($content, '解除引用，避免PHP引用陷阱') !== false) {
        echo "找到引用陷阱行，但上下文不匹配\n";
    }
}
