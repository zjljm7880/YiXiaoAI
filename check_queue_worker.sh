#!/bin/bash
# 检查队列 Worker 状态

PID_FILE="/Users/liujiaming/Sites/localhost/www/YiXiaoAi/runtime/logs/queue_worker.pid"
LOG_FILE="/Users/liujiaming/Sites/localhost/www/YiXiaoAi/runtime/logs/queue_worker.log"

echo "=== 队列 Worker 状态 ==="

# 检查进程
if [ -f "$PID_FILE" ]; then
    PID=$(cat "$PID_FILE")
    if ps -p $PID > /dev/null 2>&1; then
        echo "✅ Worker 运行中 (PID: $PID)"
    else
        echo "❌ Worker 未运行 (PID 文件存在但进程不存在)"
    fi
else
    echo "❌ Worker 未运行 (无 PID 文件)"
fi

# 检查 Redis 队列
echo ""
echo "=== Redis 队列状态 ==="
redis-cli llen yii2_queue 2>/dev/null || echo "Redis 未运行或队列不存在"

# 检查最近日志
if [ -f "$LOG_FILE" ]; then
    echo ""
    echo "=== 最近日志 (最后 5 行) ==="
    tail -5 "$LOG_FILE"
else
    echo ""
    echo "日志文件不存在"
fi
