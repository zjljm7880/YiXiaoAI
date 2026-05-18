<?php

namespace api\modules\v1\controllers\tutor;

use api\controllers\OnAuthController;
use Yii;
use common\helpers\ResultHelper;
use common\models\member\Member;

/**
 * 学生档案 API（旧系统，兼容使用）
 *
 * Class StudentProfileController
 * @package api\modules\v1\controllers\tutor
 */
class StudentProfileController extends OnAuthController
{
    public $modelClass = '';

    /**
     * 不用登录验证的方法
     */
    protected $authOptional = ['index', 'view', 'search'];

    /**
     * 获取学生列表（支持按姓名/班级/年级筛选）
     *
     * GET /v1/tutor/student-profile/index
     * GET /v1/tutor/student-profile/index?keyword=张&grade_level=3&class_name=三年二班&page=1&pageSize=20
     */
    public function actionIndex()
    {
        $keyword    = Yii::$app->request->get('keyword', '');
        $gradeLevel = Yii::$app->request->get('grade_level', '');
        $className  = Yii::$app->request->get('class_name', '');
        $page       = (int) Yii::$app->request->get('page', 1);
        $pageSize   = min((int) Yii::$app->request->get('pageSize', 20), 100);
        $offset     = ($page - 1) * $pageSize;

        // 从 rf_addon_tutor_student_profile 关联 rf_member 查询
        $db = Yii::$app->db;

        $where  = ['AND', ['sp.status' => 1]];
        $params = [];

        if ($keyword !== '') {
            $where[] = ['OR',
                ['LIKE', 'sp.realname', $keyword],
                ['LIKE', 'm.nickname', $keyword],
                ['LIKE', 'sp.student_no', $keyword],
            ];
        }
        if ($gradeLevel !== '') {
            $where[] = ['sp.grade_level' => (int) $gradeLevel];
        }
        if ($className !== '') {
            $where[] = ['LIKE', 'sp.class_name', $className];
        }

        // 先检查表是否存在（首次部署可能还没执行 SQL）
        $tableExists = $db->getTableSchema('rf_addon_tutor_student_profile') !== null;

        if (!$tableExists) {
            // 表不存在时返回空列表（提示管理员先执行迁移SQL）
            return ResultHelper::json(200, '学生档案表未初始化，请先执行 add_student_teacher.sql', [
                'list'       => [],
                'pagination' => ['page' => $page, 'pageSize' => $pageSize, 'total' => 0],
                'hint'       => '请在 phpMyAdmin 执行 addons/TutorPro/sql/add_student_teacher.sql',
            ]);
        }

        $query = $db->createCommand('
            SELECT sp.id, sp.member_id, sp.student_no,
                   COALESCE(NULLIF(sp.realname,""), m.realname, m.nickname) AS name,
                   sp.grade_level, sp.class_name, sp.school, sp.parent_mobile,
                   COALESCE(NULLIF(sp.avatar,""), m.head_portrait, "") AS avatar,
                   sp.remark
            FROM rf_addon_tutor_student_profile sp
            LEFT JOIN rf_member m ON m.id = sp.member_id
            WHERE sp.status = 1
              ' . ($keyword !== '' ? 'AND (sp.realname LIKE :kw OR m.nickname LIKE :kw OR sp.student_no LIKE :kw)' : '') . '
              ' . ($gradeLevel !== '' ? 'AND sp.grade_level = :grade' : '') . '
              ' . ($className !== '' ? 'AND sp.class_name LIKE :cls' : '') . '
            ORDER BY sp.grade_level ASC, sp.class_name ASC, sp.student_no ASC
            LIMIT :limit OFFSET :offset
        ', array_merge(
            $keyword !== '' ? [':kw' => "%{$keyword}%"] : [],
            $gradeLevel !== '' ? [':grade' => (int) $gradeLevel] : [],
            $className !== '' ? [':cls' => "%{$className}%"] : [],
            [':limit' => $pageSize, ':offset' => $offset]
        ))->queryAll();

        // 总数
        $total = (int) $db->createCommand('
            SELECT COUNT(*) FROM rf_addon_tutor_student_profile sp
            LEFT JOIN rf_member m ON m.id = sp.member_id
            WHERE sp.status = 1
              ' . ($keyword !== '' ? 'AND (sp.realname LIKE :kw OR m.nickname LIKE :kw OR sp.student_no LIKE :kw)' : '') . '
              ' . ($gradeLevel !== '' ? 'AND sp.grade_level = :grade' : '') . '
              ' . ($className !== '' ? 'AND sp.class_name LIKE :cls' : '') . '
        ', array_merge(
            $keyword !== '' ? [':kw' => "%{$keyword}%"] : [],
            $gradeLevel !== '' ? [':grade' => (int) $gradeLevel] : [],
            $className !== '' ? [':cls' => "%{$className}%"] : []
        ))->queryScalar();

        return ResultHelper::json(200, 'ok', [
            'list'       => $query,
            'pagination' => [
                'page'     => $page,
                'pageSize' => $pageSize,
                'total'    => $total,
            ],
        ]);
    }

    /**
     * 快速搜索（用于弹窗下拉，最多返回10条）
     *
     * GET /v1/tutor/student-profile/search?keyword=张
     */
    public function actionSearch()
    {
        $keyword = trim(Yii::$app->request->get('keyword', ''));

        if (strlen($keyword) < 1) {
            return ResultHelper::json(200, 'ok', ['list' => []]);
        }

        $db          = Yii::$app->db;
        $tableExists = $db->getTableSchema('rf_addon_tutor_student_profile') !== null;

        if (!$tableExists) {
            return ResultHelper::json(200, 'ok', ['list' => []]);
        }

        $list = $db->createCommand('
            SELECT sp.member_id AS id,
                   sp.student_no,
                   COALESCE(NULLIF(sp.realname,""), m.realname, m.nickname) AS name,
                   sp.grade_level, sp.class_name,
                   COALESCE(NULLIF(sp.avatar,""), m.head_portrait, "") AS avatar
            FROM rf_addon_tutor_student_profile sp
            LEFT JOIN rf_member m ON m.id = sp.member_id
            WHERE sp.status = 1
              AND (sp.realname LIKE :kw OR m.nickname LIKE :kw OR sp.student_no LIKE :kw)
            ORDER BY sp.grade_level ASC, sp.student_no ASC
            LIMIT 10
        ', [':kw' => "%{$keyword}%"])->queryAll();

        return ResultHelper::json(200, 'ok', ['list' => $list]);
    }

    /**
     * 获取学生详情
     *
     * GET /v1/tutor/student-profile/view?id=1
     */
    public function actionView($id)
    {
        $db          = Yii::$app->db;
        $tableExists = $db->getTableSchema('rf_addon_tutor_student_profile') !== null;

        if (!$tableExists) {
            return ResultHelper::json(404, '学生档案表未初始化');
        }

        $info = $db->createCommand('
            SELECT sp.*,
                   COALESCE(NULLIF(sp.realname,""), m.realname, m.nickname) AS display_name,
                   m.mobile, m.email,
                   COALESCE(NULLIF(sp.avatar,""), m.head_portrait, "") AS avatar
            FROM rf_addon_tutor_student_profile sp
            LEFT JOIN rf_member m ON m.id = sp.member_id
            WHERE sp.member_id = :id AND sp.status = 1
            LIMIT 1
        ', [':id' => (int) $id])->queryOne();

        if (!$info) {
            return ResultHelper::json(404, '学生不存在');
        }

        return ResultHelper::json(200, 'ok', $info);
    }
}
