#!/bin/bash
# MAMP Pro 环境下的系统状态检查脚本（使用正确的数据库配置）

echo "=========================================="
echo "🔍 YiXiaoAi MAMP Pro 系统状态检查"
echo "=========================================="

# ========== MAMP PHP 配置 ==========
MAMP_PHP_VERSION="php7.4.33"
MAMP_PHP_PATH="/Applications/MAMP/bin/php/${MAMP_PHP_VERSION}/bin/php"

# MAMP 数据库配置（从你的 config.php）
DB_HOST="127.0.0.1"
DB_PORT="8889"
DB_NAME="yixiaoai"
DB_USER="root"
DB_PASS="root"

# ========== 1. PHP 状态 ==========
echo ""
echo "📌 1. PHP 环境"

if [ -f "$MAMP_PHP_PATH" ]; then
    echo "✅ MAMP PHP 路径：$MAMP_PHP_PATH"
    
    php_version=$($MAMP_PHP_PATH -v 2>&1 | head -1)
    echo "   PHP 版本：$php_version"
    
    echo "   检查扩展:"
    for ext in pdo pdo_mysql curl mbstring json; do
        if $MAMP_PHP_PATH -m 2>/dev/null | grep -q "$ext"; then
            echo "      ✅ $ext"
        else
            echo "      ❌ $ext (缺失)"
        fi
    done
else
    echo "❌ MAMP PHP 未找到：$MAMP_PHP_PATH"
fi

# ========== 2. Redis 状态 ==========
echo ""
echo "📌 2. Redis 服务"

if command -v redis-cli &> /dev/null; then
    if redis-cli ping 2>/dev/null | grep -q "PONG"; then
        echo "✅ Redis 运行正常"
    else
        echo "❌ Redis 未运行"
        MAMP_REDIS_PATH="/Applications/MAMP/Library/bin/redis-server"
        if [ -f "$MAMP_REDIS_PATH" ]; then
            echo "   启动：$MAMP_REDIS_PATH --daemonize yes"
        fi
    fi
else
    echo "⚠️  redis-cli 未找到"
fi

# ========== 3. MySQL 状态（使用正确的 MAMP 配置）==========
echo ""
echo "📌 3. MySQL 数据库"

MAMP_MYSQL_PATH="/Applications/MAMP/Library/bin/mysql"

if [ -f "$MAMP_MYSQL_PATH" ]; then
    echo "   使用 MAMP MySQL: $MAMP_MYSQL_PATH"
    echo "   主机：$DB_HOST:$DB_PORT"
    echo "   数据库：$DB_NAME"
    
    # 尝试连接
    if $MAMP_MYSQL_PATH -h$DB_HOST -P$DB_PORT -u$DB_USER -p$DB_PASS -e "SELECT 1" $DB_NAME &>/dev/null; then
        echo ""
        echo "✅ MySQL 连接成功！"
        
        # 检查表是否存在
        table_count=$($MAMP_MYSQL_PATH -h$DB_HOST -P$DB_PORT -u$DB_USER -p$DB_PASS -N \
            -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_NAME' AND table_name='rf_addon_tutor_task'" $DB_NAME 2>/dev/null)
        
        if [ "$table_count" = "1" ]; then
            echo "✅ 任务表存在"
            
            # 统计任务数量
            total=$($MAMP_MYSQL_PATH -h$DB_HOST -P$DB_PORT -u$DB_USER -p$DB_PASS -N \
                -e "SELECT COUNT(*) FROM $DB_NAME.rf_addon_tutor_task" 2>/dev/null)
            pending=$($MAMP_MYSQL_PATH -h$DB_HOST -P$DB_PORT -u$DB_USER -p$DB_PASS -N \
                -e "SELECT COUNT(*) FROM $DB_NAME.rf_addon_tutor_task WHERE status IN ('pending','processing','submitting')" 2>/dev/null)
            failed=$($MAMP_MYSQL_PATH -h$DB_HOST -P$DB_PORT -u$DB_USER -p$DB_PASS -N \
                -e "SELECT COUNT(*) FROM $DB_NAME.rf_addon_tutor_task WHERE status='failed'" 2>/dev/null)
            
            echo ""
            echo "   📊 任务统计:"
            echo "      总任务数：$total"
            echo "      处理中：$pending"
            echo "      失败：$failed"
        else
            echo ""
            echo "❌ 任务表不存在，可能需要运行迁移"
        fi
        
        # 检查百度 API 配置
        echo ""
        echo "📌 4. 百度 API 配置"
        baidu_config=$($MAMP_MYSQL_PATH -h$DB_HOST -P$DB_PORT -u$DB_USER -p$DB_PASS -N \
            -e "SELECT COUNT(*) FROM $DB_NAME.{{%addon_tutor_config}} WHERE \`key\` IN ('baidu_app_id','baidu_api_key','baidu_secret_key')" 2>/dev/null)
        
        if [ "$baidu_config" = "3" ]; then
            echo "✅ 百度 API 配置完整"
        else
            echo "❌ 百度 API 配置不完整 (找到 $baidu_config/3 项)"
        fi
        
    else
        echo ""
        echo "❌ MySQL 连接失败"
        echo ""
        echo "   请检查:"
        echo "   1. MAMP Pro 中 MySQL 是否已启动（绿色）"
        echo "   2. 端口是否正确：$DB_PORT"
        echo "   3. 用户名密码是否正确：$DB_USER / $DB_PASS"
        echo ""
        echo "   测试连接:"
        echo "   $MAMP_MYSQL_PATH -h$DB_HOST -P$DB_PORT -u$DB_USER -p$DB_PASS $DB_NAME"
    fi
else
    echo "❌ MAMP MySQL 未找到：$MAMP_MYSQL_PATH"
fi

# ========== 4. 队列 Worker 状态 ==========
echo ""
echo "📌 5. 队列 Worker"

worker_count=$(ps aux | grep -v grep | grep "tutor-pro/process" | wc -l)

if [ "$worker_count" -gt 0 ]; then
    echo "✅ 队列 Worker 运行中 ($worker_count 个进程)"
else
    echo "⚠️  队列 Worker 未运行"
fi

# ========== 5. Web 目录检查 ==========
echo ""
echo "📌 6. Web 目录"

web_dir="/Users/liujiaming/Sites/localhost/www/YiXiaoAi/web"

if [ -d "$web_dir" ]; then
    echo "✅ Web 目录存在：$web_dir"
    
    if [ -f "$web_dir/yii" ]; then
        echo "✅ Yii 入口文件存在"
    else
        echo "❌ Yii 入口文件缺失"
    fi
    
    if [ -f "$web_dir/vendor/autoload.php" ]; then
        echo "✅ Composer autoload 存在"
    else
        echo "❌ Composer autoload 缺失"
    fi
    
    if [ -d "$web_dir/uploads" ] && [ -w "$web_dir/uploads" ]; then
        echo "✅ uploads 目录可写"
    else
        echo "⚠️  uploads 目录问题"
    fi
else
    echo "❌ Web 目录不存在：$web_dir"
fi

# ========== 总结和建议 ==========
echo ""
echo "=========================================="
echo "💡 MAMP Pro 环境建议操作"
echo "=========================================="

if [ -f "$MAMP_MYSQL_PATH" ]; then
    pending=$($MAMP_MYSQL_PATH -h$DB_HOST -P$DB_PORT -u$DB_USER -p$DB_PASS -N \
        -e "SELECT COUNT(*) FROM $DB_NAME.rf_addon_tutor_task WHERE status IN ('pending','processing','submitting')" 2>/dev/null)
    
    if [ "$pending" -gt 0 ] 2>/dev/null; then
        echo "📌 发现 $pending 个待处理任务"
        echo ""
        echo "启动队列 Worker (MAMP):"
        echo "  chmod +x /Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-start-queue-fixed.sh"
        echo "  /Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-start-queue-fixed.sh"
    else
        echo "✅ 没有待处理任务，系统准备就绪！"
    fi
fi

echo ""
echo "访问诊断页面:"
echo "  http://yixiaoai/diagnose_queue.php"
echo "  http://yixiaoai/check_baidu_api.php"
