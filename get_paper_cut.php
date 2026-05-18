<?php
$dbHost = '127.0.0.1';
$dbName = 'yixiaoai';
$dbUser = 'root';
$dbPass = '402203';
$pdo = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPass);
$stmt = $pdo->query('SELECT raw_paper_cut FROM rf_addon_tutor_task ORDER BY id DESC LIMIT 1');
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if ($row && !empty($row['raw_paper_cut'])) {
    $data = json_decode($row['raw_paper_cut'], true);
    if ($data) {
        echo "Keys: " . implode(', ', array_keys($data)) . PHP_EOL;
        if (isset($data['qus_result'])) {
            echo "qus_result count: " . count($data['qus_result']) . PHP_EOL;
            $first = $data['qus_result'][0];
            echo "First item keys: " . implode(', ', array_keys($first)) . PHP_EOL;
            if (isset($first['elem_text'])) {
                echo "elem_text: " . json_encode($first['elem_text'], JSON_UNESCAPED_UNICODE) . PHP_EOL;
            }
        }
    }
} else {
    echo "No raw_paper_cut data" . PHP_EOL;
}
