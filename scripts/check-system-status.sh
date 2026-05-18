#!/bin/bash
# 系统状态检查脚本

echo "=========================================="
echo "🔍 YiXiaoAi 系统状态检查"
echo "=========================================="
echo ""

# 1. Redis 状态
echo "📌 1. Redis 服务状态"
if command -v redis-cli &> /dev/null; then
    if redis-cli ping 2>/dev/null | grep -q "PONG"; then
        echo "   ✅ Redis 运行正常"
    else
        echo "   ❌ Redis 未运行"
        echo "      启动：redis-server --daemonize yes"
    fi
else
    echo "   ⚠️  redis-cli 未安装"
fi

# 2. PHP 状态
echo ""
echo "📌 2. PHP 环境"
if command -v php &> /dev/null; then
    echo "   ✅ PHP 版本：$(php -v | head -1)"
    
    # 检查必要扩展
    echo "   检查扩展:"
    for ext in pdo pdo_mysql curl mbstring json; do
        if php -m | grep -q "$ext"; then
            echo "      ✅ $ext"
        else
            echo "      ❌ $ext (缺失)"
        fi
    done
else
    echo "   ❌ PHP 未安装"
fi

# 3. 数据库连接
echo ""
echo "📌 3. MySQL 数据库"

# 尝试连接
mysql_result=$(mysql -h127.0.0.1 -uyixiao -p402203 -e "SELECT 1" yixiaoai 2>&1)
if [ $? -eq 0 ]; then
    echo "   ✅ MySQL 连接成功"
    
    # 检查表是否存在
    table_count=$(mysql -h127.0.0.1 -uyixiao -p402203 -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='yixiaoai' AND table_name='rf_addon_tutor_task'" yixiaoai 2>/dev/null)
    if [ "$table_count" = "1" ]; then
        echo "   ✅ 任务表存在"
        
        # 统计任务数量
        total=$(mysql -h127.0.0.1 -uyixiao -p402203 -N -e "SELECT COUNT(*) FROM yixiaoai.rf_addon_tutor_task" 2>/dev/null)
        pending=$(mysql -h127.0.0.1 -uyixiao -p402203 -N -e "SELECT COUNT(*) FROM yixiaoai.rf_addon_tutor_task WHERE status IN ('pending','processing','submitting')" 2>/dev/null)
        failed=$(mysql -h127.0.0.1 -uyixiao -p402203 -N -e "SELECT COUNT(*) FROM yixiaoai.rf_addon_tutor_task WHERE status='failed'" 2>/dev/null)
        
        echo "   📊 任务统计:"
        echo "      总任务数：$total"
        echo "      处理中：$pending"
        echo "      失败：$failed"
    else
        echo "   ❌ 任务表不存在"
    fi
else
    echo "   ❌ MySQL 连接失败"
    echo "      $mysql_result"
fi

# 4. 百度 API 配置
echo ""
echo "📌 4. 百度 API 配置"

baidu_config=$(mysql -h127.0.0.1 -uyixiao -p402203 -N -e "SELECT COUNT(*) FROM yixiaoai.{{%addon_tutor_config}} WHERE \`key\` IN ('baidu_app_id','baidu_api_key','baidu_secret_key')" 2>/dev/null)

if [ "$baidu_config" = "3" ]; then
    echo "   ✅ 百度 API 配置完整"
else
    echo "   ❌ 百度 API 配置不完整 (找到 $baidu_config/3 项)"
fi

# 5. 队列 Worker 状态
echo ""
echo "📌 5. 队列 Worker"

worker_count=$(ps aux | grep -v grep | grep "tutor-pro/process" | wc -l)
if [ "$worker_count" -gt 0 ]; then
    echo "   ✅ 队列 Worker 运行中 ($worker_count 个进程)"
else
    echo "   ⚠️  队列 Worker 未运行"
    echo "      启动：cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web && php yii tutor-pro/process --watch"
fi

# 6. Web 目录检查
echo ""
echo "📌 6. Web 目录"

web_dir="/Users/liujiaming/Sites/localhost/www/YiXiaoAi/web"
if [ -d "$web_dir" ]; then
    echo "   ✅ Web 目录存在：$web_dir"
    
    # 检查关键文件
    if [ -f "$web_dir/yii" ]; then
        echo "   ✅ Yii 入口文件存在"
    else
        echo "   ❌ Yii 入口文件缺失"
    fi
    
    if [ -f "$web_dir/process_pending.php" ]; then
        echo "   ✅ 任务处理脚本存在"
    else
        echo "   ❌ 任务处理脚本缺失"
    fi
    
    # 检查 uploads 目录权限
    if [ -d "$web_dir/uploads" ]; then
        if [ -w "$web_dir/uploads" ]; then
            echo "   ✅ uploads 目录可写"
        else
            echo "   ⚠️  uploads 目录不可写"
        fi
    else
        echo "   ⚠️  uploads 目录不存在"
    fi
else
    echo "   ❌ Web 目录不存在：$web_dir"
fi

# 总结和建议
echo ""
echo "=========================================="
echo "💡 建议操作"
echo "=========================================="

# 检查是否有待处理任务
if [ "$pending" -gt 0 ] 2>/dev/null; then
    echo "📌 发现 $pending 个待处理任务"
    echo ""
    echo "启动队列 Worker:"
    echo "  cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web"
    echo "  php yii tutor-pro/process --watch"
    echo ""
    echo "或使用快速启动脚本:"
    echo "  chmod +x /Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/quick-start-queue.sh"
    echo "  /Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/quick-start-queue.sh"
else
    echo "✅ 系统状态正常，没有待处理任务"
fi

echo ""
echo "访问诊断页面查看详细报告:"
echo "  http://yixiaoai/diagnose_queue.php"
echo "  http://yixiaoai/check_baidu_api.php"
