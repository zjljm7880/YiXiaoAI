# YiXiaoAi MAMP Pro 环境操作指南

## 📋 目录

1. [MAMP PHP 位置](#1-mamp-php-位置)
2. [快速启动队列 Worker](#2-快速启动队列-worker)
3. [系统状态检查](#3-系统状态检查)
4. [常见问题解决](#4-常见问题解决)

---

## 1. MAMP PHP 位置

### 已检测到的 PHP 版本

你的 MAMP Pro 安装了以下 PHP 版本：

| 版本 | 路径 |
|------|------|
| **PHP 8.2.0** (推荐) | `/Applications/MAMP/bin/php/php8.2.0/bin/php` |
| PHP 8.1.13 | `/Applications/MAMP/bin/php/php8.1.13/bin/php` |
| PHP 7.4.33 | `/Applications/MAMP/bin/php/php7.4.33/bin/php` |
| PHP 7.3.33 | `/Applications/MAMP/bin/php/php7.3.33/bin/php` |
| PHP 5.6.40 | `/Applications/MAMP/bin/php/php5.6.40/bin/php` |
| PHP 5.4.45 | `/Applications/MAMP/bin/php/php5.4.45/bin/php` |

### 使用 MAMP PHP 的方法

#### 方法 1: 临时设置 PATH
```bash
export PATH="/Applications/MAMP/bin/php/php8.2.0/bin:$PATH"

# 验证
php -v
```

#### 方法 2: 使用完整路径
```bash
# PHP
/Applications/MAMP/bin/php/php8.2.0/bin/php -v

# Composer
/Applications/MAMP/bin/php/php8.2.0/bin/composer

# MySQL
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai

# Redis
/Applications/MAMP/Library/bin/redis-cli ping
```

#### 方法 3: 永久设置（推荐）
在 `~/.bash_profile` 或 `~/.zshrc` 中添加：
```bash
# MAMP PHP
export PATH="/Applications/MAMP/bin/php/php8.2.0/bin:$PATH"

# MAMP MySQL
export PATH="/Applications/MAMP/Library/bin:$PATH"

# 重新加载配置
source ~/.bash_profile  # 或 source ~/.zshrc
```

---

## 2. 快速启动队列 Worker（MAMP 专用）

### ⭐ 推荐方式：使用 MAMP 启动脚本

```bash
# 赋予执行权限
chmod +x /Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-start-queue.sh

# 运行启动脚本
/Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-start-queue.sh
```

这个脚本会自动：
1. 使用 MAMP PHP (php8.2.0)
2. 检查并启动 MAMP Redis（如果可用）
3. 启动队列 Worker

### 手动启动方式

```bash
# 进入 web 目录
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

# 使用 MAMP PHP 启动队列 Worker
/Applications/MAMP/bin/php/php8.2.0/bin/php yii tutor-pro/process --watch
```

### 后台运行（使用 nohup）

```bash
# 进入 web 目录
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

# 后台运行
nohup /Applications/MAMP/bin/php/php8.2.0/bin/php yii tutor-pro/process --watch > queue.log 2>&1 &

# 查看日志
tail -f queue.log
```

### 使用 MAMP Pro 界面启动

1. 打开 **MAMP Pro**
2. 确保 Apache 已启动（Start Servers）
3. 打开新终端，使用 MAMP PHP 运行队列 Worker

---

## 3. 系统状态检查（MAMP）

### 运行 MAMP 专用检查脚本

```bash
# 赋予执行权限
chmod +x /Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-check-system-status.sh

# 运行检查
/Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-check-system-status.sh
```

### 手动检查各组件状态

#### PHP 版本检查
```bash
/Applications/MAMP/bin/php/php8.2.0/bin/php -v

# 检查扩展
/Applications/MAMP/bin/php/php8.2.0/bin/php -m | grep -E "pdo|curl|mbstring"
```

#### Redis 状态检查
```bash
# 检查 Redis 是否运行
redis-cli ping

# 启动 Redis（MAMP）
/Applications/MAMP/Library/bin/redis-server --daemonize yes

# 验证
redis-cli ping
```

#### MySQL 连接检查
```bash
# MAMP MySQL 连接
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

## 4. 常见问题解决

### Q1: PHP 命令未找到

**症状**: `command not found: php`

**解决**:
```bash
# 临时设置 PATH
export PATH="/Applications/MAMP/bin/php/php8.2.0/bin:$PATH"

# 永久设置（添加到 ~/.bash_profile 或 ~/.zshrc）
echo 'export PATH="/Applications/MAMP/bin/php/php8.2.0/bin:$PATH"' >> ~/.bash_profile
source ~/.bash_profile
```

### Q2: Redis 未运行

**症状**: 队列 Worker 启动失败，提示 Redis 连接错误

**解决**:
```bash
# 检查 MAMP Redis 是否存在
ls -la /Applications/MAMP/Library/bin/redis-server

# 启动 MAMP Redis
/Applications/MAMP/Library/bin/redis-server --daemonize yes

# 验证
redis-cli ping
```

### Q3: MySQL 连接失败

**症状**: `Access denied for user 'yixiao'@'localhost'`

**解决**:
```bash
# 使用 MAMP MySQL 连接测试
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai

# 如果密码错误，重置密码
/Applications/MAMP/Library/bin/mysql -u root -p
# 在 MySQL 中执行:
USE mysql;
UPDATE user SET Password=PASSWORD('402203') WHERE User='yixiao';
FLUSH PRIVILEGES;
```

### Q4: 队列 Worker 启动失败

**症状**: `yii` 命令未找到或错误

**解决**:
```bash
# 确保在 web 目录下运行
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

# 使用完整路径
/Applications/MAMP/bin/php/php8.2.0/bin/php yii tutor-pro/process --watch

# 检查 Yii 文件是否存在
ls -la /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web/yii
```

### Q5: MAMP Pro 未启动 Apache

**症状**: Web 页面无法访问，但队列 Worker 可以运行

**解决**:
1. 打开 MAMP Pro
2. 点击 "Start Servers"
3. 等待 Apache 和 MySQL 启动完成

---

## 📊 MAMP Pro 配置建议

### 1. 设置默认 PHP 版本

在 MAMP Pro 中：
1. 打开 **Preferences** → **PHP**
2. 选择 **PHP 8.2.0**（推荐）或你需要的版本
3. 点击 **Apply Changes**

### 2. 配置虚拟主机

确保你的项目域名 `yixiaoai` 已正确配置：
1. 打开 **Preferences** → **Domains**
2. 添加 `yixiaoai` 指向 `/Users/liujiaming/Sites/localhost/www/YiXiaoAi/web`

### 3. 配置数据库用户

确保 `yixiao` 用户有正确的权限：
```sql
-- 使用 MAMP MySQL 连接
/Applications/MAMP/Library/bin/mysql -u root -p

-- 检查用户权限
SELECT User, Host FROM mysql.user;

-- 授予权限（如果需要）
GRANT ALL PRIVILEGES ON yixiaoai.* TO 'yixiao'@'localhost';
FLUSH PRIVILEGES;
```

---

## 🚀 快速操作命令

### 启动所有服务
```bash
# MAMP Pro 界面启动（推荐）
# 打开 MAMP Pro → Start Servers

# 或命令行启动 Redis
/Applications/MAMP/Library/bin/redis-server --daemonize yes

# 启动队列 Worker
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web
/Applications/MAMP/bin/php/php8.2.0/bin/php yii tutor-pro/process --watch
```

### 检查服务状态
```bash
# PHP
/Applications/MAMP/bin/php/php8.2.0/bin/php -v

# Redis
redis-cli ping

# MySQL
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 -e "SELECT 1" yixiaoai

# 队列 Worker
ps aux | grep "tutor-pro/process"
```

### 查看日志
```bash
# Yii2 应用日志
tail -f /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web/runtime/logs/app.log

# 队列 Worker 日志
tail -f /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web/queue.log
```

---

## 📞 需要帮助？

如果问题仍未解决，请提供：

1. **MAMP PHP 版本**:
   ```bash
   /Applications/MAMP/bin/php/php8.2.0/bin/php -v
   ```

2. **系统状态检查**:
   ```bash
   /Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-check-system-status.sh
   ```

3. **错误日志**:
   ```bash
   tail -100 /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web/runtime/logs/app.log
   ```

---

**最后更新**: 2026-05-03
**环境**: MAMP Pro
