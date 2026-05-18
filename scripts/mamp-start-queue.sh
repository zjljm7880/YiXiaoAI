#!/bin/bash
# MAMP Pro 环境下的队列 Worker 启动脚本

echo "=========================================="
echo "🚀 YiXiaoAi MAMP 队列 Worker 启动"
echo "=========================================="

# ========== MAMP PHP 配置 ==========
MAMP_PHP_VERSION="php7.4.33"  # 根据你的实际版本修改
MAMP_PHP_PATH="/Applications/MAMP/bin/php/${MAMP_PHP_VERSION}/bin/php"

# 检查 PHP 是否存在
if [ ! -f "$MAMP_PHP_PATH" ]; then
    echo "❌ 找不到 MAMP PHP: $MAMP_PHP_PATH"
    echo ""
    echo "可用的 PHP 版本:"
    ls -1 /Applications/MAMP/bin/php/ | grep "^php"
    echo ""
    echo "请编辑脚本，修改 MAMP_PHP_VERSION 变量"
    exit 1
fi

echo "使用 MAMP PHP: $MAMP_PHP_PATH"
echo ""

# ========== 检查 Redis ==========
echo "📌 步骤 1: 检查 Redis"

# MAMP 的 Redis 路径
MAMP_REDIS_PATH="/Applications/MAMP/Library/bin/redis-server"

if [ -f "$MAMP_REDIS_PATH" ]; then
    # 检查 Redis 是否运行
    if redis-cli ping 2>/dev/null | grep -q "PONG"; then
        echo "✅ Redis 运行正常"
    else
        echo "❌ Redis 未运行，正在启动..."
        
        # 使用 MAMP 的 Redis 启动
        $MAMP_REDIS_PATH --daemonize yes
        sleep 2
        
        if redis-cli ping | grep -q "PONG"; then
            echo "✅ Redis 启动成功"
        else
            echo "❌ Redis 启动失败，请手动检查"
            exit 1
        fi
    fi
else
    echo "⚠️  MAMP Redis 未找到"
    echo "   请确认 Redis 已安装并运行"
    echo "   启动：redis-server --daemonize yes"
fi

# ========== 检查 Web 目录 ==========
echo ""
echo "📌 步骤 2: 检查 Web 目录"

WEB_DIR="/Users/liujiaming/Sites/localhost/www/YiXiaoAi/web"

if [ ! -d "$WEB_DIR" ]; then
    echo "❌ Web 目录不存在：$WEB_DIR"
    exit 1
fi

echo "✅ Web 目录：$WEB_DIR"

# ========== 启动队列 Worker ==========
echo ""
echo "📌 步骤 3: 启动队列 Worker"
echo "=========================================="

cd "$WEB_DIR" || { echo "❌ 无法进入 Web 目录"; exit 1; }

echo ""
echo "✅ 队列 Worker 已启动！"
echo "   PHP: $MAMP_PHP_PATH"
echo ""
echo "📊 实时日志:"
echo "------------------------------------------"

# 使用 MAMP PHP 启动队列 worker
$MAMP_PHP_PATH yii tutor-pro/process --watch
