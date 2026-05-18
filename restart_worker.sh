#!/bin/bash
# 这是一个自动守护脚本，用于确保持续运行队列 Worker
# 如果 worker 崩溃，它会自动在 5 秒后重启

while true; do
    cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi
    /Applications/MAMP/bin/php/php7.4.33/bin/php yii queue/run
    echo "Worker stopped at $(date). Restarting in 5 seconds..."
    sleep 5
done
