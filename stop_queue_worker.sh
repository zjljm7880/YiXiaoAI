#!/bin/bash
# 停止队列 Worker

PID_FILE="/Users/liujiaming/Sites/localhost/www/YiXiaoAi/runtime/logs/queue_worker.pid"
LOG_FILE="/Users/liujiaming/Sites/localhost/www/YiXiaoAi/runtime/logs/queue_worker.log"

if [ -f "$PID_FILE" ]; then
    PID=$(cat "$PID_FILE")
    if ps -p $PID > /dev/null 2>&1; then
        kill $PID
        echo "✅ Worker 已停止 (PID: $PID)"
        rm -f "$PID_FILE"
    else
        echo "⚠️  进程不存在 (PID: $PID)"
        rm -f "$PID_FILE"
    fi
else
    echo "❌ 未找到 PID 文件"
fi
