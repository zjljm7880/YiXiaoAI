#!/bin/bash
# 快速启动队列 Worker

echo "=========================================="
echo "🚀 YiXiaoAi 队列 Worker 快速启动"
echo "=========================================="

# 检查 Redis
echo ""
echo "📌 步骤 1: 检查 Redis"

if command -v redis-cli &> /dev/null; then
    if redis-cli ping 2>/dev/null | grep -q "PONG"; then
        echo "✅ Redis 运行正常"
    else
        echo "❌ Redis 未运行，正在启动..."
        redis-server --daemonize yes
        sleep 2
        
        if redis-cli ping | grep -q "PONG"; then
            echo "✅ Redis 启动成功"
        else
            echo "❌ Redis 启动失败，请手动启动：redis-server --daemonize yes"
            exit 1
        fi
    fi
else
    echo "⚠️  redis-cli 未找到"
    echo "   安装：brew install redis"
    echo "   启动：redis-server --daemonize yes"
fi

# 检查 PHP
echo ""
echo "📌 步骤 2: 检查 PHP"

if command -v php &> /dev/null; then
    echo "✅ PHP 已安装：$(php -v | head -1)"
else
    echo "❌ PHP 未安装"
    exit 1
fi

# 启动队列 Worker
echo ""
echo "📌 步骤 3: 启动队列 Worker"
echo "=========================================="

cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web || {
    echo "❌ 无法进入 web 目录"
    exit 1
}

echo ""
echo "✅ 队列 Worker 已启动！"
echo "   工作目录：$(pwd)"
echo ""
echo "📊 实时日志:"
echo "------------------------------------------"

# 启动队列 worker，显示输出
php yii tutor-pro/process --watch
