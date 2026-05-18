-- ================================================================
-- rf_addon_tutor_question — AI 题目管理表
-- ================================================================
-- 说明：存储 AI 生成/导入的题目，供智能组卷使用
-- 执行：php yii migrate --migrationPath=@addons/TutorPro/sql/
-- 或直接在 phpMyAdmin 执行
-- ================================================================

CREATE TABLE IF NOT EXISTS `rf_addon_tutor_question` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '题目ID',
  `question_text`   TEXT         NOT NULL COMMENT '题目内容',
  `subject`         VARCHAR(20)  NOT NULL DEFAULT 'math'   COMMENT '科目：math/chinese/english/physics/chemistry',
  `grade_level`     VARCHAR(10)   NOT NULL DEFAULT '初一'   COMMENT '适用年级',
  `question_type`   VARCHAR(20)  NOT NULL DEFAULT 'choice' COMMENT '题型：choice/fill/judge/solve',
  `difficulty`      TINYINT UNSIGNED NOT NULL DEFAULT 3 COMMENT '难度 1-5',
  `answer`          TEXT                  DEFAULT NULL    COMMENT '标准答案',
  `analysis`        TEXT                  DEFAULT NULL    COMMENT '答案解析',
  `knowledge_points`JSON                  DEFAULT NULL    COMMENT '关联知识点 JSON 数组',
  `source`          VARCHAR(50)  NOT NULL DEFAULT 'ai_generate' COMMENT '来源：ai_generate/ai_parse/manual',
  `source_file`     VARCHAR(255)          DEFAULT NULL    COMMENT '来源文件名',
  `status`          VARCHAR(20)  NOT NULL DEFAULT 'active' COMMENT '状态：active/deleted',
  `created_by`      INT UNSIGNED          DEFAULT 0       COMMENT '创建人ID',
  `created_at`      INT UNSIGNED          DEFAULT 0       COMMENT '创建时间戳',
  `updated_at`      INT UNSIGNED          DEFAULT 0       COMMENT '更新时间戳',
  PRIMARY KEY (`id`),
  KEY `idx_subject_grade` (`subject`, `grade_level`),
  KEY `idx_type_difficulty` (`question_type`, `difficulty`),
  KEY `idx_status` (`status`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='AI辅导-题目库';

-- 插入示例数据（仅用于开发测试）
INSERT INTO `rf_addon_tutor_question` (`question_text`, `subject`, `grade_level`, `question_type`, `difficulty`, `answer`, `analysis`, `knowledge_points`, `source`, `created_at`) VALUES
('计算：1 + 2 + 3 + ... + 100 = ?', 'math', '初一', 'solve', 2, '5050', '等差数列求和公式：(首项+末项)×项数÷2 = (1+100)×100÷2 = 5050', '["等差数列", "求和公式"]', 'ai_generate', UNIX_TIMESTAMP()),
('下列哪个是一元二次方程？', 'math', '初三', 'choice', 2, 'B', '一元二次方程要求未知数最高次数为2，且系数不为0。B选项 x²+1=0 符合。', '["一元二次方程", "方程定义"]', 'ai_generate', UNIX_TIMESTAMP()),
('方程 x²-4x+3=0 的解为______', 'math', '初三', 'fill', 2, 'x=1 或 x=3', '因式分解法：(x-1)(x-3)=0，故 x=1 或 x=3', '["一元二次方程", "因式分解"]', 'ai_generate', UNIX_TIMESTAMP()),
('阅读短文，回答问题：这篇文章表达了作者怎样的思想感情？', 'chinese', '初二', 'solve', 3, '热爱自然、追求自由的思想感情', '通过分析文章的关键语句和意象，可知作者主要表达了...', '["散文阅读", "思想感情", "关键词句"]', 'ai_generate', UNIX_TIMESTAMP()),
('完形填空：Once upon a time, there was a _____ girl in a small village.', 'english', '初三', 'fill', 3, 'beautiful', '根据后文描述和形容词修饰名词的语法规则，应填 beautiful', '["完形填空", "形容词", "上下文推断"]', 'ai_generate', UNIX_TIMESTAMP()),
('所有的偶数都是合数。', 'math', '初一', 'judge', 1, '错误', '错误。偶数2是质数，不是合数。', '["偶数", "质数与合数"]', 'ai_generate', UNIX_TIMESTAMP()),
('解方程：x²-5x+6=0', 'math', '初三', 'solve', 2, 'x=2 或 x=3', '因式分解：(x-2)(x-3)=0，故 x=2 或 x=3', '["一元二次方程", "因式分解法"]', 'ai_generate', UNIX_TIMESTAMP()),
('已知关于 x 的方程 x²-(k+1)x+k=0 有两个相等的实数根，求 k 的值。', 'math', '初三', 'solve', 4, 'k=1', '有两个相等的实数根，则 Δ=0，即 [-(k+1)]²-4k=0，整理得 k²-2k+1=0，解得 k=1', '["一元二次方程", "判别式", "根的判别"]', 'ai_generate', UNIX_TIMESTAMP());
