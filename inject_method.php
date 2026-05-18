<?php
$f = '/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/addons/TutorPro/common/models/Task.php';
$content = file_get_contents($f);

$newMethod = '

    /**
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
            \'/(\d+\s*[－-]\s*\d+)/u\',          // 减法
            \'/(\d+\s*[÷\/\/]\s*\d+)/u\',         // 除法
            \'/(「\d」\s*[+\-×\*÷\/\/]\s*「\d」+)/u\', // 带括号： (336+120)×2
        ];

        $reasonExprs = [];
        foreach ($exprPatterns as $p) {
            if (preg_match_all($p, $slotReason, $m)) {
                foreach ($m[1] as $expr) {
                    $reasonExprs[] = preg_replace(\'/\s+/u\', \'\', $expr);  // 去空格便于比较
                }
            }
        }

        if (empty($reasonExprs)) {
            return null;
        }

        // 步骤2：将 subStems 也标准化（去空格）
        $normalizedSubStems = [];
        foreach ($subStems as $i => $stem) {
            $normalizedSubStems[$i] = preg_replace(\'/\s+/u\', \'\', $stem);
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

// 在 findUniqueBestMatch 方法之前插入新方法
$pos = strpos($content, '    private function findUniqueBestMatch(');
if ($pos === false) {
    echo "ERROR: findUniqueBestMatch not found\n";
    exit(1);
}

$newContent = substr($content, 0, $pos) . $newMethod . substr($content, $pos);
file_put_contents($f, $newContent);
echo "OK: matchSlotToSubStemByExpr() 已插入到 findUniqueBestMatch 之前\n";
