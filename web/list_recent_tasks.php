<?php
/**
 * 查看最近的任务列表
 */

try {
    $pdo = new PDO(
        'mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8mb4',
        'root',
        '402203',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $sql = "SELECT 
        task_id,
        student_name,
        status,
        submit_status,
        result_status,
        api_success_flags,
        fusion_status,
        raw_paper_cut IS NOT NULL AND LENGTH(raw_paper_cut) > 0 as has_paper_cut,
        raw_doc_analysis IS NOT NULL AND LENGTH(raw_doc_analysis) > 0 as has_doc_analysis,
        raw_correct IS NOT NULL AND LENGTH(raw_correct) > 0 as has_correct,
        standard_result IS NOT NULL AND LENGTH(standard_result) > 0 as has_standard,
        results IS NOT NULL AND LENGTH(results) > 0 as has_results,
        created_at,
        completed_at
    FROM rf_addon_tutor_task 
    ORDER BY created_at DESC
    LIMIT 20";

    $tasks = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

    echo "============================================\n";
    echo "最近20个任务列表\n";
    echo "============================================\n\n";

    echo "| # | task_id | 学生 | 状态 | API标志 | 融合状态 | paper_cut | doc_analysis | correct | standard |\n";
    echo "|---|---------|------|------|---------|---------|-----------|--------------|---------|---------|\n";

    $i = 1;
    foreach ($tasks as $task) {
        $createdAt = date('m-d H:i', $task['created_at']);
        $taskId = substr($task['task_id'], 0, 20) . '...';
        $apiFlags = !empty($task['api_success_flags']) ? '✅' : '❌';
        $fusionStatus = $task['fusion_status'] ?? 'pending';
        $fusionIcon = $fusionStatus === 'success' ? '✅' : ($fusionStatus === 'failed' ? '❌' : '⏳');
        
        $paperCutIcon = $task['has_paper_cut'] ? '✅' : '❌';
        $docAnalysisIcon = $task['has_doc_analysis'] ? '✅' : '❌';
        $correctIcon = $task['has_correct'] ? '✅' : '❌';
        $standardIcon = $task['has_standard'] ? '✅' : '❌';
        
        echo "| {$i} | {$taskId} | {$task['student_name']} | {$task['result_status']} | {$apiFlags} | {$fusionIcon} | {$paperCutIcon} | {$docAnalysisIcon} | {$correctIcon} | {$standardIcon} |\n";
        $i++;
    }

    echo "\n============================================\n";

    // 统计有原始数据的任务数量
    $withRawData = 0;
    foreach ($tasks as $task) {
        if ($task['has_paper_cut'] || $task['has_doc_analysis'] || $task['has_correct']) {
            $withRawData++;
        }
    }
    echo "有原始API数据的任务: {$withRawData}/20\n";

} catch (PDOException $e) {
    echo "数据库错误: " . $e->getMessage() . "\n";
}
