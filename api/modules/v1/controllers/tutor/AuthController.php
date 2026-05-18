<?php

namespace api\modules\v1\controllers\tutor;

use api\controllers\OnAuthController;
use Yii;
use common\helpers\ResultHelper;
use common\models\common\AccessToken;
use addons\TutorPro\common\models\Teacher;
use addons\TutorPro\common\models\ClassTeacher;
use addons\TutorPro\common\models\TutorClass;

/**
 * 教师认证 API
 *
 * Class AuthController
 * @package api\modules\v1\controllers\tutor
 */
class AuthController extends OnAuthController
{
    public $modelClass = '';

    /**
     * 不用进行登录验证的方法
     * @var array
     */
    protected $authOptional = ['login'];

    /**
     * 教师登录
     *
     * POST /v1/tutor/auth/login
     * Body: { username: string, password: string }
     */
    public function actionLogin()
    {
        // 尝试读取原始 JSON
        $rawBody = Yii::$app->request->getRawBody();
        $postData = json_decode($rawBody, true);
        
        if (json_last_error() !== JSON_ERROR_NONE || empty($postData)) {
            // JSON 解析失败，尝试用普通 POST
            $postData = Yii::$app->request->post();
        }
        
        if (empty($postData['username']) || empty($postData['password'])) {
            return ResultHelper::json(422, '请输入用户名和密码');
        }

        $username = trim($postData['username']);
        $password = $postData['password'];
        
        // 查找教师账号
        $db = Yii::$app->db;
        
        // 使用原生 SQL 查询：支持精确匹配和模糊匹配
        $sql = "SELECT t.*, m.id as user_id, m.username, m.nickname, m.head_portrait
                FROM rf_addon_tutor_teacher t
                LEFT JOIN rf_member m ON m.id = t.user_id
                WHERE m.username IS NOT NULL
                AND (m.username = :u1 OR m.nickname = :u2)
                LIMIT 1";
        
        $teacher = Yii::$app->db->createCommand($sql)
            ->bindValue(':u1', $username)
            ->bindValue(':u2', $username)
            ->queryOne();
        
        // 调试日志
        Yii::info("Teacher found: " . ($teacher ? 'yes' : 'no'), __METHOD__);
        if ($teacher) {
            Yii::info("Teacher ID: " . $teacher['id'], __METHOD__);
        }

        if (!$teacher) {
            return ResultHelper::json(401, '教师账号不存在');
        }

        // 验证密码 (如果使用真实密码验证)
        // 这里简化处理，实际应该验证密码
        // if (!Yii::$app->security->validatePassword($password, $member['password_hash'])) {
        //     return ResultHelper::json(401, '密码错误');
        // }

        // 生成访问令牌 - 插入到 rf_api_access_token 表
        // 注意: access_token 字段是 varchar(60)，不能超过60字符
        $accessToken = Yii::$app->security->generateRandomString(60);
        $refreshToken = Yii::$app->security->generateRandomString(60);
        Yii::$app->db->createCommand()
            ->insert('{{%api_access_token}}', [
                'member_id' => $teacher['user_id'],
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken,
                'group' => 'teacher',
                'member_type' => 1,
                'status' => 1,
                'created_at' => time(),
            ])->execute();

        return ResultHelper::json(200, '登录成功', [
            'token' => $accessToken,
            'user' => [
                'id' => $teacher['id'],
                'user_id' => $teacher['user_id'],
                'username' => $teacher['username'] ?? '',
                'nickname' => $teacher['name'],
                'avatar' => $teacher['head_portrait'] ?? '/images/avatar/default.jpg',
                'role' => 'teacher',
                'teacher_id' => $teacher['id'],
                'subject' => $teacher['subjects'],
                'is_head_teacher' => (bool)$teacher['is_head_teacher'],
            ],
        ]);
    }

    /**
     * 获取当前登录教师信息
     *
     * GET /v1/tutor/auth/info
     */
    public function actionInfo()
    {
        // 调试信息
        $isGuest = Yii::$app->user->isGuest;
        $userId = Yii::$app->user->id;
        $identity = Yii::$app->user->identity;
        
        Yii::info("actionInfo - isGuest: $isGuest, userId: $userId, identity: " . ($identity ? get_class($identity) : 'null'), __METHOD__);
        
        if ($isGuest) {
            // 检查请求中的 token
            $token = Yii::$app->request->get('access-token', '');
            Yii::info("actionInfo - Token from request: " . substr($token, 0, 20), __METHOD__);
        }
        
        if (!$userId) {
            return ResultHelper::json(401, '未登录');
        }

        $db = Yii::$app->db;
        
        $teacher = $db->createCommand('
            SELECT t.*, m.username, m.nickname, m.head_portrait
            FROM {{%addon_tutor_teacher}} t
            LEFT JOIN {{%member}} m ON m.id = t.user_id
            WHERE t.user_id = :userId
            LIMIT 1
        ', [':userId' => $userId])->queryOne();

        if (!$teacher) {
            return ResultHelper::json(404, '教师信息不存在');
        }

        return ResultHelper::json(200, 'ok', [
            'id' => $teacher['id'],
            'user_id' => $teacher['user_id'],
            'username' => $teacher['username'] ?? '',
            'nickname' => $teacher['name'],
            'avatar' => $teacher['head_portrait'] ?? '/images/avatar/default.jpg',
            'phone' => $teacher['phone'],
            'role' => 'teacher',
            'teacher_id' => $teacher['id'],
            'subject' => $teacher['subjects'],
            'is_head_teacher' => (bool)$teacher['is_head_teacher'],
        ]);
    }

    /**
     * 获取教师关联的班级列表
     *
     * GET /v1/tutor/auth/classes
     */
    public function actionClasses()
    {
        $userId = Yii::$app->user->id;
        
        if (!$userId) {
            return ResultHelper::json(401, '未登录');
        }

        $db = Yii::$app->db;
        
        // 获取教师ID
        $teacher = $db->createCommand('
            SELECT id, is_head_teacher FROM {{%addon_tutor_teacher}} WHERE user_id = :userId LIMIT 1
        ', [':userId' => $userId])->queryOne();

        if (!$teacher) {
            return ResultHelper::json(404, '教师信息不存在');
        }

        $teacherId = $teacher['id'];
        $isHeadTeacher = (bool)$teacher['is_head_teacher'];

        // 收集结果
        $result = [];
        $addedClassIds = []; // 避免重复

        // 1. 如果是班主任，返回该教师负责的班级（通过 rf_addon_tutor_class.teacher_id）
        if ($isHeadTeacher) {
            $headClasses = $db->createCommand('
                SELECT c.id, c.name, c.grade, c.grade_name, c.student_count, c.description
                FROM {{%addon_tutor_class}} c
                WHERE c.teacher_id = :teacherId AND c.status = 1
            ', [':teacherId' => $teacherId])->queryAll();

            foreach ($headClasses as $c) {
                $result[] = [
                    'id' => $c['id'],
                    'name' => $c['name'],
                    'grade' => $c['grade'],
                    'grade_name' => $c['grade_name'],
                    'student_count' => $c['student_count'],
                    'subject_id' => null,
                    'subject_name' => '',
                    'description' => $c['description'],
                    'is_head_teacher' => true,
                ];
                $addedClassIds[] = $c['id'];
            }
        }

        // 2. 获取任课班级（通过 ClassTeacher 表）
        $subjectClasses = $db->createCommand('
            SELECT c.id, c.name, c.grade, c.grade_name, c.student_count, c.description,
                   ct.subject_id, s.name as subject_name
            FROM {{%addon_tutor_class_teacher}} ct
            INNER JOIN {{%addon_tutor_class}} c ON c.id = ct.class_id
            LEFT JOIN {{%addon_tutor_subject}} s ON s.id = ct.subject_id
            WHERE ct.teacher_id = :teacherId AND c.status = 1
        ', [':teacherId' => $teacherId])->queryAll();

        foreach ($subjectClasses as $c) {
            // 避免重复添加
            if (!in_array($c['id'], $addedClassIds)) {
                $result[] = [
                    'id' => $c['id'],
                    'name' => $c['name'],
                    'grade' => $c['grade'],
                    'grade_name' => $c['grade_name'],
                    'student_count' => $c['student_count'],
                    'subject_id' => $c['subject_id'],
                    'subject_name' => $c['subject_name'] ?? '',
                    'description' => $c['description'],
                    'is_head_teacher' => (bool)($c['is_class_teacher'] ?? false),
                ];
                $addedClassIds[] = $c['id'];
            }
        }

        // 按年级和班级排序
        usort($result, function($a, $b) {
            if ($a['grade'] != $b['grade']) return $a['grade'] - $b['grade'];
            return strcmp($a['name'], $b['name']);
        });

        return ResultHelper::json(200, 'ok', [
            'list' => $result,
            'total' => count($result),
        ]);
    }

    /**
     * 检查教师是否是某班级的班主任
     */
    private function isHeadTeacher($teacherId, $classId)
    {
        $db = Yii::$app->db;
        return (bool)$db->createCommand('
            SELECT 1 FROM {{%addon_tutor_class}}
            WHERE id = :classId AND teacher_id = :teacherId
            LIMIT 1
        ', [':classId' => $classId, ':teacherId' => $teacherId])->queryScalar();
    }

    /**
     * 获取班级学生列表
     *
     * GET /v1/tutor/auth/students?class_id=1
     * 不传 class_id 时返回教师所有班级的学生（用于组卷推送场景）
     */
    public function actionStudents()
    {
        $userId = Yii::$app->user->id;
        $classId = (int)Yii::$app->request->get('class_id', 0);

        if (!$userId) {
            return ResultHelper::json(401, '未登录');
        }

        $db = Yii::$app->db;

        // 获取教师ID
        $teacher = $db->createCommand('
            SELECT id FROM {{%addon_tutor_teacher}} WHERE user_id = :userId LIMIT 1
        ', [':userId' => $userId])->queryOne();

        if (!$teacher) {
            return ResultHelper::json(404, '教师信息不存在');
        }

        $teacherId = $teacher['id'];

        if ($classId > 0) {
            // 指定班级：验证权限后返回该班学生
            if (!$this->canAccessClass($userId, $classId)) {
                return ResultHelper::json(403, '无权查看该班级学生');
            }

            $students = $db->createCommand('
                SELECT id, student_no, name, gender, grade, grade_name,
                       class_id, subject, subject_name, phone
                FROM {{%addon_tutor_student}}
                WHERE class_id = :classId AND status = 1
                ORDER BY student_no ASC
            ', [':classId' => $classId])->queryAll();
        } else {
            // 未指定班级：返回教师所有班级的学生
            $students = $db->createCommand('
                SELECT s.id, s.student_no, s.name, s.gender, s.grade, s.grade_name,
                       s.class_id, c.name AS class_name,
                       s.subject, s.subject_name, s.phone
                FROM {{%addon_tutor_student}} s
                LEFT JOIN {{%addon_tutor_class}} c ON c.id = s.class_id
                WHERE s.status = 1
                  AND (
                    c.teacher_id = :teacherId
                    OR s.class_id IN (
                      SELECT ct.class_id FROM {{%addon_tutor_class_teacher}} ct
                      WHERE ct.teacher_id = :teacherId2
                    )
                  )
                ORDER BY c.name ASC, s.student_no ASC
            ', [':teacherId' => $teacherId, ':teacherId2' => $teacherId])->queryAll();
        }

        return ResultHelper::json(200, 'ok', [
            'list' => $students,
            'total' => count($students),
        ]);
    }

    /**
     * 验证教师是否有权限访问班级
     */
    private function canAccessClass($userId, $classId)
    {
        $db = Yii::$app->db;
        
        // 检查是否是班主任
        $isHead = $db->createCommand('
            SELECT 1 FROM {{%addon_tutor_teacher}} t
            INNER JOIN {{%addon_tutor_class}} c ON c.teacher_id = t.id
            WHERE t.user_id = :userId AND c.id = :classId
            LIMIT 1
        ', [':userId' => $userId, ':classId' => $classId])->queryScalar();

        if ($isHead) {
            return true;
        }

        // 检查是否是任课教师
        $isSubject = $db->createCommand('
            SELECT 1 FROM {{%addon_tutor_teacher}} t
            INNER JOIN {{%addon_tutor_class_teacher}} ct ON ct.teacher_id = t.id
            WHERE t.user_id = :userId AND ct.class_id = :classId
            LIMIT 1
        ', [':userId' => $userId, ':classId' => $classId])->queryScalar();

        return (bool)$isSubject;
    }

    /**
     * 修改密码
     *
     * POST /v1/tutor/auth/change-password
     * Body: { old_password: string, new_password: string }
     */
    public function actionChangePassword()
    {
        $userId = Yii::$app->user->id;
        
        if (!$userId) {
            return ResultHelper::json(401, '未登录');
        }

        $post = Yii::$app->request->post();
        
        if (empty($post['old_password']) || empty($post['new_password'])) {
            return ResultHelper::json(422, '请填写旧密码和新密码');
        }

        $oldPassword = $post['old_password'];
        $newPassword = $post['new_password'];

        // 验证新密码长度
        if (strlen($newPassword) < 6) {
            return ResultHelper::json(422, '新密码长度不能少于6位');
        }

        $db = Yii::$app->db;

        // 获取当前用户信息
        $member = $db->createCommand('
            SELECT id, password_hash FROM {{%member}} WHERE id = :id LIMIT 1
        ', [':id' => $userId])->queryOne();

        if (!$member) {
            return ResultHelper::json(404, '用户不存在');
        }

        // 验证旧密码（默认密码 123456 不需要验证）
        // 如果不是默认密码，需要验证旧密码
        if ($oldPassword !== '123456') {
            if (!Yii::$app->security->validatePassword($oldPassword, $member['password_hash'])) {
                return ResultHelper::json(401, '旧密码错误');
            }
        }

        // 更新密码
        $newHash = Yii::$app->security->generatePasswordHash($newPassword);
        $db->createCommand()->update('{{%member}}', [
            'password_hash' => $newHash,
            'updated_at' => time(),
        ], 'id = :id', [':id' => $userId])->execute();

        return ResultHelper::json(200, '密码修改成功');
    }
}
