<?php
/**
 * 查看最新任务的文档解析结果结构
 */
require 'H:/phpstudy_pro/WWW/YiXiaoAi/vendor/autoload.php';
$config = require 'H:/phpstudy_pro/WWW/YiXiaoAi/config/web.php';
new \yii\web\Application($config);

$tasks = Yii::$app->db->createCommand('SELECT task_id, images, doc_parse_result, created_at FROM rf_tutor_task ORDER BY created_at DESC LIMIT 1')->queryAll();
if ($tasks) {
    echo "最新任务ID: " . $tasks[0]['task_id'] . PHP_EOL;
    echo "图片: " . $tasks[0]['images'] . PHP_EOL;
    $docParse = json_decode($tasks[0]['doc_parse_result'] ?? '{}', true);
    if (!empty($docParse)) {
        echo PHP_EOL . "=== 文档解析结果结构 ===" . PHP_EOL;
        echo "Pages数量: " . count($docParse['pages'] ?? []) . PHP_EOL;
        if (!empty($docParse['pages'])) {
            $page = $docParse['pages'][0];
            echo "Layouts数量: " . count($page['layouts'] ?? []) . PHP_EOL;
            echo PHP_EOL . "=== Layouts类型分布 ===" . PHP_EOL;
            $types = [];
            foreach ($page['layouts'] ?? [] as $l) {
                $types[$l['type']] = ($types[$l['type']] ?? 0) + 1;
            }
            foreach ($types as $t => $c) {
                echo "$t: $c" . PHP_EOL;
            }
            echo PHP_EOL . "=== 所有Layouts（按Y坐标排序）===" . PHP_EOL;
            $layouts = $page['layouts'] ?? [];
            usort($layouts, function($a, $b) {
                return ($a['position'][1] ?? 0) - ($b['position'][1] ?? 0);
            });
            foreach ($layouts as $i => $l) {
                $pos = $l['position'] ?? [];
                $y = $pos[1] ?? 0;
                $x = $pos[0] ?? 0;
                $text = mb_substr($l['text'] ?? '', 0, 100);
                echo sprintf("%2d. [%-15s] Y=%-6d X=%-6d | %s", $i+1, $l['type'], $y, $x, $text) . PHP_EOL;
            }
        }
    } else {
        echo "无文档解析结果" . PHP_EOL;
    }
}
