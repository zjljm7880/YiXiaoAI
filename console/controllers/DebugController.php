<?php
namespace console\controllers;

use Yii;
use yii\console\Controller;

class DebugController extends Controller
{
    public function actionDetails()
    {
        $db = Yii::$app->db;
        $row = $db->createCommand('SELECT id, raw_handwriting FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1')->queryOne();

        if ($row) {
            echo 'Task ID: ' . $row['id'] . PHP_EOL;
            echo 'raw_handwriting length: ' . strlen($row['raw_handwriting'] ?? '') . PHP_EOL;
            
            $raw = json_decode($row['raw_handwriting'], true);
            if ($raw) {
                // 只显示第一个问题的结构
                if (isset($raw['data'])) {
                    $first = $raw['data'][0] ?? null;
                    if ($first) {
                        echo json_encode($first, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                    }
                }
            } else {
                echo 'raw_handwriting (前5000字符): ' . PHP_EOL;
                echo substr($row['raw_handwriting'] ?? 'empty', 0, 5000);
            }
        }
    }
}
