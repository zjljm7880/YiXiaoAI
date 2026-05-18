<?php
/**
 * 批改任务监控调试页面 - 使用实际表结构
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ========== 配置 ==========
define('DB_DSN', 'mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4');
define('DB_USER', 'yixiao');
define('DB_PASS', '402203');
define('BAIDU_API_KEY', 'f8QLVzfvDK5qQKM4cFr29r1R');
define('BAIDU_SECRET_KEY', 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi');

// ========== 数据库连接 ==========
function getDb() {
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function getTaskTable() {
    return 'rf_addon_tutor_task';
}

// ========== 获取表结构 ==========
try {
    $pdo = getDb();
    $taskTable = getTaskTable();
    $stmt = $pdo->query("DESCRIBE {$taskTable}");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_column($columns, 'Field');
} catch (Exception $e) {
    die("表结构获取失败: " . $e->getMessage());
}

// ========== 百度 Token ==========
function getBaiduToken() {
    $url = "https://aip.baidubce.com/oauth/2.0/token?grant_type=client_credentials&client_id=" . BAIDU_API_KEY . "&client_secret=" . BAIDU_SECRET_KEY;
    $response = @file_get_contents($url);
    $data = json_decode($response, true);
    if (empty($data['access_token'])) {
        throw new Exception('获取百度Token失败');
    }
    return $data['access_token'];
}

// ========== 解析百度批改结果 ==========
function parseBaiduResult($result, $task) {
    $questions = [];
    $correct = 0;
    $wrong = 0;
    $unanswered = 0;
    
    $imageResults = $result['result']['task_result']['imageResults'] ?? [];
    
    foreach ($imageResults as $imageResult) {
        $items = $imageResult['result'] ?? [];
        
        foreach ($items as $idx => $item) {
            $typeCode = $item['type'] ?? 0;
            $typeNames = ['选择题', '判断题', '填空题', '问答题', '其他'];
            $typeName = $typeNames[$typeCode] ?? '其他';
            
            // 获取学生答案和正确答案
            $studentAnswer = '';
            $correctAnswer = '';
            $isCorrect = null;
            $correctResult = 0;
            
            $arr = $item['arr'] ?? [];
            foreach ($arr as $a) {
                $sa = $a['studentAnswer'] ?? '';
                $ra = $a['rectifyAnswer'] ?? '';
                if (!empty($sa) && $studentAnswer === '') $studentAnswer = $sa;
                if (!empty($ra) && $correctAnswer === '') $correctAnswer = $ra;
            }
            
            // 判断是否正确
            if (!empty($studentAnswer) && !empty($correctAnswer)) {
                $isCorrect = trim($studentAnswer) === trim($correctAnswer);
                $correctResult = $isCorrect ? 1 : 2;
            } elseif (empty($studentAnswer)) {
                $correctResult = 3; // 未答
                $isCorrect = false;
            }
            
            if ($correctResult === 1) $correct++;
            elseif ($correctResult === 2) $wrong++;
            elseif ($correctResult === 3) $unanswered++;
            
            // 位置信息
            $location = $item['location'] ?? [];
            
            $questions[] = [
                'question_id' => $idx + 1,
                'type' => $typeName,
                'stem' => '',
                'student_answer' => $studentAnswer,
                'correct_answer' => $correctAnswer,
                'correct_result' => $correctResult,
                'is_correct' => $isCorrect,
                'reason' => $correctResult === 1 ? 'Correct' : ($correctResult === 2 ? 'Wrong' : ($correctResult === 3 ? 'Unanswered' : 'Not graded')),
                'location' => $location,
            ];
        }
    }
    
    $total = count($questions);
    $score = ($correct + $unanswered) > 0 && $total > 0 ? round(($correct + $unanswered) / $total * 100) : 0;
    
    return [
        'task_id' => $task['task_id'] ?? '',
        'batch_id' => $task['task_id'] ?? '',
        'subject' => $task['subject'] ?? 'math',
        'grade_level' => $task['grade_level'] ?? 7,
        'student_id' => $task['student_id'] ?? 0,
        'student_name' => $task['student_name'] ?? '',
        'questions' => $questions,
        'summary' => [
            'total' => $total,
            'correct' => $correct,
            'wrong_count' => $wrong,
            'unanswered_count' => $unanswered,
            'score' => $score,
        ],
        'success' => true,
    ];
}

// ========== 生成批改图片 ==========
function generateCorrectedImage($imagePath, $questions, $summary) {
    if (!file_exists($imagePath)) return '';
    
    $imageInfo = getimagesize($imagePath);
    $imageType = $imageInfo[2];
    
    switch ($imageType) {
        case IMAGETYPE_JPEG: $image = imagecreatefromjpeg($imagePath); break;
        case IMAGETYPE_PNG: $image = imagecreatefrompng($imagePath); break;
        default: return '';
    }
    
    if (!$image) return '';
    
    $width = imagesx($image);
    $height = imagesy($image);
    
    // 在每道题目的位置绘制对号/叉号
    foreach ($questions as $q) {
        $location = $q['location'] ?? [];
        $isCorrect = $q['is_correct'] ?? null;
        
        if ($isCorrect === null || empty($location)) continue;
        
        $left = $location['left'] ?? 0;
        $top = $location['top'] ?? 0;
        $w = $location['width'] ?? 50;
        $h = $location['height'] ?? 30;
        
        $cx = $left + $w / 2;
        $cy = $top + $h / 2;
        
        $markSize = 70;
        $lineWidth = 6;
        
        if ($isCorrect === true) {
            $color = imagecolorallocate($image, 24, 160, 88);
            imagesetthickness($image, (int)$lineWidth);
            $x1 = $cx - $markSize * 0.5; $y1 = $cy;
            $x2 = $cx - $markSize * 0.15; $y2 = $cy + $markSize * 0.35;
            $x3 = $cx + $markSize * 0.5; $y3 = $cy - $markSize * 0.35;
            imageline($image, (int)$x1, (int)$y1, (int)$x2, (int)$y2, $color);
            imageline($image, (int)$x2, (int)$y2, (int)$x3, (int)$y3, $color);
        } else {
            $color = imagecolorallocate($image, 255, 77, 79);
            imagesetthickness($image, (int)$lineWidth);
            $x1 = $cx - $markSize * 0.4; $y1 = $cy - $markSize * 0.4;
            $x2 = $cx + $markSize * 0.4; $y2 = $cy + $markSize * 0.4;
            $x3 = $cx + $markSize * 0.4; $y3 = $cy - $markSize * 0.4;
            $x4 = $cx - $markSize * 0.4; $y4 = $cy + $markSize * 0.4;
            imageline($image, (int)$x1, (int)$y1, (int)$x2, (int)$y2, $color);
            imageline($image, (int)$x3, (int)$y3, (int)$x4, (int)$y4, $color);
        }
    }
    
    // 绘制分数卡片
    $cardWidth = 180;
    $cardHeight = 100;
    $cardX = $width - $cardWidth - 30;
    $cardY = 30;
    
    $bgColor = imagecolorallocate($image, 102, 126, 234);
    $textColor = imagecolorallocate($image, 255, 255, 255);
    $scoreColor = imagecolorallocate($image, 255, 220, 100);
    
    imagefilledrectangle($image, $cardX, $cardY, $cardX + $cardWidth, $cardY + $cardHeight, $bgColor);
    
    $score = $summary['score'] ?? 0;
    $correct = $summary['correct'] ?? 0;
    $wrong = $summary['wrong_count'] ?? 0;
    
    $fontPath = 'C:/Windows/Fonts/msyh.ttc';
    if (file_exists($fontPath) && function_exists('imagettftext')) {
        imagettftext($image, 18, 0, $cardX + 15, $cardY + 35, $textColor, $fontPath, '得分');
        imagettftext($image, 36, 0, $cardX + 15, $cardY + 85, $scoreColor, $fontPath, "{$score}分");
        imagettftext($image, 16, 0, $cardX + 130, $cardY + 85, $textColor, $fontPath, "✓{$correct} ✗{$wrong}");
    } else {
        $fontSize = 5;
        imagestring($image, $fontSize, $cardX + 30, $cardY + 20, $score . '分', $textColor);
        imagestring($image, $fontSize, $cardX + 20, $cardY + 50, "{$correct}对{$wrong}错", $textColor);
    }
    
    // 保存
    $originalDir = dirname($imagePath);
    $filename = 'corrected_' . time() . '_' . basename($imagePath);
    $savePath = $originalDir . '/' . $filename;
    
    if (!is_writable($originalDir)) return '';
    
    switch ($imageType) {
        case IMAGETYPE_JPEG: imagejpeg($image, $savePath, 90); break;
        case IMAGETYPE_PNG: imagepng($image, $savePath); break;
        default: imagejpeg($image, $savePath, 90);
    }
    imagedestroy($image);
    
    if (!file_exists($savePath)) return '';
    
    return '/uploads/correction/' . basename($savePath);
}

// ========== 提交到百度 ==========
function submitToBaidu($taskId, $pdo, $taskTable) {
    $stmt = $pdo->prepare("SELECT * FROM {$taskTable} WHERE id=?");
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();
    if (!$task) return ['ok' => false, 'msg' => '任务不存在'];
    
    // 获取图片
    $images = $task['images'] ?? '';
    $imgData = json_decode($images, true);
    $imgPath = is_array($imgData) ? ($imgData[0] ?? '') : $images;
    if (empty($imgPath)) return ['ok' => false, 'msg' => '图片路径为空'];
    
    // 本地路径处理
    if (strpos($imgPath, 'http') !== 0) {
        $localPath = 'H:/phpstudy_pro/WWW/YiXiaoAi/web/' . ltrim($imgPath, '/');
        if (!file_exists($localPath)) return ['ok' => false, 'msg' => '图片不存在'];
        $base64 = base64_encode(file_get_contents($localPath));
    } else {
        return ['ok' => false, 'msg' => '暂不支持远程图片'];
    }
    
    // 提交到百度
    $token = getBaiduToken();
    $url = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/create_task?access_token=' . $token;
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['image' => $base64, 'only_split' => false]));
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $response = curl_exec($ch);
    curl_close($ch);
    
    $result = json_decode($response, true);
    
    if (isset($result['error_code'])) {
        $err = $result['error_msg'] ?? $result['error_code'];
        // 更新 results 字段存储错误信息
        $errorData = json_encode(['error' => $err, 'time' => date('Y-m-d H:i:s')]);
        $pdo->prepare("UPDATE {$taskTable} SET status='failed', results=? WHERE id=?")->execute([$errorData, $taskId]);
        return ['ok' => false, 'msg' => '百度API错误: ' . $err, 'raw' => $result];
    }
    
    // 检查同步返回结果
    if (isset($result['imageResults'])) {
        $pdo->prepare("UPDATE {$taskTable} SET status='completed', results=? WHERE id=?")->execute([$response, $taskId]);
        return ['ok' => true, 'msg' => '同步批改完成', 'raw' => $result];
    }
    
    $baiduTaskId = $result['result']['task_id'] ?? null;
    if (!$baiduTaskId) return ['ok' => false, 'msg' => '无法获取百度任务ID', 'raw' => $result];
    
    // 更新 baidu_task_id 字段存储百度任务ID（不修改 task_id，前端轮询用它）
    $pdo->prepare("UPDATE {$taskTable} SET status='processing', baidu_task_id=? WHERE id=?")->execute([$baiduTaskId, $taskId]);
    
    return ['ok' => true, 'msg' => '已提交到百度 (baidu_task_id: ' . $baiduTaskId . ')', 'raw' => $result];
}

// ========== 查询百度结果 ==========
function pollBaiduResult($taskId, $pdo, $taskTable) {
    $stmt = $pdo->prepare("SELECT * FROM {$taskTable} WHERE id=?");
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();
    if (!$task) return ['ok' => false, 'msg' => '任务不存在'];

    // 使用 baidu_task_id 而不是 task_id（task_id 是前端轮询用的）
    $baiduTaskId = $task['baidu_task_id'] ?? null;
    if (!$baiduTaskId) return ['ok' => false, 'msg' => '没有百度任务ID (baidu_task_id字段为空)'];
    
    $token = getBaiduToken();
    $url = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/get_result?access_token=' . $token . '&task_id=' . $baiduTaskId;
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $response = curl_exec($ch);
    curl_close($ch);
    
    $result = json_decode($response, true);
    
    if (isset($result['error_code'])) {
        return ['ok' => false, 'msg' => '百度API错误: ' . ($result['error_msg'] ?? $result['error_code']), 'raw' => $result];
    }
    
    $status = $result['result']['task_status'] ?? -1;
    
    if ($status == 2) {
        // 解析百度结果并生成前端期望的格式
        $parsedResult = parseBaiduResult($result, $task);
        
        // 生成批改图片
        $correctedImageUrl = '';
        $images = $task['images'] ?? '';
        $imgData = json_decode($images, true);
        $imgPath = is_array($imgData) ? ($imgData[0] ?? '') : $images;
        if (!empty($imgPath)) {
            $localPath = 'H:/phpstudy_pro/WWW/YiXiaoAi/web/' . ltrim($imgPath, '/');
            if (file_exists($localPath)) {
                $correctedImageUrl = generateCorrectedImage($localPath, $parsedResult['questions'] ?? [], $parsedResult['summary'] ?? []);
            }
        }
        
        // 添加 corrected_image_url
        $parsedResult['corrected_image_url'] = $correctedImageUrl;
        
        $pdo->prepare("UPDATE {$taskTable} SET status='completed', results=? WHERE id=?")->execute([json_encode($parsedResult, JSON_UNESCAPED_UNICODE), $taskId]);
        return ['ok' => true, 'msg' => '批改完成!', 'raw' => $parsedResult];
    } elseif ($status == 3) {
        $err = $result['result']['task_result']['error_msg'] ?? json_encode($result['result']['task_result'] ?? []);
        $errorData = json_encode(['error' => $err, 'time' => date('Y-m-d H:i:s')]);
        $pdo->prepare("UPDATE {$taskTable} SET status='failed', results=? WHERE id=?")->execute([$errorData, $taskId]);
        return ['ok' => false, 'msg' => '百度批改失败: ' . $err, 'raw' => $result];
    } else {
        return ['ok' => true, 'msg' => "处理中 (status=$status)", 'raw' => $result];
    }
}

// ========== 重置任务 ==========
function resetTask($taskId, $pdo, $taskTable) {
    $pdo->prepare("UPDATE {$taskTable} SET status='pending', task_id=NULL, results=NULL WHERE id=?")->execute([$taskId]);
    return ['ok' => true, 'msg' => '已重置为待提交'];
}

// ========== 辅助函数 ==========
function formatTime($timestamp) {
    if (empty($timestamp) || $timestamp === null) return '<span style="color:#999">-</span>';
    // 如果是数字时间戳
    if (is_numeric($timestamp)) {
        return date('Y-m-d H:i:s', $timestamp);
    }
    // 如果是日期字符串，直接返回
    return htmlspecialchars($timestamp);
}

function formatTimeField($val) {
    if (empty($val)) return '<span style="color:#999">无</span>';
    // 尝试解析
    if (is_numeric($val)) {
        return date('Y-m-d H:i:s', (int)$val);
    }
    return htmlspecialchars($val);
}

function safeJsonDecode($str) {
    if (empty($str)) return null;
    return json_decode($str, true);
}

function safeJsonDisplay($data) {
    if ($data === null || $data === '') return '<em style="color:#888">无数据</em>';
    $decoded = safeJsonDecode($data);
    if ($decoded === null) return '<span style="color:#888">' . htmlspecialchars($data) . '</span>';
    return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}

function statusTag($s) {
    $map = [
        'pending' => ['bg' => '#f0a020', 'txt' => '待处理'],
        'processing' => ['bg' => '#9c27b0', 'txt' => '处理中'],
        'completed' => ['bg' => '#18a058', 'txt' => '已完成'],
        'failed' => ['bg' => '#d03050', 'txt' => '失败'],
    ];
    $v = $map[$s] ?? ['bg' => '#888', 'txt' => ($s ?: 'NULL')];
    return "<span style='background:{$v['bg']};color:#fff;padding:2px 8px;border-radius:4px;font-size:12px'>{$v['txt']}</span>";
}

// ========== 处理请求 ==========
$msg = '';
$msgType = 'ok';
$rawOutput = '';
$taskTable = getTaskTable();
$act = trim($_GET['act'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['id'] ?? 0);
    $action = trim($_POST['action'] ?? '');
    
    if ($id <= 0) {
        $msg = '缺少任务ID';
        $msgType = 'error';
    } else {
        try {
            $res = null;
            if ($action === 'submit') {
                $res = submitToBaidu($id, $pdo, $taskTable);
            } elseif ($action === 'poll') {
                $res = pollBaiduResult($id, $pdo, $taskTable);
            } elseif ($action === 'reset') {
                $res = resetTask($id, $pdo, $taskTable);
            } else {
                $msg = '未知操作: ' . $action;
                $msgType = 'error';
            }
            
            if ($res) {
                $msg = $res['msg'];
                $msgType = $res['ok'] ? 'ok' : 'error';
                if (isset($res['raw'])) {
                    $rawOutput = json_encode($res['raw'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                }
            }
        } catch (Exception $e) {
            $msg = '异常: ' . $e->getMessage();
            $msgType = 'error';
        }
    }
}

// ========== 获取数据 ==========
try {
    $total = $pdo->query("SELECT COUNT(*) FROM {$taskTable}")->fetchColumn();
    $pending = $pdo->query("SELECT COUNT(*) FROM {$taskTable} WHERE status='pending' OR status IS NULL")->fetchColumn();
    $processing = $pdo->query("SELECT COUNT(*) FROM {$taskTable} WHERE status='processing'")->fetchColumn();
    $failed = $pdo->query("SELECT COUNT(*) FROM {$taskTable} WHERE status='failed'")->fetchColumn();
    $completed = $pdo->query("SELECT COUNT(*) FROM {$taskTable} WHERE status='completed'")->fetchColumn();
} catch (Exception $e) {
    $total = $pending = $processing = $failed = $completed = 0;
    $dbError = '查询失败: ' . $e->getMessage();
}

// 待处理任务
$pendingTasks = [];
try {
    $stmt = $pdo->query("SELECT * FROM {$taskTable} WHERE status='pending' OR status IS NULL ORDER BY id DESC LIMIT 50");
    $pendingTasks = $stmt->fetchAll();
} catch (Exception $e) {
    $dbError = '查询失败: ' . $e->getMessage();
}

// 已完成/失败任务
$completedTasks = [];
try {
    $stmt = $pdo->query("SELECT * FROM {$taskTable} WHERE status IN ('completed', 'failed', 'processing') ORDER BY id DESC LIMIT 50");
    $completedTasks = $stmt->fetchAll();
} catch (Exception $e) {
    // 忽略
}

// 详情
$detail = null;
if ($act === 'detail' && !empty($_GET['id'])) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM {$taskTable} WHERE id=?");
        $stmt->execute([$_GET['id']]);
        $detail = $stmt->fetch();
    } catch (Exception $e) {
        // 忽略
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>批改任务监控</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,'Segoe UI','Microsoft YaHei',sans-serif;background:#f0f2f5;padding:20px;color:#333}
.container{max-width:1500px;margin:0 auto}
h1{font-size:24px;margin-bottom:20px}
h2{font-size:16px;margin:16px 0 10px;font-weight:600}
h3{font-size:14px;color:#666;margin:12px 0 8px}
a{color:#2080f0;text-decoration:none}
.card{background:#fff;border-radius:10px;padding:20px;margin-bottom:16px;box-shadow:0 1px 3px rgba(0,0,0,.08)}
.msg{padding:12px 16px;border-radius:6px;margin-bottom:16px;font-size:14px}
.msg.ok{background:#d4edda;color:#155724;border:1px solid #c3e6cb}
.msg.error{background:#f8d7da;color:#721c24;border:1px solid #f5c6cb}
.stats{display:grid;grid-template-columns:repeat(5,1fr);gap:12px;margin-bottom:20px}
.stat{background:#fff;border-radius:10px;padding:20px;text-align:center;box-shadow:0 1px 3px rgba(0,0,0,.08)}
.stat .n{font-size:32px;font-weight:bold}
.stat .l{color:#888;font-size:13px;margin-top:6px}
table{width:100%;border-collapse:collapse;font-size:13px}
th,td{padding:10px 12px;text-align:left;border-bottom:1px solid #eee}
th{background:#f8f9fa;color:#666;font-weight:600}
tr:hover{background:#fafafa}
.btn{display:inline-block;padding:6px 12px;border-radius:6px;text-decoration:none;font-size:12px;color:#fff;background:#6c757d;border:none;cursor:pointer}
.btn:hover{opacity:0.85}
.btn-primary{background:#2080f0}
.btn-success{background:#18a058}
.btn-warning{background:#f0a020}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:16px}
.info-item{padding:10px 0;border-bottom:1px solid #f0f0f0}
.info-item .l{color:#999;font-size:12px;margin-bottom:4px}
.info-item .v{font-size:14px;word-break:break-all}
pre{background:#1e1e1e;color:#d4d4d4;padding:12px;border-radius:6px;overflow:auto;max-height:300px;font-size:12px}
pre.light{background:#f5f5f5;color:#333}
.fresh-btn{display:inline-block;padding:8px 16px;background:#2080f0;color:#fff;border-radius:6px;margin-left:12px}
.cols-info{background:#e8f4fd;padding:12px;border-radius:6px;margin-bottom:16px;font-size:12px;color:#1565c0}
.cols-info code{background:#fff;padding:2px 6px;border-radius:4px}
.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
</style>
</head>
<body>
<div class="container">

<div class="cols-info">
    <strong>表字段：</strong> <?= implode(', ', array_map(function($c){return '<code>'.$c.'</code>';}, $colNames)) ?>
</div>

<?php if (!empty($dbError)): ?>
<div class="msg error"><?= htmlspecialchars($dbError) ?></div>
<?php endif; ?>

<?php if ($msg): ?>
<div class="msg <?= $msgType ?>">
    <?= htmlspecialchars($msg) ?>
    <?php if ($rawOutput): ?>
    <details style="margin-top:10px">
        <summary style="cursor:pointer;color:inherit">查看API原始返回</summary>
        <pre><?= htmlspecialchars($rawOutput) ?></pre>
    </details>
    <?php endif; ?>
</div>
<?php endif; ?>

<h1>批改任务监控 <a href="debug_correction.php" class="fresh-btn">刷新</a></h1>

<div class="stats">
    <div class="stat"><div class="n" style="color:#2080f0"><?= $total ?></div><div class="l">总任务数</div></div>
    <div class="stat"><div class="n" style="color:#f0a020"><?= $pending ?></div><div class="l">待处理</div></div>
    <div class="stat"><div class="n" style="color:#9c27b0"><?= $processing ?></div><div class="l">处理中</div></div>
    <div class="stat"><div class="n" style="color:#d03050"><?= $failed ?></div><div class="l">失败</div></div>
    <div class="stat"><div class="n" style="color:#18a058"><?= $completed ?></div><div class="l">已完成</div></div>
</div>

<?php if ($act === 'detail' && $detail): ?>
<a href="debug_correction.php">&larr; 返回列表</a>

<div class="card" style="margin-top:12px">
    <h2>任务详情 (ID: <?= $detail['id'] ?>)</h2>
    <div class="grid">
        <?php foreach ($detail as $key => $val): ?>
        <div class="info-item">
            <div class="l"><?= htmlspecialchars($key) ?></div>
            <div class="v"><?php
                // 时间字段格式化
                if (in_array($key, ['created_at', 'updated_at', 'submit_at', 'completed_at', 'checked_at'])) {
                    echo formatTimeField($val);
                } else {
                    echo htmlspecialchars(is_string($val) ? $val : json_encode($val, JSON_UNESCAPED_UNICODE));
                }
            ?></div>
        </div>
        <?php endforeach; ?>
    </div>
    
    <div class="actions">
        <form method="post" style="display:inline">
            <input type="hidden" name="id" value="<?= $detail['id'] ?>">
            <input type="hidden" name="action" value="submit">
            <button class="btn btn-primary" type="submit">提交到百度</button>
        </form>
        <form method="post" style="display:inline">
            <input type="hidden" name="id" value="<?= $detail['id'] ?>">
            <input type="hidden" name="action" value="poll">
            <button class="btn btn-success" type="submit">查询结果</button>
        </form>
        <form method="post" style="display:inline">
            <input type="hidden" name="id" value="<?= $detail['id'] ?>">
            <input type="hidden" name="action" value="reset">
            <button class="btn btn-warning" type="submit">重置</button>
        </form>
    </div>
</div>

<?php 
// 显示试卷图片
$images = $detail['images'] ?? '';
$imgData = safeJsonDecode($images);
$imgUrls = is_array($imgData) ? $imgData : ($images ? [$images] : []);
if (!empty($imgUrls)):
?>
<div class="card">
    <h3>试卷图片 (<?= count($imgUrls) ?>张)</h3>
    <?php foreach ($imgUrls as $idx => $img): 
        if (empty($img)) continue;
        $url = (strpos($img, 'http') === 0) ? $img : 'http://yixiaoai/' . ltrim($img, '/');
    ?>
    <p style="margin:4px 0">图片<?= $idx + 1 ?>: <?= htmlspecialchars($img) ?></p>
    <img src="<?= htmlspecialchars($url) ?>" style="max-width:800px;border:1px solid #eee;border-radius:6px;margin-bottom:12px" onerror="this.style.display='none'">
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php 
// 显示 results
$results = $detail['results'] ?? '';
if (!empty($results)):
?>
<div class="card">
    <h3>批改结果 (results)</h3>
    <pre><?= safeJsonDisplay($results) ?></pre>
</div>
<?php endif; ?>

<?php else: ?>
<!-- 列表页 -->
<div class="card">
    <h2>待处理任务 (<?= count($pendingTasks) ?>)</h2>
    <table>
    <thead>
    <tr>
        <th>ID</th>
        <th>科目</th>
        <th>状态</th>
        <th>时间</th>
        <th>操作</th>
    </tr>
    </thead>
    <tbody>
    <?php if (empty($pendingTasks)): ?>
    <tr><td colspan="5" style="text-align:center;color:#888;padding:40px">暂无待处理任务 🎉</td></tr>
    <?php else: foreach ($pendingTasks as $t): ?>
    <tr>
        <td><?= $t['id'] ?></td>
        <td><?= htmlspecialchars($t['subject'] ?? '-') ?></td>
        <td><?= statusTag($t['status'] ?? null) ?></td>
        <td><?= formatTimeField($t['created_at'] ?? '') ?></td>
        <td>
            <a href="?act=detail&id=<?= $t['id'] ?>" class="btn btn-primary">详情</a>
            <form method="post" style="display:inline">
                <input type="hidden" name="id" value="<?= $t['id'] ?>">
                <input type="hidden" name="action" value="submit">
                <button class="btn btn-primary" type="submit">提交</button>
            </form>
        </td>
    </tr>
    <?php endforeach; endif; ?>
    </tbody>
    </table>
</div>

<div class="card">
    <h2>已完成/处理中/失败 (<?= count($completedTasks) ?>)</h2>
    <table>
    <thead>
    <tr>
        <th>ID</th>
        <th>科目</th>
        <th>状态</th>
        <th>时间</th>
        <th>操作</th>
    </tr>
    </thead>
    <tbody>
    <?php if (empty($completedTasks)): ?>
    <tr><td colspan="5" style="text-align:center;color:#888;padding:40px">暂无数据</td></tr>
    <?php else: foreach ($completedTasks as $t): ?>
    <tr>
        <td><?= $t['id'] ?></td>
        <td><?= htmlspecialchars($t['subject'] ?? '-') ?></td>
        <td><?= statusTag($t['status'] ?? null) ?></td>
        <td><?= formatTimeField($t['created_at'] ?? '') ?></td>
        <td>
            <a href="?act=detail&id=<?= $t['id'] ?>" class="btn btn-primary">详情</a>
            <form method="post" style="display:inline">
                <input type="hidden" name="id" value="<?= $t['id'] ?>">
                <input type="hidden" name="action" value="poll">
                <button class="btn btn-success" type="submit">查询</button>
            </form>
            <form method="post" style="display:inline">
                <input type="hidden" name="id" value="<?= $t['id'] ?>">
                <input type="hidden" name="action" value="reset">
                <button class="btn btn-warning" type="submit">重置</button>
            </form>
        </td>
    </tr>
    <?php endforeach; endif; ?>
    </tbody>
    </table>
</div>
<?php endif; ?>

</div>
</body>
</html>
