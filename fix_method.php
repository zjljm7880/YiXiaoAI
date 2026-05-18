<?php
$f = '/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/addons/TutorPro/common/models/Task.php';
$content = file_get_contents($f);

// 找到 matchSlotToSubStemByExpr 方法的开始和结束
$startTag = '    private function matchSlotToSubStemByExpr($slotReason, $subStems)';
$endTag = '    private function findUniqueBestMatch(';

$startPos = strpos($content, $startTag);
if ($startPos === false) {
    echo "ERROR: matchSlotToSubStemByExpr not found\n";
    exit(1);
}
$endPos = strpos($content, $endTag, $startPos);
if ($endPos === false) {
    echo "ERROR: findUniqueBestMatch not found (end of matchSlotToSubStemByExpr)\n";
    exit(1);
}

// 正确的方法代码
$newMethod = '    /**
     * 从 reason 中提取算式，再匹配到对应的子题索引
     * 
     * 策略：从 reason 中提取数学算式（如 "85×7"），
     * 然后在 subStems 中找到包含该算式的子题，返回其索引。
     * 
     * 这比 calculateMatchScore() 更可靠，因为它直接匹配算式。
     *
     * @param string $slotReason slot 的 reason 文本
     * @param array $subStems 提取的子题题干列表
     * @return int|null 匹配到的 subStem 索引，未匹配则返回 null
     */
    private function matchSlotToSubStemByExpr($slotReason, $subStems)
    {
        if (empty($slotReason) || empty($subStems)) {
            return null;
        }

        // 步骤1：从 reason 中提取所有数学算式
        $exprPatterns = [
            \'/(\d+\s*[×\*×xX]\s*\d+)/u\',          // 乘法：260×3
            \'/(\d+\s*[＋+]\s*\d+)/u\',          // 加法
            \'/(\d+\s*[－－]\s*\d+)/u\',          // 减法
            \'/(\d+\s*[÷\/?\/]\s*\d+)/u\',         // 除法
            \'/(「\d」\s*[+\-×\*÷\/?\/]\s*「\d」+)/u\', // 带括号： (336+120)×2
        ];

        $reasonExprs = [];
        foreach ($exprPatterns as $p) {
            if (preg_match_all($p, $slotReason, $m)) {
                foreach ($m[1] as $expr) {
                    $reasonExprs[] = preg_replace(\'/\s+/\', \'\', $expr);  // 去空格便于比较
                }
            }
        }

        if (empty($reasonExprs)) {
            return null;
        }

        // 步骤2：将 subStems 也标准化（去空格）
        $normalizedSubStems = [];
        foreach ($subStems as $i => $stem) {
            $normalizedSubStems[$i] = preg_replace(\'/\s+/\', \'\', $stem);
        }

        // 步骤3：逐个 reason 算式与 subStems 匹配
        foreach ($reasonExprs as $rExpr) {
            foreach ($normalizedSubStems as $i => $nStem) {
                // 检查标准化后的 subStem 是否包含 reason 中的算式
                if (strpos($nStem, $rExpr) !== false) {
                    return $i;
                }
            }
        }

        return null;
    }

';

// 替换旧的方法代码
$newContent = substr($content, 0, $startPos) . $newMethod . substr($content, $endPos);
file_put_contents($f, $newContent);
echo "OK: matchSlotToSubStemByExpr() 已重新注入（语法修复）\n";
