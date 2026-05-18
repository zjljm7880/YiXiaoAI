#!/bin/bash
# YiXiaoAi 队列 Worker 守护进程
# 自动启动并监控 yii queue/run 进程

WORKER_CMD="php yii queue/listen"
LOG_FILE="/Users/liujiaming/Sites/localhost/www/YiXiaoAi/runtime/logs/queue_worker.log"
PID_FILE="/Users/liujiaming/Sites/localhost/www/YiXiaoAi/runtime/logs/queue_worker.pid"
PROJECT_DIR="/Users/liujiaming/Sites/localhost/www/YiXiaoAi"

# 创建日志目录
mkdir -p "$PROJECT_DIR/runtime/logs"

# 检查是否已运行
if [ -f "$PID_FILE" ]; then
    PID=$(cat "$PID_FILE")
    if ps -p $PID > /dev/null 2>&1; then
        echo "❌ Worker 已在运行 (PID: $PID)"
        exit 1
    else
        echo "⚠️  旧 PID 文件存在但进程不存在，清理中..."
        rm -f "$PID_FILE"
    fi
fi

# 启动 worker
cd "$PROJECT_DIR"
nohup php yii queue/run >> "$LOG_FILE" 2>&1 &
NEW_PID=$!

# 保存 PID
echo $NEW_PID > "$PID_FILE"

echo "✅ Worker 已启动 (PID: $NEW_PID)"
echo "📋 日志: $LOG_FILE"
echo "📋 停止: kill $(cat $PID_FILE) 或 bash stop_queue_worker.sh"
