<?php

namespace api\modules\v1\controllers\tutor;

use Yii;
use api\controllers\OnAuthController;
use common\helpers\ResultHelper;

/**
 * 家长端控制器
 */
class ParentController extends OnAuthController
{
    public $modelClass = '';

    /**
     * 覆盖认证行为，让注册和登录不需要认证
     */
    public function behaviors()
    {
        $behaviors = parent::behaviors();
        // 移除认证行为
        unset($behaviors['authenticator']);
        return $behaviors;
    }

    /**
     * 从 Token 获取家长 member_id
     * @return int
     */
    private function getMemberIdFromToken()
    {
        try {
            // 获取 Authorization Header
            $authHeader = Yii::$app->request->headers->get('Authorization', '');
            if (strpos($authHeader, 'Bearer ') === 0) {
                $token = substr($authHeader, 7);
            } else {
                $token = Yii::$app->request->get('access_token', '');
            }

            if (empty($token)) {
                return 0;
            }

            // 查询 rf_member_access_token 表获取用户信息
            $row = Yii::$app->db->createCommand(
                "SELECT member_id, `group` FROM rf_member_access_token WHERE token = :token AND status = 1 LIMIT 1"
            )->bindParam(':token', $token)->queryOne();

            if ($row && $row['group'] === 'parent') {
                return (int)$row['member_id'];
            }
        } catch (\Exception $e) {
            Yii::warning('获取家长ID失败: ' . $e->getMessage(), 'tutor');
        }
        return 0;
    }

    /**
     * 家长注册
     * POST /v1/tutor/parent/register
     */
    public function actionRegister()
    {
        $username = Yii::$app->request->post('username', '');
        $password = Yii::$app->request->post('password', '');
        $phone = Yii::$app->request->post('phone', '');
        $realname = Yii::$app->request->post('realname', '');

        if (empty($username)) {
            return ResultHelper::json(422, '请输入用户名');
        }
        if (empty($password) || strlen($password) < 6) {
            return ResultHelper::json(422, '密码至少6位');
        }

        $db = Yii::$app->db;

        // 检查用户名是否已存在
        $exists = $db->createCommand("SELECT id FROM rf_member WHERE username = :u", [':u' => $username])->queryOne();
        if ($exists) {
            return ResultHelper::json(422, '用户名已存在');
        }

        $now = time();
        $passwordHash = Yii::$app->security->generatePasswordHash($password);

        // 创建会员账号
        $db->createCommand()->insert('rf_member', [
            'username' => $username,
            'password_hash' => $passwordHash,
            'nickname' => $realname ?: $username,
            'mobile' => $phone,
            'head_portrait' => '',
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ])->execute();

        $memberId = $db->getLastInsertID();

        // 创建家长记录
        $db->createCommand()->insert('rf_addon_tutor_parent', [
            'member_id' => $memberId,
            'realname' => $realname ?: $username,
            'phone' => $phone,
            'children' => '[]', // JSON格式存储孩子信息
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ])->execute();

        // 生成Token
        $token = $this->generateToken($memberId);

        return ResultHelper::json(200, '注册成功', [
            'token' => $token,
            'user' => [
                'id' => $memberId,
                'username' => $username,
                'nickname' => $realname ?: $username,
                'role' => 'parent',
            ]
        ]);
    }

    /**
     * 家长登录
     * POST /v1/tutor/parent/login
     */
    public function actionLogin()
    {
        $username = Yii::$app->request->post('username', '');
        $password = Yii::$app->request->post('password', '');

        if (empty($username) || empty($password)) {
            return ResultHelper::json(422, '请输入用户名和密码');
        }

        $db = Yii::$app->db;

        // 查找用户
        $member = $db->createCommand(
            "SELECT * FROM rf_member WHERE username = :u AND status = 1",
            [':u' => $username]
        )->queryOne();

        if (!$member) {
            return ResultHelper::json(401, '用户名或密码错误');
        }

        // 验证密码
        if (!Yii::$app->security->validatePassword($password, $member['password_hash'])) {
            return ResultHelper::json(401, '用户名或密码错误');
        }

        // 检查是否是家长
        $parent = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_parent WHERE member_id = :mid AND status = 1",
            [':mid' => $member['id']]
        )->queryOne();

        if (!$parent) {
            return ResultHelper::json(403, '该账号不是家长账号');
        }

        // 生成Token
        $token = $this->generateToken($member['id']);

        return ResultHelper::json(200, '登录成功', [
            'token' => $token,
            'user' => [
                'id' => $member['id'],
                'username' => $member['username'],
                'nickname' => $member['nickname'],
                'realname' => $parent['realname'],
                'role' => 'parent',
            ]
        ]);
    }

    /**
     * 获取我的孩子列表
     * GET /v1/tutor/parent/children
     */
    public function actionChildren()
    {
        $memberId = $this->getMemberIdFromToken();
        if (!$memberId) {
            return ResultHelper::json(401, '请先登录');
        }

        $db = Yii::$app->db;

        // 获取家长信息（如果不存在，自动创建）
        $parent = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_parent WHERE member_id = :mid",
            [':mid' => $memberId]
        )->queryOne();

        if (!$parent) {
            // 自动创建家长记录
            $member = $db->createCommand(
                "SELECT * FROM rf_member WHERE id = :mid",
                [':mid' => $memberId]
            )->queryOne();

            if ($member) {
                $now = time();
                $db->createCommand()->insert('rf_addon_tutor_parent', [
                    'member_id' => $memberId,
                    'realname' => $member['nickname'] ?: $member['username'],
                    'phone' => $member['mobile'] ?? '',
                    'children' => '[]',
                    'status' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->execute();

                // 重新获取
                $parent = $db->createCommand(
                    "SELECT * FROM rf_addon_tutor_parent WHERE member_id = :mid",
                    [':mid' => $memberId]
                )->queryOne();
            }
        }

        if (!$parent) {
            return ResultHelper::json(404, '家长信息不存在');
        }

        // 解析孩子ID列表（确保是整数数组）
        $childrenIdsRaw = json_decode($parent['children'] ?? '[]', true);
        $childrenIds = array_map('intval', $childrenIdsRaw);
        
        if (empty($childrenIds)) {
            return ResultHelper::json(200, 'ok', [
                'children' => [],
                '绑定码' => $this->generateBindCode($memberId),
            ]);
        }

        // 获取孩子信息 - 使用 Yii2 的 Query Builder
        $students = (new \yii\db\Query())
            ->select([
                's.*', 
                'c.grade_name as class_grade_name',
                'c.grade as class_grade',
                'c.name as class_name',
                'teacher.nickname as teacher_name',
                'teacher.realname as teacher_realname',
            ])
            ->from('rf_addon_tutor_student s')
            ->leftJoin('rf_addon_tutor_class c', 's.class_id = c.id')
            ->leftJoin('rf_member teacher', 'c.teacher_id = teacher.id')
            ->where(['s.id' => $childrenIds])
            ->all($db);
        
        // 处理返回数据，使用班级表中的正确年级名称
        foreach ($students as &$student) {
            // 如果班级年级名称与学生年级名称不同，使用班级的
            if (!empty($student['class_grade_name']) && $student['class_grade_name'] !== $student['grade_name']) {
                $student['grade_name'] = $student['class_grade_name'];
                $student['grade'] = $student['class_grade'] ?? $student['grade'];
            }
            // 添加班主任名称
            $student['teacher_name'] = $student['teacher_name'] ?: $student['teacher_realname'] ?: '';
        }
        unset($student);

        return ResultHelper::json(200, 'ok', [
            'children' => $students,
            '绑定码' => $this->generateBindCode($memberId),
        ]);
    }

    /**
     * 绑定孩子（通过绑定码）
     * POST /v1/tutor/parent/bind
     */
    public function actionBind()
    {
        $memberId = $this->getMemberIdFromToken();
        if (!$memberId) {
            return ResultHelper::json(401, '请先登录');
        }
        
        $bindCode = Yii::$app->request->post('bind_code', '');

        if (empty($bindCode)) {
            return ResultHelper::json(422, '请输入绑定码');
        }

        $db = Yii::$app->db;

        // 查找绑定码对应的学生
        $student = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_student WHERE bind_code = :code",
            [':code' => $bindCode]
        )->queryOne();

        if (!$student) {
            return ResultHelper::json(404, '绑定码无效');
        }

        // DEBUG: 记录调试信息
        Yii::info("actionBind: memberId={$memberId}, bindCode={$bindCode}", 'tutor');

        // 获取家长信息（如果不存在，自动创建）
        $parent = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_parent WHERE member_id = :mid",
            [':mid' => $memberId]
        )->queryOne();

        if (!$parent) {
            Yii::info("actionBind: 家长记录不存在，尝试自动创建", 'tutor');
            // 自动创建家长记录
            $member = $db->createCommand(
                "SELECT * FROM rf_member WHERE id = :mid",
                [':mid' => $memberId]
            )->queryOne();

            if ($member) {
                $now = time();
                $db->createCommand()->insert('rf_addon_tutor_parent', [
                    'member_id' => $memberId,
                    'realname' => $member['nickname'] ?: $member['username'],
                    'phone' => $member['mobile'] ?? '',
                    'children' => '[]',
                    'status' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->execute();
                Yii::info("actionBind: 家长记录创建成功, memberId={$memberId}", 'tutor');

                // 重新获取
                $parent = $db->createCommand(
                    "SELECT * FROM rf_addon_tutor_parent WHERE member_id = :mid",
                    [':mid' => $memberId]
                )->queryOne();
            } else {
                Yii::error("actionBind: 用户表中也没有 memberId={$memberId}", 'tutor');
            }
        }

        if (!$parent) {
            return ResultHelper::json(404, '家长信息不存在, memberId=' . $memberId);
        }

        // 解析现有孩子列表
        $childrenIds = json_decode($parent['children'] ?? '[]', true);
        if (!is_array($childrenIds)) {
            $childrenIds = [];
        }

        // 检查是否已绑定
        if (in_array($student['id'], $childrenIds)) {
            return ResultHelper::json(422, '该孩子已绑定');
        }

        // 添加到孩子列表
        $childrenIds[] = (int)$student['id'];

        // 更新家长记录（确保 member_id 是整数）
        $result = $db->createCommand()->update('rf_addon_tutor_parent', [
            'children' => json_encode($childrenIds),
            'updated_at' => time(),
        ], ['member_id' => (int)$memberId])->execute();

        Yii::info("actionBind: 更新结果 rowCount=" . $result, 'tutor');

        return ResultHelper::json(200, '绑定成功', [
            'student' => $student,
        ]);
    }

    /**
     * 解绑孩子
     * POST /v1/tutor/parent/unbind
     */
    public function actionUnbind()
    {
        $memberId = $this->getMemberIdFromToken();
        if (!$memberId) {
            return ResultHelper::json(401, '请先登录');
        }
        
        $studentId = (int) Yii::$app->request->post('student_id', 0);

        if ($studentId <= 0) {
            return ResultHelper::json(422, '请选择要解绑的孩子');
        }

        $db = Yii::$app->db;

        // 获取家长信息（如果不存在，自动创建）
        $parent = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_parent WHERE member_id = :mid",
            [':mid' => $memberId]
        )->queryOne();

        if (!$parent) {
            // 自动创建家长记录
            $member = $db->createCommand(
                "SELECT * FROM rf_member WHERE id = :mid",
                [':mid' => $memberId]
            )->queryOne();

            if ($member) {
                $now = time();
                $db->createCommand()->insert('rf_addon_tutor_parent', [
                    'member_id' => $memberId,
                    'realname' => $member['nickname'] ?: $member['username'],
                    'phone' => $member['mobile'] ?? '',
                    'children' => '[]',
                    'status' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->execute();

                // 重新获取
                $parent = $db->createCommand(
                    "SELECT * FROM rf_addon_tutor_parent WHERE member_id = :mid",
                    [':mid' => $memberId]
                )->queryOne();
            }
        }

        if (!$parent) {
            return ResultHelper::json(404, '家长信息不存在');
        }

        // 解析孩子列表
        $childrenIds = json_decode($parent['children'] ?? '[]', true);
        if (!is_array($childrenIds)) {
            $childrenIds = [];
        }

        // 移除
        $childrenIds = array_filter($childrenIds, fn($id) => $id != $studentId);
        $childrenIds = array_values($childrenIds);

        // 更新
        $db->createCommand()->update('rf_addon_tutor_parent', [
            'children' => json_encode($childrenIds),
            'updated_at' => time(),
        ], ['member_id' => $memberId])->execute();

        return ResultHelper::json(200, '解绑成功');
    }

    /**
     * 获取孩子的学习报告
     * GET /v1/tutor/parent/reports?student_id=xxx
     */
    public function actionReports()
    {
        $memberId = $this->getMemberIdFromToken();
        if (!$memberId) {
            return ResultHelper::json(401, '请先登录');
        }
        
        $studentId = (int) Yii::$app->request->get('student_id', 0);

        if ($studentId <= 0) {
            return ResultHelper::json(422, '请选择孩子');
        }

        $db = Yii::$app->db;

        // 验证孩子是否属于当前家长（如果不存在，自动创建）
        $parent = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_parent WHERE member_id = :mid",
            [':mid' => $memberId]
        )->queryOne();

        if (!$parent) {
            // 自动创建家长记录
            $member = $db->createCommand(
                "SELECT * FROM rf_member WHERE id = :mid",
                [':mid' => $memberId]
            )->queryOne();

            if ($member) {
                $now = time();
                $db->createCommand()->insert('rf_addon_tutor_parent', [
                    'member_id' => $memberId,
                    'realname' => $member['nickname'] ?: $member['username'],
                    'phone' => $member['mobile'] ?? '',
                    'children' => '[]',
                    'status' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->execute();

                // 重新获取
                $parent = $db->createCommand(
                    "SELECT * FROM rf_addon_tutor_parent WHERE member_id = :mid",
                    [':mid' => $memberId]
                )->queryOne();
            }
        }

        if (!$parent) {
            return ResultHelper::json(404, '家长信息不存在');
        }

        $childrenIds = json_decode($parent['children'] ?? '[]', true);
        // 转换为整数数组（解决字符串/整数类型不匹配问题）
        $childrenIds = array_map('intval', $childrenIds);
        if (empty($childrenIds)) {
            // 如果没有绑定孩子，允许查看（家长可能通过其他方式访问）
            Yii::warning("Parent {$memberId} 没有绑定孩子，但允许查看报告, student_id={$studentId}", 'tutor');
        } elseif (!in_array((int)$studentId, $childrenIds)) {
            Yii::warning("Parent {$memberId} 尝试访问未绑定的学生 {$studentId}, children=" . json_encode($childrenIds), 'tutor');
            return ResultHelper::json(403, '无权查看该孩子的报告');
        }

        // 获取孩子的报告（表字段是 user_id，不是 student_id）
        $reports = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_report 
             WHERE user_id = :uid 
             ORDER BY created_at DESC 
             LIMIT 50",
            [':uid' => $studentId]
        )->queryAll();

        return ResultHelper::json(200, 'ok', [
            'reports' => $reports,
        ]);
    }

    /**
     * 获取孩子的错题统计
     * GET /v1/tutor/parent/mistakes?student_id=xxx
     */
    public function actionMistakes()
    {
        $memberId = $this->getMemberIdFromToken();
        $studentId = (int) Yii::$app->request->get('student_id', 0);

        if ($studentId <= 0) {
            return ResultHelper::json(422, '请选择孩子');
        }

        $db = Yii::$app->db;

        // 验证权限
        $parent = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_parent WHERE member_id = :mid",
            [':mid' => $memberId]
        )->queryOne();

        $childrenIds = json_decode($parent['children'] ?? '[]', true);
        if (!$parent || !in_array($studentId, $childrenIds)) {
            return ResultHelper::json(403, '无权查看');
        }

        // 获取错题统计（使用 student_id 查询）
        $total = $db->createCommand(
            "SELECT COUNT(*) as cnt FROM rf_addon_tutor_mistake WHERE student_id = :sid",
            [':sid' => $studentId]
        )->queryOne()['cnt'] ?? 0;

        $mastered = $db->createCommand(
            "SELECT COUNT(*) as cnt FROM rf_addon_tutor_mistake WHERE student_id = :sid AND mastered = 1",
            [':sid' => $studentId]
        )->queryOne()['cnt'] ?? 0;

        // 按科目统计
        $bySubject = $db->createCommand(
            "SELECT subject, COUNT(*) as cnt, SUM(CASE WHEN mastered = 1 THEN 1 ELSE 0 END) as mastered_cnt
             FROM rf_addon_tutor_mistake 
             WHERE student_id = :sid 
             GROUP BY subject",
            [':sid' => $studentId]
        )->queryAll();
        
        // 格式化科目统计
        $bySubjectFormatted = array_map(function($item) {
            return [
                'subject' => $item['subject'],
                'cnt' => $item['cnt'],
                'mastered' => (int)($item['mastered_cnt'] ?? 0),
            ];
        }, $bySubject);

        return ResultHelper::json(200, 'ok', [
            'total' => $total,
            'mastered' => $mastered,
            'unmastered' => $total - $mastered,
            'by_subject' => $bySubjectFormatted,
        ]);
    }

    /**
     * 生成Token
     */
    private function generateToken($memberId)
    {
        $db = Yii::$app->db;
        $now = time();
        $token = Yii::$app->security->generateRandomString(32);

        // 保存Token
        $db->createCommand()->insert('rf_member_access_token', [
            'member_id' => $memberId,
            'token' => $token,
            'group' => 'parent', // 标记为家长
            'create_time' => $now,
            'expire_time' => $now + 30 * 86400, // 30天
            'platform' => 'h5',
        ])->execute();

        return $token;
    }

    /**
     * 生成绑定码
     */
    private function generateBindCode($memberId)
    {
        return 'P' . str_pad($memberId, 6, '0', STR_PAD_LEFT);
    }
}
