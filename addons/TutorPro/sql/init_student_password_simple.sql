-- 学生登录初始化脚本 - 简化版
-- 执行: mysql -u yixiao -p402203 yixiaoai < init_student_password_simple.sql

-- 更新现有学生
UPDATE rf_addon_tutor_student
SET username = name,
    password_hash = '$2y$10$aDwj1lPmjnpBVsDH/Ncl9updZUXz/WKXE2QhRlTxnjHai/ydh1.lm',
    bind_code = LPAD(FLOOR(RAND() * 900000 + 100000), 6, '0')
WHERE status = 1
AND (username IS NULL OR username = '' OR password_hash IS NULL OR password_hash = '');

-- 查看结果
SELECT id, name, username, bind_code,
       CASE WHEN password_hash IS NOT NULL AND password_hash != '' THEN '已设置' ELSE '未设置' END as password_status
FROM rf_addon_tutor_student
WHERE status = 1;
