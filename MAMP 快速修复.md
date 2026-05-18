# YiXiaoAi MAMP Pro 快速修复指南

## 📊 当前系统状态

✅ **正常组件:**
- PHP 7.4.33 (MAMP) - 运行正常
- Redis - 运行中  
- MySQL (127.0.0.1:8889) - 连接成功
- 任务表存在 - 109 个总任务

⚠️ **需要修复的问题:**
- ❌ Yii2 框架未安装（109 个任务无法处理）
- ⚠️ 2 个待处理任务（需要启动队列 Worker）
- ❌ 37 个失败任务（需要配置百度 API）

---

## 🚀 快速修复步骤（3 步完成）

### 第 1 步：安装 Yii2 框架
```bash
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

# 使用 MAMP PHP 7.4.33 安装 Composer 依赖
/Applications/MAMP/bin/php/php7.4.33/bin/composer install

# 验证安装
ls -la yii
```

### 第 2 步：运行数据库迁移（如果需要）
```bash
cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web

# 运行迁移
/Applications/MAMP/bin/php/php7.4.33/bin/php yii migrate

# 或只运行 TutorPro 迁移
/Applications/MAMP/bin/php/php7.4.33/bin/php yii migrate --migrationPath=@addons/TutorPro/migrations
```

### 第 3 步：启动队列 Worker
```bash
# 使用更新后的脚本（已修复数据库配置）
/Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-start-queue-fixed.sh
```

---

## 📝 配置百度 API（解决失败任务）

### 方法 A: Web 界面（推荐）
1. 访问 http://yixiaoai
2. 登录后台
3. 进入"教师辅助系统"设置
4. 配置百度 API:
   - **App ID**: `7649374`
   - **API Key**: `f8QLVzfvDK5qQKM4cFr29r1R`
   - **Secret Key**: `EyPTHODndeizyolbyxzdh2xpzZHfRPSi`

### 方法 B: SQL 配置
```bash
/Applications/MAMP/Library/bin/mysql -h127.0.0.1 -P8889 -uroot -proot yixiaoai

USE yixiaoai;
INSERT INTO {{%addon_tutor_config}} (`key`, value) VALUES
('baidu_app_id', '7649374'),
('baidu_api_key', 'f8QLVzfvDK5qQKM4cFr29r1R'),
('baidu_secret_key', 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi')
ON DUPLICATE KEY UPDATE value=VALUES(value);

# 验证配置
SELECT * FROM {{%addon_tutor_config}} WHERE `key` LIKE 'baidu_%';
```

---

## ✅ 验证修复效果

### 检查系统状态
```bash
/Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-check-status-fixed.sh
```

应该看到：
- ✅ Yii 入口文件存在
- ✅ Composer autoload 存在
- ✅ 百度 API 配置完整
- ⚠️ 队列 Worker 运行中

---

## 📞 如果还有问题

请提供以下信息：

1. **Composer 安装日志**:
   ```bash
   cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web
   /Applications/MAMP/bin/php/php7.4.33/bin/composer install --verbose
   ```

2. **系统状态检查**:
   ```bash
   /Users/liujiaming/Sites/localhost/www/YiXiaoAi/scripts/mamp-check-status-fixed.sh
   ```

3. **错误日志**:
   ```bash
   tail -100 /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web/runtime/logs/app.log
   ```

---

**关键提示**: 必须先完成第 1 步（安装 Composer 依赖），否则队列 Worker 无法启动！
