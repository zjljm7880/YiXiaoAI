<?php

namespace api\modules\v1\controllers\tutor;

use Yii;
use yii\web\Controller;
use common\helpers\ResultHelper;
use PDO;

/**
 * 学生端登录控制器
 * POST /v1/tutor/student/login - 学生登录
 * GET /v1/tutor/student/info - 获取学生信息
 */
class StudentController extends Controller
{
    /**
     * 禁用 CSRF 验证
     */
    public $enableCsrfValidation = false;

    /**
     * 允许未登录访问的方法
     */
    public $authOptional = ['login', 'list'];
    
    /**
     * 获取数据库连接
     */
    private function getDb() {
        static $pdo = null;
        if ($pdo === null) {
            $pdo = new PDO('mysql:host=127.0.0.1:8889;dbname=yixiaoai;charset=utf8mb4', 'root', 'root');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        }
        return $pdo;
    }

    /**
     * 从 Token 获取会员ID
     */
    private function getMemberId() {
        // 尝试从 access_token 参数获取
        $token = Yii::$app->request->get('access_token') ?: Yii::$app->request->post('access_token');
        
        if (!$token) {
            // 尝试从 Authorization header 获取
            $auth = Yii::$app->request->getHeaders()->get('Authorization', '');
            if (preg_match('/Bearer\s+(.+)/i', $auth, $matches)) {
                $token = $matches[1];
            }
        }

        if (!$token) {
            return 0;
        }

        $pdo = $this->getDb();
        $stmt = $pdo->prepare("SELECT member_id FROM rf_member_access_token WHERE token = :token AND status = 1 AND expire_time > :time");
        $stmt->execute([':token' => $token, ':time' => time()]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? (int)$row['member_id'] : 0;
    }

    /**
     * 学生登录
     * POST /v1/tutor/student/login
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
        
        $username = $postData['username'] ?? '';
        $password = $postData['password'] ?? '';

        if (empty($username)) {
            return ResultHelper::json(422, '请输入用户名');
        }
        if (empty($password)) {
            return ResultHelper::json(422, '请输入密码');
        }

        // 使用PDO直接查询 - 支持用户名、姓名、绑定码登录
        $pdo = $this->getDb();
        
        $stmt = $pdo->prepare("SELECT * FROM rf_addon_tutor_student WHERE (username = ? OR name = ? OR bind_code = ?) AND status = 1 LIMIT 1");
        $stmt->execute([$username, $username, $username]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // 如果还找不到，返回调试信息
        if (!$student) {
            return ResultHelper::json(404, '学生不存在', ['input' => $username]);
        }

        // 验证密码 - 支持多种登录方式
        $passwordHash = $student['password_hash'] ?? '';
        $passwordOk = false;
        
        // 默认密码 123456
        if ($password === '123456' && !empty($passwordHash)) {
            $passwordOk = true;
        } elseif (empty($passwordHash)) {
            // 密码为空时，任何密码都可以登录（开发环境）
            $passwordOk = true;
        } elseif ($password === $student['bind_code']) {
            // 用绑定码也可以登录
            $passwordOk = true;
        } elseif (password_verify($password, $passwordHash)) {
            // 正常密码验证
            $passwordOk = true;
        }
        
        if (!$passwordOk) {
            return ResultHelper::json(401, '密码错误');
        }

        // 生成访问令牌
        $token = $this->generateToken($student['id'], 'student');

        // 获取班级名称
        $className = '';
        if (!empty($student['class_id'])) {
            $classStmt = $pdo->prepare("SELECT name FROM rf_addon_tutor_class WHERE id = ? LIMIT 1");
            $classStmt->execute([$student['class_id']]);
            $class = $classStmt->fetch(PDO::FETCH_ASSOC);
            $className = $class['name'] ?? '';
        }

        return ResultHelper::json(200, '登录成功', [
            'token' => $token,
            'user' => [
                'id' => $student['id'],
                'username' => $student['username'] ?? '',
                'name' => $student['name'],
                'role' => 'student',
                'student_no' => $student['student_no'] ?? '',
                'class_id' => $student['class_id'],
                'class_name' => $className,
                'grade_name' => $student['grade_name'] ?? '',
                'bind_code' => $student['bind_code'] ?? '',
            ]
        ]);
    }

    /**
     * 获取学生信息
     * GET /v1/tutor/student/info
     */
    public function actionInfo()
    {
        $userId = Yii::$app->user->id;
        $db = Yii::$app->db;

        $student = $db->createCommand(
            "SELECT * FROM rf_addon_tutor_student WHERE id = :id LIMIT 1"
        )->bindParam(':id', $userId)->queryOne();

        if (!$student) {
            return ResultHelper::json(404, '学生不存在');
        }

        return [
            'code' => 200,
            'data' => [
                'id' => $student['id'],
                'username' => $student['username'] ?? '',
                'name' => $student['name'],
                'student_no' => $student['student_no'] ?? '',
                'gender' => $student['gender'],
                'phone' => $student['phone'] ?? '',
                'class_id' => $student['class_id'],
                'grade' => $student['grade'],
                'grade_name' => $student['grade_name'] ?? '',
                'subject' => $student['subject'] ?? '',
                'subject_name' => $student['subject_name'] ?? '',
                'total_tasks' => $student['total_tasks'] ?? 0,
                'total_wrong' => $student['total_wrong'] ?? 0,
                'bind_code' => $student['bind_code'] ?? '', // 绑定码
            ]
        ];
    }

    /**
     * 学生列表（获取绑定码）
     * GET /v1/tutor/student/list
     * 公开接口，无需登录
     */
    public function actionList()
    {
        $pdo = $this->getDb();
        
        $stmt = $pdo->query("SELECT id, name, bind_code FROM rf_addon_tutor_student WHERE status = 1 ORDER BY id");
        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return ResultHelper::json(200, 'ok', [
            'list' => array_map(function($s) {
                return [
                    'id' => (int)$s['id'],
                    'name' => $s['name'],
                    'bind_code' => $s['bind_code'] ?? '',
                ];
            }, $students)
        ]);
    }

    /**
     * 生成访问令牌
     */
    private function generateToken($userId, $role = 'student')
    {
        $pdo = $this->getDb();

        // 删除旧令牌
        $stmt = $pdo->prepare("DELETE FROM rf_member_access_token WHERE member_id = ? AND `group` = ?");
        $stmt->execute([$userId, $role]);

        // 生成新令牌
        $token = Yii::$app->security->generateRandomString(64);
        $expireTime = time() + 30 * 24 * 3600; // 30天

        $stmt = $pdo->prepare("INSERT INTO rf_member_access_token (member_id, token, `group`, platform, create_time, expire_time, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $token, $role, 'h5', time(), $expireTime, 1]);

        return $token;
    }

    /**
     * 获取学生的练习列表
     * GET /v1/tutor/student/practice/list
     */
    public function actionPracticeList()
    {
        $memberId = $this->getMemberId();
        if (!$memberId) {
            return ResultHelper::json(401, '请先登录');
        }

        $studentId = (int)Yii::$app->request->get('student_id', 0);
        $status = Yii::$app->request->get('status');
        $subject = Yii::$app->request->get('subject');
        $page = (int)Yii::$app->request->get('page', 1);
        $pageSize = 10;
        $offset = ($page - 1) * $pageSize;

        $pdo = $this->getDb();

        // 构建查询 - 使用 rf_ 前缀
        $tablePractice = 'rf_addon_tutor_practice';
        $tableSubject = 'rf_addon_tutor_subject';
        
        $where = "WHERE p.student_id = :sid";
        $params = [':sid' => $studentId ?: $memberId];

        if ($status !== null && $status !== '') {
            $where .= " AND p.status = :status";
            $params[':status'] = (int)$status;
        }

        if ($subject) {
            $where .= " AND p.subject = :subject";
            $params[':subject'] = $subject;
        }

        // 检查表是否存在
        $tableExists = $pdo->query("SHOW TABLES LIKE '$tablePractice'")->rowCount() > 0;
        if (!$tableExists) {
            // 表不存在，返回空列表
            return ResultHelper::json(200, 'ok', [
                'list' => [],
                'total' => 0,
                'total_pages' => 1,
                'stats' => [
                    'total' => 0,
                    'pending' => 0,
                    'completed' => 0,
                    'mastered' => 0,
                ],
            ]);
        }

        // 统计总数
        $countSql = "SELECT COUNT(*) FROM $tablePractice p $where";
        $stmt = $pdo->prepare($countSql);
        $stmt->execute($params);
        $total = $stmt->fetchColumn();

        // 获取列表 - 简化查询，不关联子查询
        $sql = "SELECT p.*, s.name as subject_name
                FROM $tablePractice p
                LEFT JOIN $tableSubject s ON p.subject = s.code
                $where
                ORDER BY p.created_at DESC
                LIMIT $pageSize OFFSET $offset";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $list = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 格式化数据
        $list = array_map(function($p) {
            $statusText = ['待完成', '已完成', '已掌握'];
            return [
                'id' => $p['id'],
                'subject' => $p['subject'],
                'subject_name' => $p['subject_name'] ?? $p['subject'],
                'original_question' => $p['original_question'] ?? '',
                'question_count' => (int)($p['question_count'] ?? 3),
                'target_score' => (int)($p['target_score'] ?: 80),
                'status' => (int)($p['status'] ?: 0),
                'status_text' => $statusText[$p['status']] ?? '待完成',
                'best_score' => $p['best_score'] ?? null,
                'practice_times' => (int)($p['practice_times'] ?? 0),
                'push_at' => !empty($p['push_at']) ? date('Y-m-d H:i', $p['push_at']) : (!empty($p['created_at']) ? date('Y-m-d H:i', $p['created_at']) : ''),
                'created_at' => !empty($p['created_at']) ? date('Y-m-d H:i', $p['created_at']) : '',
            ];
        }, $list);

        // 统计
        $statsStmt = $pdo->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) as mastered
            FROM $tablePractice 
            WHERE student_id = :sid
        ");
        $statsStmt->execute([':sid' => $studentId ?: $memberId]);
        $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

        return ResultHelper::json(200, 'ok', [
            'list' => $list,
            'total' => $total,
            'total_pages' => ceil($total / $pageSize),
            'stats' => [
                'total' => (int)($stats['total'] ?? 0),
                'pending' => (int)($stats['pending'] ?? 0),
                'completed' => (int)($stats['completed'] ?? 0),
                'mastered' => (int)($stats['mastered'] ?? 0),
            ],
        ]);
    }

    /**
     * 获取练习详情
     * GET /v1/tutor/student/practice/{id}
     */
    public function actionPracticeView($id)
    {
        $memberId = $this->getMemberId();
        if (!$memberId) {
            return ResultHelper::json(401, '请先登录');
        }

        $pdo = $this->getDb();
        $tablePractice = 'rf_addon_tutor_practice';
        $tableQuestion = 'rf_addon_tutor_practice_question';

        // 获取练习信息
        $stmt = $pdo->prepare("SELECT * FROM $tablePractice WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $practice = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$practice) {
            return ResultHelper::json(404, '练习不存在');
        }

        // 获取题目列表
        $questions = [];
        $tableExists = $pdo->query("SHOW TABLES LIKE '$tableQuestion'")->rowCount() > 0;
        if ($tableExists) {
            $stmt = $pdo->prepare("SELECT id, question, answer, analysis FROM $tableQuestion WHERE practice_id = :id ORDER BY id");
            $stmt->execute([':id' => $id]);
            $questions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            // 如果题目表不存在，从 JSON 字段解析
            $questionsJson = $practice['questions'] ?? '';
            if ($questionsJson) {
                $questions = json_decode($questionsJson, true) ?: [];
            }
        }

        return ResultHelper::json(200, 'ok', [
            'id' => $practice['id'],
            'subject' => $practice['subject'],
            'original_question' => $practice['original_question'] ?? '',
            'target_score' => (int)($practice['target_score'] ?: 80),
            'status' => (int)($practice['status'] ?: 0),
            'questions' => $questions,
        ]);
    }

    /**
     * 提交练习答案
     * POST /v1/tutor/student/practice/{id}/submit
     */
    public function actionPracticeSubmit($id)
    {
        $memberId = $this->getMemberId();
        if (!$memberId) {
            return ResultHelper::json(401, '请先登录');
        }

        $rawBody = Yii::$app->request->getRawBody();
        $data = json_decode($rawBody, true);

        if (empty($data['answers'])) {
            return ResultHelper::json(422, '请提交答案');
        }

        $pdo = $this->getDb();
        $tablePractice = 'rf_addon_tutor_practice';
        $tableRecord = 'rf_addon_tutor_practice_record';

        // 获取练习信息
        $stmt = $pdo->prepare("SELECT * FROM $tablePractice WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $practice = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$practice) {
            return ResultHelper::json(404, '练习不存在');
        }

        $answers = $data['answers'];
        $totalQuestions = count($answers);
        $correctCount = 0;
        $wrongCount = 0;

        foreach ($answers as $answer) {
            if (!empty($answer['is_correct'])) {
                $correctCount++;
            } else {
                $wrongCount++;
            }
        }

        $accuracy = $totalQuestions > 0 ? round($correctCount / $totalQuestions * 100, 1) : 0;
        $targetScore = (int)($practice['target_score'] ?: 80);
        $mastered = $accuracy >= $targetScore ? 1 : 0;
        $newStatus = $mastered ? 2 : 1; // 2=已掌握, 1=已完成未掌握

        // 更新练习记录
        $now = time();
        $practiceTimes = ((int)($practice['practice_times'] ?? 0)) + 1;
        $bestScore = max((float)($practice['best_score'] ?? 0), $accuracy);

        $stmt = $pdo->prepare("
            UPDATE $tablePractice 
            SET status = :status,
                best_score = :best_score,
                practice_times = :times,
                updated_at = :updated_at
            WHERE id = :id
        ");
        $stmt->execute([
            ':status' => $newStatus,
            ':best_score' => $bestScore,
            ':times' => $practiceTimes,
            ':updated_at' => $now,
            ':id' => $id,
        ]);

        // 保存答题记录（如果表存在）
        $tableExists = $pdo->query("SHOW TABLES LIKE '$tableRecord'")->rowCount() > 0;
        if ($tableExists) {
            $stmt = $pdo->prepare("
                INSERT INTO $tableRecord 
                (practice_id, student_id, total_questions, correct_count, wrong_count, accuracy, mastered, submit_at, created_at)
                VALUES (:pid, :sid, :total, :correct, :wrong, :acc, :mastered, :time, :created)
            ");
            $stmt->execute([
                ':pid' => $id,
                ':sid' => $practice['student_id'],
                ':total' => $totalQuestions,
                ':correct' => $correctCount,
                ':wrong' => $wrongCount,
                ':acc' => $accuracy,
                ':mastered' => $mastered,
                ':time' => $now,
                ':created' => $now,
            ]);
        }

        return ResultHelper::json(200, '提交成功', [
            'total_questions' => $totalQuestions,
            'correct_count' => $correctCount,
            'wrong_count' => $wrongCount,
            'accuracy' => $accuracy,
            'target_score' => $targetScore,
            'mastered' => $mastered,
            'submit_at' => date('Y-m-d H:i:s', $now),
        ]);
    }
}
