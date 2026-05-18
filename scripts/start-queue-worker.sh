#!/bin/bash
# YiXiaoAi 队列 Worker 启动脚本

echo "=========================================="
echo "YiXiaoAi 批改队列 Worker 启动脚本"
echo "=========================================="

# 设置工作目录
WORK_DIR="/Users/liujiaming/Sites/localhost/www/YiXiaoAi/web"

# 检查是否在工作目录
if [ ! -f "$WORK_DIR/yii" ]; then
    echo "错误：找不到 yii 命令，请确认工作目录正确"
    exit 1
fi

echo "工作目录：$WORK_DIR"
echo ""

# 检查 Redis 是否运行
echo "检查 Redis 服务..."
if command -v redis-cli &> /dev/null; then
    if redis-cli ping &> /dev/null; then
        echo "✅ Redis 服务运行正常"
    else
        echo "❌ Redis 服务未运行，请先启动 Redis"
        echo ""
        echo "启动 Redis 方法（macOS）:"
        echo "  brew services start redis"
        echo "  或：redis-server --daemonize yes"
        exit 1
    fi
else
    echo "⚠️  redis-cli 未找到，请确认 Redis 已安装"
    echo "安装 Redis: brew install redis"
fi

echo ""
echo "=========================================="
echo "启动队列 Worker..."
echo "=========================================="
echo ""
echo "按 Ctrl+C 停止 Worker"
echo ""

cd "$WORK_DIR"

# 启动队列 worker
php yii tutor-pro/process --watch
