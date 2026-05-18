<?php
/**
 * V2数据融合测试页面 - 简化版
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>V2融合测试 - 诊断模式</h1>";

// 1. 检查文件加载
echo "<h2>1. 文件加载检查</h2>";

$fusionFile = __DIR__ . '/../../common/services/DataFusionServiceV2.php';
if (file_exists($fusionFile)) {
    echo "✅ DataFusionServiceV2.php 存在<br>";
    echo "路径: " . $fusionFile . "<br>";

    // 尝试加载
    require_once $fusionFile;
    echo "✅ 文件加载成功<br>";
} else {
    echo "❌ DataFusionServiceV2.php 不存在<br>";
    echo "查找路径: " . $fusionFile . "<br>";
}

// 2. 检查类是否存在
echo "<h2>2. 类定义检查</h2>";
if (class_exists('addons\TutorPro\common\services\DataFusionServiceV2')) {
    echo "✅ 类 DataFusionServiceV2 存在<br>";
} else {
    echo "❌ 类 DataFusionServiceV2 不存在<br>";
    echo "尝试手动加载...<br>";
    // 显示已加载的类
    echo "<pre>已加载的类（过滤TutorPro）:\n";
    print_r(array_filter(get_declared_classes(), function($c) {
        return strpos($c, 'TutorPro') !== false || strpos($c, 'Fusion') !== false;
    }));
    echo "</pre>";
}

// 3. 检查数据库连接
echo "<h2>3. 数据库连接检查</h2>";
try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4', 'root', '402203');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "✅ 数据库连接成功<br>";

    // 查询任务
    $stmt = $pdo->query("SELECT task_id FROM rf_tutor_task WHERE raw_correct IS NOT NULL AND raw_correct != '' AND raw_correct != 'null' ORDER BY created_at DESC LIMIT 1");
    $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($tasks)) {
        echo "⚠️ 没有找到有raw_correct数据的任务<br>";
    } else {
        echo "✅ 找到 " . count($tasks) . " 个任务<br>";
        echo "任务ID: " . $tasks[0]['task_id'] . "<br>";

        // 4. 尝试执行融合
        echo "<h2>4. V2融合测试</h2>";

        if (class_exists('addons\TutorPro\common\services\DataFusionServiceV2')) {
            try {
                $fusionService = new \addons\TutorPro\common\services\DataFusionServiceV2();
                echo "✅ DataFusionServiceV2 实例化成功<br>";

                // 获取完整任务数据
                $stmt2 = $pdo->prepare("SELECT * FROM rf_tutor_task WHERE task_id = ?");
                $stmt2->execute([$tasks[0]['task_id']]);
                $task = $stmt2->fetch(PDO::FETCH_ASSOC);

                // 解析数据
                $correctData = json_decode($task['raw_correct'] ?? 'null', true);
                $paperCutData = json_decode($task['raw_paper_cut'] ?? 'null', true);

                echo "raw_correct 解析: " . ($correctData ? "成功" : "失败") . "<br>";
                echo "raw_paper_cut 解析: " . ($paperCutData ? "成功" : "失败") . "<br>";

                // 包装
                $correctResult = $correctData ? ['raw_result' => $correctData, 'success' => true] : null;
                $paperCutResult = $paperCutData ? ['raw_result' => $paperCutData, 'success' => true] : null;

                // 执行融合
                $fusionResult = $fusionService->fuse(
                    $tasks[0]['task_id'],
                    null,
                    $paperCutResult,
                    $correctResult,
                    null
                );

                echo "<h3>融合结果</h3>";
                echo "<pre>" . json_encode($fusionResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "</pre>";

            } catch (Exception $e) {
                echo "❌ 融合失败: " . $e->getMessage() . "<br>";
                echo "<pre>" . $e->getTraceAsString() . "</pre>";
            }
        } else {
            echo "❌ 无法实例化，类不存在<br>";
        }
    }

} catch (Exception $e) {
    echo "❌ 数据库连接失败: " . $e->getMessage() . "<br>";
}

echo "<h2>完成</h2>";
