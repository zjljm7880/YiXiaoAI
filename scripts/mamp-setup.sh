#!/bin/bash
# MAMP 环境配置脚本

echo "=========================================="
echo "🔧 YiXiaoAi MAMP 环境配置"
echo "=========================================="

# ========== 1. 检查并设置 PATH ==========
echo ""
echo "📌 步骤 1: 配置环境变量"

MAMP_PHP_PATH="/Applications/MAMP/bin/php/php8.2.0/bin"
MAMP_MYSQL_PATH="/Applications/MAMP/Library/bin"

# 检查是否已配置
if [[ ":$PATH:" != *":$MAMP_PHP_PATH:"* ]]; then
    echo "   添加 MAMP PHP 到 PATH..."
    export PATH="$MAMP_PHP_PATH:$PATH"
    echo "   ✅ 已临时添加 MAMP PHP 到 PATH"
else
    echo "   ✅ PATH 已包含 MAMP PHP"
fi

if [[ ":$PATH:" != *":$MAMP_MYSQL_PATH:"* ]]; then
    echo "   添加 MAMP MySQL 到 PATH..."
    export PATH="$MAMP_MYSQL_PATH:$PATH"
    echo "   ✅ 已临时添加 MAMP MySQL 到 PATH"
else
    echo "   ✅ PATH 已包含 MAMP MySQL"
fi

# 永久配置提示
echo ""
echo "   💡 建议永久添加到 ~/.bash_profile:"
echo '   export PATH="/Applications/MAMP/bin/php/php8.2.0/bin:$PATH"'
echo '   export PATH="/Applications/MAMP/Library/bin:$PATH"'

# ========== 2. 检查 Redis ==========
echo ""
echo "📌 步骤 2: Redis 配置"

MAMP_REDIS_PATH="/Applications/MAMP/Library/bin/redis-server"
REDIS_CLI_PATH="/Applications/MAMP/Library/bin/redis-cli"

if [ -f "$MAMP_REDIS_PATH" ]; then
    echo "✅ 找到 MAMP Redis: $MAMP_REDIS_PATH"
    
    # 检查是否运行
    if redis-cli ping 2>/dev/null | grep -q "PONG"; then
        echo "✅ Redis 正在运行"
    else
        echo "❌ Redis 未运行，正在启动..."
        $MAMP_REDIS_PATH --daemonize yes
        sleep 2
        
        if redis-cli ping | grep -q "PONG"; then
            echo "✅ Redis 启动成功"
        else
            echo "❌ Redis 启动失败，请手动检查"
        fi
    fi
    
    # 创建 redis-cli 符号链接（如果不存在）
    if ! command -v redis-cli &> /dev/null; then
        echo ""
        echo "   创建 redis-cli 符号链接..."
        sudo ln -sf "$REDIS_CLI_PATH" /usr/local/bin/redis-cli 2>/dev/null
        if command -v redis-cli &> /dev/null; then
            echo "   ✅ 已创建 redis-cli 符号链接"
        else
            echo "   ⚠️  无法创建符号链接（需要 sudo 权限）"
            echo "   使用完整路径：$REDIS_CLI_PATH ping"
        fi
    else
        echo "✅ redis-cli 已可用"
    fi
else
    echo "❌ MAMP Redis 未找到"
    echo "   请确认 MAMP Pro 已安装 Redis 组件"
fi

# ========== 3. 检查 MySQL ==========
echo ""
echo "📌 步骤 3: MySQL 配置"

if [ -f "$MAMP_MYSQL_PATH/mysql" ]; then
    echo "✅ 找到 MAMP MySQL: $MAMP_MYSQL_PATH/mysql"
    
    # 测试连接
    if $MAMP_MYSQL_PATH/mysql -h127.0.0.1 -uyixiao -p402203 -e "SELECT 1" yixiaoai &>/dev/null; then
        echo "✅ MySQL 连接成功"
        
        # 检查数据库和表
        table_count=$($MAMP_MYSQL_PATH/mysql -h127.0.0.1 -uyixiao -p402203 -N \
            -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='yixiaoai' AND table_name='rf_addon_tutor_task'" yixiaoai 2>/dev/null)
        
        if [ "$table_count" = "1" ]; then
            echo "✅ 任务表存在"
            
            # 统计任务数量
            total=$($MAMP_MYSQL_PATH/mysql -h127.0.0.1 -uyixiao -p402203 -N \
                -e "SELECT COUNT(*) FROM yixiaoai.rf_addon_tutor_task" 2>/dev/null)
            pending=$($MAMP_MYSQL_PATH/mysql -h127.0.0.1 -uyixiao -p402203 -N \
                -e "SELECT COUNT(*) FROM yixiaoai.rf_addon_tutor_task WHERE status IN ('pending','processing','submitting')" 2>/dev/null)
            failed=$($MAMP_MYSQL_PATH/mysql -h127.0.0.1 -uyixiao -p402203 -N \
                -e "SELECT COUNT(*) FROM yixiaoai.rf_addon_tutor_task WHERE status='failed'" 2>/dev/null)
            
            echo "   📊 任务统计:"
            echo "      总任务数：$total"
            echo "      处理中：$pending"
            echo "      失败：$failed"
        else
            echo "❌ 任务表不存在，可能需要运行迁移"
        fi
    else
        echo "❌ MySQL 连接失败"
        echo ""
        echo "   可能的原因:"
        echo "   1. MySQL 服务未启动（在 MAMP Pro 中点击 Start Servers）"
        echo "   2. 数据库用户权限问题"
        echo "   3. 密码错误"
        echo ""
        echo "   测试连接:"
        echo "   $MAMP_MYSQL_PATH/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai"
    fi
    
    # 创建 mysql 符号链接
    if ! command -v mysql &> /dev/null; then
        echo ""
        echo "   创建 mysql 符号链接..."
        sudo ln -sf "$MAMP_MYSQL_PATH/mysql" /usr/local/bin/mysql 2>/dev/null
        if command -v mysql &> /dev/null; then
            echo "   ✅ 已创建 mysql 符号链接"
        else
            echo "   ⚠️  无法创建符号链接（需要 sudo 权限）"
            echo "   使用完整路径：$MAMP_MYSQL_PATH/mysql"
        fi
    else
        echo "✅ mysql 命令已可用"
    fi
else
    echo "❌ MAMP MySQL 未找到"
fi

# ========== 4. 检查 Yii 入口文件 ==========
echo ""
echo "📌 步骤 4: Web 目录检查"

WEB_DIR="/Users/liujiaming/Sites/localhost/www/YiXiaoAi/web"

if [ -d "$WEB_DIR" ]; then
    echo "✅ Web 目录存在：$WEB_DIR"
    
    # 检查 yii 文件
    if [ -f "$WEB_DIR/yii" ]; then
        echo "✅ Yii 入口文件存在"
    else
        echo "❌ Yii 入口文件缺失"
        echo ""
        echo "   可能的原因:"
        echo "   1. Yii2 框架未安装"
        echo "   2. 文件被误删"
        echo ""
        echo "   解决方案:"
        echo "   cd $WEB_DIR"
        echo "   composer install"
    fi
    
    # 检查 vendor/autoload.php
    if [ -f "$WEB_DIR/vendor/autoload.php" ]; then
        echo "✅ Composer autoload 存在"
    else
        echo "❌ Composer autoload 缺失"
        echo "   运行：composer install"
    fi
    
    # 检查 uploads 目录
    if [ -d "$WEB_DIR/uploads" ]; then
        echo "✅ uploads 目录存在"
        if [ -w "$WEB_DIR/uploads" ]; then
            echo "✅ uploads 目录可写"
        else
            echo "⚠️  uploads 目录不可写"
            echo "   运行：chmod -R 755 $WEB_DIR/uploads"
        fi
    else
        echo "⚠️  uploads 目录不存在，将自动创建"
        mkdir -p "$WEB_DIR/uploads"
        chmod 755 "$WEB_DIR/uploads"
        echo "✅ uploads 目录已创建"
    fi
else
    echo "❌ Web 目录不存在：$WEB_DIR"
fi

# ========== 5. 百度 API 配置检查 ==========
echo ""
echo "📌 步骤 5: 百度 API 配置"

if [ -f "$MAMP_MYSQL_PATH/mysql" ]; then
    baidu_config=$($MAMP_MYSQL_PATH/mysql -h127.0.0.1 -uyixiao -p402203 -N \
        -e "SELECT COUNT(*) FROM yixiaoai.{{%addon_tutor_config}} WHERE \`key\` IN ('baidu_app_id','baidu_api_key','baidu_secret_key')" 2>/dev/null)
    
    if [ "$baidu_config" = "3" ]; then
        echo "✅ 百度 API 配置完整"
    else
        echo "❌ 百度 API 配置不完整 (找到 $baidu_config/3 项)"
        echo ""
        echo "   请在 MAMP Pro 的 Web 界面中配置百度 API"
    fi
fi

# ========== 总结 ==========
echo ""
echo "=========================================="
echo "✅ MAMP 环境配置完成"
echo "=========================================="

# 检查是否有待处理任务
if [ -f "$MAMP_MYSQL_PATH/mysql" ]; then
    pending=$($MAMP_MYSQL_PATH/mysql -h127.0.0.1 -uyixiao -p402203 -N \
        -e "SELECT COUNT(*) FROM yixiaoai.rf_addon_tutor_task WHERE status IN ('pending','processing','submitting')" 2>/dev/null)
    
    if [ "$pending" -gt 0 ] 2>/dev/null; then
        echo ""
        echo "📌 发现 $pending 个待处理任务"
        echo ""
        echo "启动队列 Worker:"
        echo "  /Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-start-queue.sh"
    else
        echo ""
        echo "✅ 没有待处理任务，系统准备就绪！"
    fi
fi

echo ""
echo "访问诊断页面:"
echo "  http://yixiaoai/diagnose_queue.php"
echo "  http://yixiaoai/check_baidu_api.php"
