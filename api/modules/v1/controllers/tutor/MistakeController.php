<?php

namespace api\modules\v1\controllers\tutor;

use api\controllers\OnAuthController;
use Yii;
use common\helpers\ResultHelper;
use addons\TutorPro\common\services\QianfanService;

/**
 * 错题本API
 *
 * Class MistakeController
 * @package api\modules\v1\controllers\tutor
 */
class MistakeController extends OnAuthController
{
    public $modelClass = '';

    /**
     * 不用检验Token的Action
     * @var array
     */
    protected $authOptional = ['index', 'view', 'stats', 'student-list', 'save', 'update', 'delete', 'get-solution'];

    /**
     * 获取错题列表
     */
    public function actionIndex()
    {
        $page = (int) Yii::$app->request->get('page', 1);
        $pageSize = min((int) Yii::$app->request->get('pageSize', 10), 50);
        $offset = ($page - 1) * $pageSize;
        $studentId = (int) Yii::$app->request->get('student_id', 0);
        $subject = Yii::$app->request->get('subject', '');
        $mastered = Yii::$app->request->get('mastered', '');
        $keyword = trim(Yii::$app->request->get('keyword', ''));

        $db = Yii::$app->db;
        
        // 检查错题表是否存在
        $tableName = 'rf_addon_tutor_mistake';
        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(200, 'ok', [
                'list' => [],
                'pagination' => ['page' => $page, 'pageSize' => $pageSize, 'total' => 0],
            ]);
        }

        // ========== 学生身份自动识别 ==========
        // 如果没有传 student_id，尝试从 token 自动获取
        if ($studentId <= 0) {
            $studentId = $this->getStudentIdFromToken();
        }

        // 构建查询条件
        $whereParts = ['1=1'];
        $params = [];
        
        if ($studentId > 0) {
            $whereParts[] = 'student_id = :sid';
            $params[':sid'] = $studentId;
        }
        if ($subject !== '') {
            $whereParts[] = 'subject = :subject';
            $params[':subject'] = $subject;
        }
        if ($mastered !== '' && in_array($mastered, ['0', '1'])) {
            $whereParts[] = 'mastered = :mastered';
            $params[':mastered'] = (int)$mastered;
        }
        if ($keyword !== '') {
            $whereParts[] = '(question_content LIKE :kw OR student_name LIKE :kw2 OR student_answer LIKE :kw3)';
            $params[':kw'] = "%{$keyword}%";
            $params[':kw2'] = "%{$keyword}%";
            $params[':kw3'] = "%{$keyword}%";
        }
        
        $whereStr = implode(' AND ', $whereParts);

        // 科目映射
        $subjectMap = [
            'chinese' => '语文', 'math' => '数学', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];

        // 查询错题列表
        $rows = $db->createCommand("
            SELECT id, task_id, student_id, student_name, subject, grade_level,
                   question_id, question_content, student_answer, correct_answer,
                   reason, image_url, mistake_count, mastered, notes, created_at
            FROM {$tableName}
            WHERE {$whereStr}
            ORDER BY created_at DESC
            LIMIT :limit OFFSET :offset
        ", array_merge($params, [':limit' => $pageSize, ':offset' => $offset]))->queryAll();

        // 查询总数
        $total = (int) $db->createCommand("
            SELECT COUNT(*) FROM {$tableName} WHERE {$whereStr}
        ", $params)->queryScalar();

        // 格式化数据
        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'id' => $row['id'],
                'task_id' => $row['task_id'],
                'student_id' => $row['student_id'],
                'student_name' => $row['student_name'],
                'subject' => $row['subject'],
                'subject_name' => $subjectMap[$row['subject']] ?? $row['subject'],
                'grade_level' => $row['grade_level'],
                'question_id' => $row['question_id'],
                'question_content' => $row['question_content'],
                'student_answer' => $row['student_answer'],
                'correct_answer' => $row['correct_answer'],
                'reason' => $row['reason'],
                'image_url' => $row['image_url'],
                'mistake_count' => $row['mistake_count'],
                'mastered' => (bool)$row['mastered'],
                'notes' => $row['notes'],
                'created_at' => $row['created_at'] ? date('Y-m-d H:i', is_numeric($row['created_at']) ? $row['created_at'] : strtotime($row['created_at'])) : '',
            ];
        }

        return ResultHelper::json(200, 'ok', [
            'list' => $list,
            'pagination' => [
                'page' => $page,
                'pageSize' => $pageSize,
                'total' => $total,
            ],
        ]);
    }

    /**
     * 获取错题详情
     */
    public function actionView($id)
    {
        $db = Yii::$app->db;
        $tableName = 'rf_addon_tutor_mistake';
        
        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(404, '错题记录不存在');
        }

        $row = $db->createCommand("
            SELECT * FROM {$tableName} WHERE id = :id LIMIT 1
        ", [':id' => $id])->queryOne();

        if (!$row) {
            return ResultHelper::json(404, '错题记录不存在');
        }

        $subjectMap = [
            'chinese' => '语文', 'math' => '数学', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];

        return ResultHelper::json(200, 'ok', [
            'id' => $row['id'],
            'task_id' => $row['task_id'],
            'student_id' => $row['student_id'],
            'student_name' => $row['student_name'],
            'subject' => $row['subject'],
            'subject_name' => $subjectMap[$row['subject']] ?? $row['subject'],
            'grade_level' => $row['grade_level'],
            'question_id' => $row['question_id'],
            'question_content' => $row['question_content'],
            'student_answer' => $row['student_answer'],
            'correct_answer' => $row['correct_answer'],
            'reason' => $row['reason'],
            'image_url' => $row['image_url'],
            'location' => $row['location'] ? json_decode($row['location'], true) : [],
            'mistake_count' => $row['mistake_count'],
            'mastered' => (bool)$row['mastered'],
            'notes' => $row['notes'],
            'created_at' => $row['created_at'] ? date('Y-m-d H:i', is_numeric($row['created_at']) ? $row['created_at'] : strtotime($row['created_at'])) : '',
            'updated_at' => $row['updated_at'] ? date('Y-m-d H:i', is_numeric($row['updated_at']) ? $row['updated_at'] : strtotime($row['updated_at'])) : '',
        ]);
    }

    /**
     * 标记为已掌握/未掌握
     */
    public function actionMaster($id)
    {
        $db = Yii::$app->db;
        $tableName = 'rf_addon_tutor_mistake';
        
        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(404, '错题记录不存在');
        }

        $mastered = (int) Yii::$app->request->get('mastered', 1);
        
        $rows = $db->createCommand()->update($tableName, [
            'mastered' => $mastered ? 1 : 0,
            'updated_at' => time(),
        ], ['id' => $id])->execute();

        if ($rows === 0) {
            return ResultHelper::json(404, '错题记录不存在');
        }

        return ResultHelper::json(200, $mastered ? '已标记为已掌握' : '已取消掌握标记');
    }

    /**
     * 更新老师备注
     */
    public function actionUpdateNotes($id)
    {
        $db = Yii::$app->db;
        $tableName = 'rf_addon_tutor_mistake';
        
        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(404, '错题记录不存在');
        }

        $notes = Yii::$app->request->post('notes', '');
        
        $rows = $db->createCommand()->update($tableName, [
            'notes' => $notes,
            'updated_at' => time(),
        ], ['id' => $id])->execute();

        if ($rows === 0) {
            return ResultHelper::json(404, '错题记录不存在');
        }

        return ResultHelper::json(200, '备注已更新');
    }

    /**
     * 删除错题记录
     */
    public function actionDelete($id)
    {
        $db = Yii::$app->db;
        $tableName = 'rf_addon_tutor_mistake';
        
        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(404, '错题记录不存在');
        }

        $rows = $db->createCommand()->delete($tableName, ['id' => $id])->execute();

        if ($rows === 0) {
            return ResultHelper::json(404, '错题记录不存在');
        }

        return ResultHelper::json(200, '删除成功');
    }

    /**
     * 获取待复习错题（未掌握的错题）
     */
    public function actionPending()
    {
        $studentId = (int) Yii::$app->request->get('student_id', 0);
        
        $db = Yii::$app->db;
        $tableName = 'rf_addon_tutor_mistake';
        
        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(200, 'ok', ['list' => [], 'total' => 0]);
        }

        $whereParts = ['mastered = 0'];
        $params = [];
        
        if ($studentId > 0) {
            $whereParts[] = 'student_id = :sid';
            $params[':sid'] = $studentId;
        }
        
        $whereStr = implode(' AND ', $whereParts);

        $rows = $db->createCommand("
            SELECT id, subject, question_content, mistake_count, created_at
            FROM {$tableName}
            WHERE {$whereStr}
            ORDER BY mistake_count DESC, created_at DESC
        ", $params)->queryAll();

        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'id' => $row['id'],
                'subject' => $row['subject'],
                'question_preview' => mb_substr($row['question_content'], 0, 50) . (mb_strlen($row['question_content']) > 50 ? '...' : ''),
                'mistake_count' => $row['mistake_count'],
                'created_at' => $row['created_at'] ? date('Y-m-d H:i', is_numeric($row['created_at']) ? $row['created_at'] : strtotime($row['created_at'])) : '',
            ];
        }

        return ResultHelper::json(200, 'ok', [
            'list' => $list,
            'total' => count($list),
        ]);
    }

    /**
     * AI 生成类似题目
     *
     * GET /v1/tutor/mistake/generate-similar?id=XX&count=3
     */
    public function actionGenerateSimilar()
    {
        $id    = (int) Yii::$app->request->get('id', 0);
        $count = (int) Yii::$app->request->get('count', 3);
        $count = max(1, min(5, $count));

        if ($id <= 0) {
            return ResultHelper::json(422, '请提供错题 ID');
        }

        $db        = Yii::$app->db;
        $tableName = 'rf_addon_tutor_mistake';

        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(404, '错题记录不存在');
        }

        $row = $db->createCommand(
            "SELECT * FROM {$tableName} WHERE id = :id LIMIT 1",
            [':id' => $id]
        )->queryOne();

        if (!$row) {
            return ResultHelper::json(404, '错题记录不存在');
        }

        try {
            $service   = new QianfanService();
            $questions = $service->generateSimilarQuestions([
                'question_content' => $row['question_content'],
                'correct_answer'   => $row['correct_answer'],
                'reason'           => $row['reason'],
                'subject'          => $row['subject'],
                'grade_level'      => $row['grade_level'],
            ], $count);

            return ResultHelper::json(200, 'ok', [
                'mistake_id' => $id,
                'count'      => count($questions),
                'questions'  => $questions,
            ]);

        } catch (\Exception $e) {
            Yii::error('AI生成类似题失败: ' . $e->getMessage(), __METHOD__);
            return ResultHelper::json(500, 'AI生成失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取解题思路（重新生成）
     * 当用户对原解题思路不清晰时，调用此接口获取更详细的解析
     *
     * GET /v1/tutor/mistake/get-solution?id=XX
     */
    public function actionGetSolution()
    {
        $id = (int) Yii::$app->request->get('id', 0);

        if ($id <= 0) {
            return ResultHelper::json(422, '请提供错题 ID');
        }

        $db = Yii::$app->db;
        $tableName = 'rf_addon_tutor_mistake';

        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(404, '错题记录不存在');
        }

        $row = $db->createCommand(
            "SELECT * FROM {$tableName} WHERE id = :id LIMIT 1",
            [':id' => $id]
        )->queryOne();

        if (!$row) {
            return ResultHelper::json(404, '错题记录不存在');
        }

        try {
            $service = new QianfanService();
            $solution = $service->generateSolution([
                'question_content' => $row['question_content'],
                'correct_answer'   => $row['correct_answer'],
                'student_answer'   => $row['student_answer'],
                'reason'           => $row['reason'],
                'subject'          => $row['subject'],
                'grade_level'      => $row['grade_level'],
            ]);

            return ResultHelper::json(200, 'ok', [
                'mistake_id' => $id,
                'solution'   => $solution,
            ]);

        } catch (\Exception $e) {
            Yii::error('获取解题思路失败: ' . $e->getMessage(), __METHOD__);
            return ResultHelper::json(500, '获取解题思路失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取学生错题统计
     */
    public function actionStats()
    {
        $studentId = (int) Yii::$app->request->get('student_id', 0);
        
        // 如果没有传 student_id，尝试从 token 自动获取
        if ($studentId <= 0) {
            $studentId = $this->getStudentIdFromToken();
        }
        
        $db = Yii::$app->db;
        $tableName = 'rf_addon_tutor_mistake';
        
        if ($db->getTableSchema($tableName) === null) {
            return ResultHelper::json(200, 'ok', [
                'total' => 0,
                'mastered' => 0,
                'pending' => 0,
                'by_subject' => [],
            ]);
        }

        $wherePart = $studentId > 0 ? 'student_id = :sid' : '1=1';
        $params = $studentId > 0 ? [':sid' => $studentId] : [];

        // 总体统计
        $total = (int) $db->createCommand("SELECT COUNT(*) FROM {$tableName} WHERE {$wherePart}", $params)->queryScalar();
        $mastered = (int) $db->createCommand("SELECT COUNT(*) FROM {$tableName} WHERE mastered = 1 AND {$wherePart}", $params)->queryScalar();
        $pending = $total - $mastered;

        // 按科目统计
        $bySubject = $db->createCommand("
            SELECT subject, COUNT(*) as count, SUM(CASE WHEN mastered = 1 THEN 1 ELSE 0 END) as mastered
            FROM {$tableName}
            WHERE {$wherePart}
            GROUP BY subject
        ", $params)->queryAll();

        $subjectStats = [];
        $subjectMap = [
            'chinese' => '语文', 'math' => '数学', 'english' => '英语',
            'physics' => '物理', 'chemistry' => '化学', 'biology' => '生物',
            'history' => '历史', 'geography' => '地理', 'politics' => '政治',
        ];
        foreach ($bySubject as $row) {
            $subjectStats[] = [
                'subject' => $row['subject'],
                'subject_name' => $subjectMap[$row['subject']] ?? $row['subject'],
                'total' => (int)$row['count'],
                'mastered' => (int)$row['mastered'],
                'pending' => (int)$row['count'] - (int)$row['mastered'],
            ];
        }

        return ResultHelper::json(200, 'ok', [
            'total' => $total,
            'mastered' => $mastered,
            'pending' => $pending,
            'by_subject' => $subjectStats,
        ]);
    }
    
    /**
     * 从 Token 获取学生 ID
     * 
     * @return int
     */
    private function getStudentIdFromToken()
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
            
            // 查询 token 表获取用户信息
            $row = Yii::$app->db->createCommand(
                "SELECT member_id, `group` FROM rf_member_access_token WHERE token = :token AND status = 1 LIMIT 1"
            )->bindParam(':token', $token)->queryOne();
            
            if ($row && $row['group'] === 'student') {
                return (int)$row['member_id'];
            }
        } catch (\Exception $e) {
            Yii::warning('获取学生ID失败: ' . $e->getMessage(), 'tutor');
        }
        return 0;
    }
}
