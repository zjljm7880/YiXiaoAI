# YiXiaoAi MAMP 环境修复指南

## 🔍 当前发现的问题

根据系统检查，发现以下问题需要解决：

### ❌ 问题 1: MySQL 连接失败
```
❌ MySQL 连接失败 (MAMP)
可能的原因:
1. MySQL 服务未启动（在 MAMP Pro 中点击 Start Servers）
2. 数据库用户权限问题
3. 密码错误
```

### ❌ 问题 2: Yii 入口文件缺失
```
❌ Yii 入口文件缺失
❌ Composer autoload 缺失
可能的原因:
1. Yii2 框架未安装
2. 文件被误删
```

### ❌ 问题 3: 百度 API 配置不完整
```
❌ 百度 API 配置不完整 (找到 /3 项)
请在 MAMP Pro 的 Web 界面中配置百度 API
```

---

## ✅ 解决方案

### 方案一：启动 MAMP Pro 服务（解决 MySQL 问题）⭐⭐⭐⭐⭐

#### 步骤 1: 打开 MAMP Pro
```bash
# macOS 打开 MAMP Pro
open -a "MAMP PRO"
```

#### 步骤 2: 启动 Apache 和 MySQL
1. 在 MAMP Pro 主界面，点击 **"Start Servers"** 按钮
2. 等待 Apache（绿色）和 MySQL（绿色）都显示为运行状态

#### 步骤 3: 验证连接
```bash
# 测试 MySQL 连接
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai

# 应该看到 MySQL 命令行提示符
mysql> 
```

#### 步骤 4: 检查数据库和表
```bash
# 进入 MySQL
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203

# 在 MySQL 中执行:
USE yixiaoai;
SHOW TABLES LIKE 'rf_addon_tutor_task';

# 如果表不存在，需要运行迁移
# 参考下面的"方案二：重新安装 Yii2 框架"
```

---

### 方案二：重新安装 Yii2 框架（解决文件缺失问题）⭐⭐⭐⭐

#### 步骤 1: 进入 Web 目录
```bash
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web
```

#### 步骤 2: 安装 Composer 依赖
```bash
# 使用 MAMP PHP 运行 Composer
/Applications/MAMP/bin/php/php8.2.0/bin/composer install

# 如果 composer 未安装，先安装:
# /Applications/MAMP/bin/php/php8.2.0/bin/composer self-update
```

#### 步骤 3: 验证安装
```bash
# 检查 yii 文件是否存在
ls -la /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web/yii

# 检查 autoload.php
ls -la /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web/vendor/autoload.php
```

#### 步骤 4: 运行数据库迁移（如果需要）
```bash
# 进入 web 目录
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

# 运行迁移
/Applications/MAMP/bin/php/php8.2.0/bin/php yii migrate

# 或只运行 TutorPro 的迁移
/Applications/MAMP/bin/php/php8.2.0/bin/php yii migrate --migrationPath=@addons/TutorPro/migrations
```

---

### 方案三：配置百度 API（解决 API 配置问题）⭐⭐⭐

#### 方法 A: 通过 Web 界面配置（推荐）

1. **打开 MAMP Pro 的 Web 界面**
   ```bash
   open http://yixiaoai
   # 或 http://localhost
   ```

2. **登录后台**
   - 使用管理员账号登录
   - 进入"教师辅助系统"设置页面

3. **配置百度 API**
   - 找到"百度 API 配置"部分
   - 输入以下信息：
     - **App ID**: `7649374`（从 config.php 中获取）
     - **API Key**: `f8QLVzfvDK5qQKM4cFr29r1R`
     - **Secret Key**: `EyPTHODndeizyolbyxzdh2xpzZHfRPSi`
   - 保存配置

#### 方法 B: 直接通过 SQL 配置（如果 Web 界面无法访问）

```bash
# 使用 MAMP MySQL
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai

# 在 MySQL 中执行:
INSERT INTO {{%addon_tutor_config}} (`key`, value) VALUES
('baidu_app_id', '7649374'),
('baidu_api_key', 'f8QLVzfvDK5qQKM4cFr29r1R'),
('baidu_secret_key', 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi')
ON DUPLICATE KEY UPDATE value=VALUES(value);

# 验证配置
SELECT * FROM {{%addon_tutor_config}} WHERE `key` LIKE 'baidu_%';
```

---

## 🚀 完整修复流程（推荐顺序）

### 第 1 步：启动 MAMP Pro 服务
```bash
# 打开 MAMP Pro
open -a "MAMP PRO"

# 点击 Start Servers
# 等待 Apache 和 MySQL 都变绿
```

### 第 2 步：安装 Composer 依赖
```bash
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

# 使用 MAMP PHP
/Applications/MAMP/bin/php/php8.2.0/bin/composer install

# 或使用系统 composer（如果已配置 PATH）
composer install
```

### 第 3 步：运行数据库迁移
```bash
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

/Applications/MAMP/bin/php/php8.2.0/bin/php yii migrate
```

### 第 4 步：配置百度 API
- 通过 Web 界面或 SQL 配置（见方案三）

### 第 5 步：启动队列 Worker
```bash
# 使用 MAMP 专用脚本
/Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-start-queue.sh
```

---

## 📊 验证修复效果

### 1. 检查系统状态
```bash
/Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-check-system-status.sh
```

应该看到：
- ✅ PHP 环境正常
- ✅ Redis 服务运行中
- ✅ MySQL 连接成功
- ✅ 百度 API 配置完整
- ✅ Yii 入口文件存在

### 2. 访问诊断页面
```
http://yixiaoai/diagnose_queue.php
http://yixiaoai/check_baidu_api.php
```

### 3. 测试上传功能
1. 登录系统
2. 上传一张作业图片
3. 观察任务状态变化：pending → processing → completed

---

## 🔧 常见问题

### Q1: MAMP Pro 无法打开
**A**: 
```bash
# 检查 MAMP Pro 是否已安装
ls -la /Applications/"MAMP PRO"

# 如果未安装，从官网下载:
# https://www.mamp.info/en/mamp-pro/
```

### Q2: Composer 命令未找到
**A**: 
```bash
# 使用 MAMP PHP 运行 Composer
/Applications/MAMP/bin/php/php8.2.0/bin/composer install

# 或安装 Composer:
curl -sS https://getcomposer.org/installer | php
mv composer.phar /usr/local/bin/composer
```

### Q3: 数据库迁移失败
**A**: 
```bash
# 检查数据库连接
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai

# 如果数据库不存在，创建:
CREATE DATABASE yixiaoai CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

# 然后运行迁移
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web
/Applications/MAMP/bin/php/php8.2.0/bin/php yii migrate
```

### Q4: 百度 API 配置后仍然提示不完整
**A**: 
```bash
# 检查表结构
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai

USE yixiaoai;
DESC {{%addon_tutor_config}};

# 检查数据是否正确插入
SELECT * FROM {{%addon_tutor_config}} WHERE `key` LIKE 'baidu_%';

# 如果表不存在，需要运行迁移创建
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web
/Applications/MAMP/bin/php/php8.2.0/bin/php yii migrate --migrationPath=@addons/TutorPro/migrations
```

---

## 📞 需要帮助？

如果以上方案都无法解决问题，请提供：

1. **MAMP Pro 状态**:
   ```bash
   # 检查 MAMP Pro 是否运行
   ps aux | grep -i "mamp"
   ```

2. **MySQL 连接测试**:
   ```bash
   /Applications/MAMP/Library/bin/mysql -h127.0.0.1 -uyixiao -p402203 yixiaoai
   ```

3. **Composer 安装日志**:
   ```bash
   cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web
   /Applications/MAMP/bin/php/php8.2.0/bin/composer install --verbose
   ```

4. **系统状态检查**:
   ```bash
   /Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-check-system-status.sh
   ```

---

**最后更新**: 2026-05-03
**环境**: MAMP Pro
