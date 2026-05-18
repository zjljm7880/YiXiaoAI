#!/bin/bash
# MAMP Pro 环境下的队列 Worker 启动脚本（后台运行）

echo "=========================================="
echo "🚀 YiXiaoAi MAMP Pro 队列 Worker 启动"
echo "=========================================="

# ========== MAMP PHP 配置 ==========
MAMP_PHP_VERSION="php7.4.33"
MAMP_PHP_PATH="/Applications/MAMP/bin/php/${MAMP_PHP_VERSION}/bin/php"

if [ ! -f "$MAMP_PHP_PATH" ]; then
    echo "❌ 找不到 MAMP PHP: $MAMP_PHP_PATH"
    exit 1
fi

echo "使用 MAMP PHP: $MAMP_PHP_PATH"
echo ""

# ========== 检查 Redis ==========
echo "📌 步骤 1: 检查 Redis"

if command -v redis-cli &> /dev/null; then
    if redis-cli ping 2>/dev/null | grep -q "PONG"; then
        echo "✅ Redis 运行正常"
    else
        echo "❌ Redis 未运行，正在启动..."
        
        MAMP_REDIS_PATH="/Applications/MAMP/Library/bin/redis-server"
        if [ -f "$MAMP_REDIS_PATH" ]; then
            $MAMP_REDIS_PATH --daemonize yes
        else
            redis-server --daemonize yes
        fi
        
        sleep 2
        
        if redis-cli ping | grep -q "PONG"; then
            echo "✅ Redis 启动成功"
        else
            echo "❌ Redis 启动失败，请手动检查"
            exit 1
        fi
    fi
else
    echo "⚠️  redis-cli 未找到"
fi

# ========== 检查项目目录 ==========
echo ""
echo "📌 步骤 2: 检查项目目录"

PROJECT_DIR="/Users/liujiaming/Sites/localhost/www/YiXiaoAi"
WEB_DIR="$PROJECT_DIR/web"

if [ ! -f "$PROJECT_DIR/yii" ]; then
    echo "❌ Yii 入口文件缺失：$PROJECT_DIR/yii"
    exit 1
fi

echo "✅ Yii 入口文件：$PROJECT_DIR/yii"
echo "✅ Web 目录：$WEB_DIR"

if [ ! -f "$PROJECT_DIR/vendor/autoload.php" ]; then
    echo "❌ Composer autoload 缺失，请先运行:"
    echo "  cd $PROJECT_DIR"
    echo "  /Applications/MAMP/bin/php/php7.4.33/bin/composer install"
    exit 1
fi

echo "✅ Composer autoload 存在"

# ========== 启动队列 Worker（后台运行）==========
echo ""
echo "📌 步骤 3: 启动队列 Worker（后台运行）"
echo "=========================================="

cd "$PROJECT_DIR" || { echo "❌ 无法进入项目目录"; exit 1; }

# 后台运行队列 worker
nohup $MAMP_PHP_PATH yii tutor-pro/process > queue.log 2>&1 &
QUEUE_PID=$!

echo ""
echo "✅ 队列 Worker 已启动！"
echo "   PID: $QUEUE_PID"
echo "   PHP: $MAMP_PHP_PATH"
echo ""
echo "📊 查看日志:"
echo "   tail -f $PROJECT_DIR/queue.log"
echo ""
echo "📊 查看进程:"
echo "   ps aux | grep tutor-pro/process"
echo ""
echo "📊 停止 Worker:"
echo "   kill $QUEUE_PID"
