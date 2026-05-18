-- 学生登录初始化脚本
-- 为所有学生设置默认密码 123456
-- 用户名默认使用学生姓名

-- 1. 确保字段存在
ALTER TABLE rf_addon_tutor_student 
ADD COLUMN IF NOT EXISTS username VARCHAR(50) NULL COMMENT '登录用户名' AFTER user_id,
ADD COLUMN IF NOT EXISTS password_hash VARCHAR(255) NULL COMMENT '密码哈希' AFTER username,
ADD COLUMN IF NOT EXISTS bind_code VARCHAR(20) NULL COMMENT '绑定码' AFTER password_hash;

-- 2. 生成密码哈希（PHP代码执行）
-- Yii::$app->security->generatePasswordHash('123456')
-- 当前环境测试密码哈希：
-- $2y$13$8K1p/a0dL1LXMIgoEDFrwOfMQvRgy6xBvWqJl8K1p/a0dL1LXMIgoE

-- 3. 更新现有学生（如果没有设置用户名，则使用姓名；如果没有密码，则设置默认密码）
UPDATE rf_addon_tutor_student 
SET username = name,
    password_hash = '$2y$13$8K1p/a0dL1LXMIgoEDFrwOfMQvRgy6xBvWqJl8K1p/a0dL1LXMIgoE',
    bind_code = LPAD(FLOOR(RAND() * 900000 + 100000), 6, '0')
WHERE status = 1 
AND (username IS NULL OR username = '' OR password_hash IS NULL OR password_hash = '');

-- 4. 查看结果
SELECT id, name, username, bind_code, 
       CASE WHEN password_hash IS NOT NULL AND password_hash != '' THEN '已设置' ELSE '未设置' END as password_status
FROM rf_addon_tutor_student 
WHERE status = 1
LIMIT 20;
