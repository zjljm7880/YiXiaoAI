<?php
/**
 * TutorPro 插件清理脚本
 * 执行数据库清理操作
 */
try {
    $pdo = new PDO('mysql:host=127.0.0.1;dbname=yixiaoai;charset=utf8', 'root', '402203');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "=== 清理 TutorPro 相关数据 ===\n\n";
    
    // 1. 检查并删除数据表
    $tables = [
        'rf_addon_tutor_question',
        'rf_addon_tutor_answer',
        'rf_addon_tutor_mistake',
        'rf_addon_tutor_knowledge',
        'rf_addon_tutor_report',
        'rf_addon_tutor_task',
        'rf_addon_tutor_config',
    ];
    
    echo "1. 删除数据表:\n";
    foreach ($tables as $table) {
        try {
            $pdo->exec("DROP TABLE IF EXISTS `{$table}`");
            echo "   ✓ {$table}\n";
        } catch (Exception $e) {
            echo "   ✗ {$table}: " . $e->getMessage() . "\n";
        }
    }
    
    // 2. 检查迁移记录
    echo "\n2. 检查迁移记录:\n";
    $stmt = $pdo->query("SELECT * FROM rf_migration WHERE version LIKE '%tutor%'");
    $migrations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($migrations)) {
        echo "   ✓ 没有 tutor 相关迁移记录\n";
    } else {
        foreach ($migrations as $m) {
            echo "   - {$m['version']}\n";
            $pdo->exec("DELETE FROM rf_migration WHERE version = '{$m['version']}'");
            echo "     ✓ 已删除\n";
        }
    }
    
    // 3. 检查插件记录
    echo "\n3. 检查插件记录:\n";
    $stmt = $pdo->query("SELECT * FROM rf_common_addons WHERE name = 'TutorPro'");
    $addon = $stmt->fetch(PDO::FETCH_ASSOC);
    if (empty($addon)) {
        echo "   ✓ 没有 TutorPro 插件记录\n";
    } else {
        echo "   - 找到记录: {$addon['name']}\n";
        $pdo->exec("DELETE FROM rf_common_addons WHERE name = 'TutorPro'");
        echo "     ✓ 已删除\n";
    }
    
    // 4. 检查权限记录
    echo "\n4. 检查权限记录:\n";
    try {
        $stmt = $pdo->query("SELECT * FROM rf_rbac_auth_item WHERE addon_name = 'TutorPro'");
        $perms = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($perms)) {
            echo "   ✓ 没有权限记录\n";
        } else {
            foreach ($perms as $p) {
                echo "   - {$p['name']}\n";
            }
            $pdo->exec("DELETE FROM rf_rbac_auth_item WHERE addon_name = 'TutorPro'");
            echo "     ✓ 已删除 " . count($perms) . " 条记录\n";
        }
    } catch (Exception $e) {
        echo "   ✗ rf_rbac_auth_item 表可能不存在或无 addon_name 字段\n";
    }
    
    echo "\n=== 清理完成 ===\n";
    echo "现在可以重新安装 TutorPro 插件了。\n";
    
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
    echo "文件: " . $e->getFile() . ":" . $e->getLine() . "\n";
}
