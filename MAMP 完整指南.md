# YiXiaoAi 系统 - MAMP Pro 环境完整指南

## 📋 目录

1. [快速开始](#1-快速开始)
2. [MAMP PHP 位置](#2-mamp-php-位置)
3. [环境配置](#3-环境配置)
4. [启动队列 Worker](#4-启动队列-worker)
5. [系统检查](#5-系统检查)
6. [问题修复](#6-问题修复)

---

## 1. 快速开始

### 🚀 一键启动（推荐）

```bash
# 1. 打开 MAMP Pro 并启动服务
open -a "MAMP PRO"
# 点击 Start Servers

# 2. 安装依赖（如果未安装）
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web
/Applications/MAMP/bin/php/php8.2.0/bin/composer install

# 3. 运行数据库迁移
/Applications/MAMP/bin/php/php8.2.0/bin/php yii migrate

# 4. 启动队列 Worker
/Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-start-queue.sh
```

### 📊 验证状态

```bash
# 运行系统检查
/Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-check-system-status.sh

# 访问诊断页面
open http://yixiaoai/diagnose_queue.php
```

---

## 2. MAMP PHP 位置

### 已安装的 PHP 版本

| 版本 | 路径 |
|------|------|
| **PHP 8.2.0** (推荐) | `/Applications/MAMP/bin/php/php8.2.0/bin/php` |
| PHP 8.1.13 | `/Applications/MAMP/bin/php/php8.1.13/bin/php` |
| PHP 7.4.33 | `/Applications/MAMP/bin/php/php7.4.33/bin/php` |

### 常用命令

```bash
# PHP
/Applications/MAMP/bin/php/php8.2.0/bin/php -v

# Composer
/Applications/MAMP/bin/php/php8.2.0/bin/composer -v

# MySQL
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203

# Redis
/Applications/MAMP/Library/bin/redis-cli ping

# 队列 Worker
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web
/Applications/MAMP/bin/php/php8.2.0/bin/php yii tutor-pro/process --watch
```

### 永久配置 PATH（可选）

在 `~/.bash_profile` 或 `~/.zshrc` 中添加：
```bash
# MAMP PHP
export PATH="/Applications/MAMP/bin/php/php8.2.0/bin:$PATH"

# MAMP MySQL
export PATH="/Applications/MAMP/Library/bin:$PATH"

# 重新加载配置
source ~/.bash_profile
```

---

## 3. 环境配置

### 📌 步骤 1: 启动 MAMP Pro 服务

```bash
# 打开 MAMP Pro
open -a "MAMP PRO"

# 点击 Start Servers
# 等待 Apache（绿色）和 MySQL（绿色）都显示为运行状态
```

### 📌 步骤 2: 安装 Composer 依赖

```bash
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

# 使用 MAMP PHP
/Applications/MAMP/bin/php/php8.2.0/bin/composer install

# 或使用系统 composer（如果已配置 PATH）
composer install
```

### 📌 步骤 3: 运行数据库迁移

```bash
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

# 运行所有迁移
/Applications/MAMP/bin/php/php8.2.0/bin/php yii migrate

# 或只运行 TutorPro 的迁移
/Applications/MAMP/bin/php/php8.2.0/bin/php yii migrate --migrationPath=@addons/TutorPro/migrations
```

### 📌 步骤 4: 配置百度 API

**方法 A: Web 界面（推荐）**
1. 访问 http://yixiaoai
2. 登录后台
3. 进入"教师辅助系统"设置
4. 配置百度 API:
   - App ID: `7649374`
   - API Key: `f8QLVzfvDK5qQKM4cFr29r1R`
   - Secret Key: `EyPTHODndeizyolbyxzdh2xpzZHfRPSi`

**方法 B: SQL 配置**
```bash
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai

USE yixiaoai;
INSERT INTO {{%addon_tutor_config}} (`key`, value) VALUES
('baidu_app_id', '7649374'),
('baidu_api_key', 'f8QLVzfvDK5qQKM4cFr29r1R'),
('baidu_secret_key', 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi')
ON DUPLICATE KEY UPDATE value=VALUES(value);
```

---

## 4. 启动队列 Worker

### ⭐ 推荐方式：使用 MAMP 专用脚本

```bash
# 赋予执行权限（如果未设置）
chmod +x /Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-start-queue.sh

# 运行启动脚本
/Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-start-queue.sh
```

### 手动启动方式

```bash
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

# 使用 MAMP PHP
/Applications/MAMP/bin/php/php8.2.0/bin/php yii tutor-pro/process --watch
```

### 后台运行（使用 nohup）

```bash
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

nohup /Applications/MAMP/bin/php/php8.2.0/bin/php yii tutor-pro/process --watch > queue.log 2>&1 &

# 查看日志
tail -f queue.log
```

### 使用 Supervisor（生产环境）

创建 `/etc/supervisor/conf.d/yixiaoai-queue.conf`:
```ini
[program:yixiaoai-queue]
command=/Applications/MAMP/bin/php/php8.2.0/bin/php /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web yii tutor-pro/process --watch
directory=/Users/liujiaming/Sites/localhost/www/YiXiaoAi/web
autostart=true
autorestart=true
stderr_logfile=/var/log/yixiaoai/queue.err.log
stdout_logfile=/var/log/yixiaoai/queue.out.log
```

启动：
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start yixiaoai-queue
```

---

## 5. 系统检查

### 📊 运行 MAMP 专用检查脚本

```bash
/Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-check-system-status.sh
```

### 手动检查各组件

#### PHP 版本
```bash
/Applications/MAMP/bin/php/php8.2.0/bin/php -v

# 检查扩展
/Applications/MAMP/bin/php/php8.2.0/bin/php -m | grep -E "pdo|curl|mbstring"
```

#### Redis 状态
```bash
# 检查是否运行
redis-cli ping

# 启动 MAMP Redis（如果未运行）
/Applications/MAMP/Library/bin/redis-server --daemonize yes
```

#### MySQL 连接
```bash
# 测试连接
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai

# 查看任务统计
SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status IN ('pending','processing','submitting') THEN 1 ELSE 0 END) as processing,
    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
FROM rf_addon_tutor_task;
```

#### 百度 API 检查

访问诊断页面：
- http://yixiaoai/diagnose_queue.php
- http://yixiaoai/check_baidu_api.php

---

## 6. 问题修复

### ❌ 问题 1: MySQL 连接失败

**症状**: `Access denied for user 'yixiao'@'localhost'`

**解决**:
```bash
# 1. 确保 MAMP Pro MySQL 已启动
open -a "MAMP PRO"
# 点击 Start Servers

# 2. 测试连接
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai

# 3. 如果密码错误，重置
/Applications/MAMP/Library/bin/mysql -u root -p
# 在 MySQL 中:
USE mysql;
UPDATE user SET Password=PASSWORD('402203') WHERE User='yixiao';
FLUSH PRIVILEGES;
```

### ❌ 问题 2: Yii 入口文件缺失

**症状**: `yii` 命令未找到

**解决**:
```bash
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

# 重新安装 Composer 依赖
/Applications/MAMP/bin/php/php8.2.0/bin/composer install

# 验证文件
ls -la yii
```

### ❌ 问题 3: Redis 未运行

**症状**: 队列 Worker 启动失败，提示 Redis 连接错误

**解决**:
```bash
# 使用 MAMP Redis 启动
/Applications/MAMP/Library/bin/redis-server --daemonize yes

# 验证
redis-cli ping
```

### ❌ 问题 4: 百度 API 配置不完整

**症状**: check_baidu_api.php 显示配置缺失

**解决**:
```bash
# 方法 A: Web 界面配置（推荐）
open http://yixiaoai
# 登录后台 → 教师辅助系统设置 → 配置百度 API

# 方法 B: SQL 配置
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai

USE yixiaoai;
INSERT INTO {{%addon_tutor_config}} (`key`, value) VALUES
('baidu_app_id', '7649374'),
('baidu_api_key', 'f8QLVzfvDK5qQKM4cFr29r1R'),
('baidu_secret_key', 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi')
ON DUPLICATE KEY UPDATE value=VALUES(value);
```

### ❌ 问题 5: 任务卡在"处理中"

**症状**: 上传后任务一直显示 processing

**解决**:
```bash
# 1. 确保队列 Worker 正在运行
ps aux | grep "tutor-pro/process"

# 2. 如果没有运行，启动
/Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-start-queue.sh

# 3. 或重置任务状态
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai

USE yixiaoai;
UPDATE rf_addon_tutor_task 
SET status='pending', result_status='pending'
WHERE task_id='task_xxx';
```

---

## 📚 相关文档

| 文件 | 用途 |
|------|------|
| [MAMP 操作指南.md](./MAMP 操作指南.md) | MAMP 环境详细操作说明 |
| [MAMP 环境修复指南.md](./MAMP 环境修复指南.md) | 常见问题解决方案 |
| [操作指南.md](./操作指南.md) | 通用系统操作和维护指南 |
| [队列问题解决方案.md](./队列问题解决方案.md) | 队列相关问题详细分析 |
| [诊断总结.md](./诊断总结.md) | 本次诊断的完整总结 |

---

## 📞 需要帮助？

如果问题仍未解决，请提供：

1. **系统状态检查**:
   ```bash
   /Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-check-system-status.sh
   ```

2. **MAMP Pro 状态**:
   ```bash
   ps aux | grep -i "mamp"
   ```

3. **错误日志**:
   ```bash
   tail -100 /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web/runtime/logs/app.log
   ```

4. **诊断页面截图**:
   - http://yixiaoai/diagnose_queue.php
   - http://yixiaoai/check_baidu_api.php

---

**最后更新**: 2026-05-03
**环境**: MAMP Pro
**PHP 版本**: 8.2.0
