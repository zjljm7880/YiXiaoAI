<?php
$params = array_merge(
    require __DIR__ . '/../../common/config/params.php',
    require __DIR__ . '/../../common/config/params-local.php',
    require __DIR__ . '/params.php',
    require __DIR__ . '/params-local.php'
);

return [
    'id' => 'api',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'api\controllers',
    'bootstrap' => ['log'],
    'modules' => [
        'v1' => [ // 版本1
            'class' => 'api\modules\v1\Module',
        ],
        'v2' => [ // 版本2
            'class' => 'api\modules\v2\Module',
        ],
    ],
    'components' => [
        'request' => [
            'csrfParam' => '_csrf-api',
            'parsers' => [
                'application/json' => 'yii\web\JsonParser',
                'text/json' => 'yii\web\JsonParser',
            ]
        ],
        'response' => [
            'class' => 'yii\web\Response',
            'as beforeSend' => 'api\behaviors\BeforeSend',
        ],
        'user' => [
            'identityClass' => 'common\models\api\AccessToken',
            'enableAutoLogin' => true,
            'enableSession' => false,// 显示一个HTTP 403 错误而不是跳转到登录界面
            'loginUrl' => null,
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
                    'logFile' => '@runtime/logs/' . date('Y-m/d') . '.log',
                ],
            ],
        ],
        'errorHandler' => [
            'errorAction' => 'message/error',
        ],
        'urlManager' => [
            'class' => 'yii\web\UrlManager',
            // 美化Url,默认不启用。但实际使用中，特别是产品环境，一般都会启用。
            'enablePrettyUrl' => true,
            // 是否启用严格解析，如启用严格解析，要求当前请求应至少匹配1个路由规则，
            // 否则认为是无效路由。
            // 这个选项仅在 enablePrettyUrl 启用后才有效。启用容易出错
            // 注意:如果不需要严格解析路由请直接删除或注释此行代码
            'enableStrictParsing' => false,
            // 是否在URL中显示入口脚本。是对美化功能的进一步补充。
            'showScriptName' => false,
            // 自定义路由规则
            'rules' => [
                // 教案生成相关路由（原有路由保持不变）
                'v1/tutor/lesson-plan/generate' => 'v1/tutor/lesson-plan/generate',
                'v1/tutor/lesson-plan/upload-material' => 'v1/tutor/lesson-plan/upload-material',
                'v1/tutor/lesson-plan/list' => 'v1/tutor/lesson-plan/list',
                'v1/tutor/lesson-plan/detail' => 'v1/tutor/lesson-plan/detail',
                'v1/tutor/lesson-plan/delete' => 'v1/tutor/lesson-plan/delete',
                // 教案路由（映射到 TeacherController）
                'v1/tutor/lesson-plan/generate-ppt' => 'v1/tutor/teacher/generate-ppt',
                'v1/tutor/lesson-plan/refine' => 'v1/tutor/teacher/lesson-plan-refine',
                'v1/tutor/lesson-plan/export' => 'v1/tutor/teacher/lesson-plan-export',
                // 认证相关路由
                'v1/tutor/auth/login' => 'v1/tutor/auth/login',
                'v1/tutor/auth/info' => 'v1/tutor/auth/info',
                'v1/tutor/auth/classes' => 'v1/tutor/auth/classes',
                'v1/tutor/auth/students' => 'v1/tutor/auth/students',
                // 智能组卷
                'v1/tutor/teacher/exam-compose' => 'v1/tutor/teacher/exam-compose',
                'v1/tutor/teacher/exam-list' => 'v1/tutor/teacher/exam-list',
                'v1/tutor/teacher/exam-view' => 'v1/tutor/teacher/exam-view',
                'v1/tutor/teacher/exam-delete' => 'v1/tutor/teacher/exam-delete',
                'v1/tutor/teacher/exam-push' => 'v1/tutor/teacher/exam-push',
                'v1/tutor/teacher/exam-save' => 'v1/tutor/teacher/exam-save',
                // 题目管理
                'v1/tutor/teacher/questions' => 'v1/tutor/teacher/questions',
                'v1/tutor/teacher/question/parse' => 'v1/tutor/teacher/question/parse',
                'v1/tutor/teacher/question/detail' => 'v1/tutor/teacher/teacher/question-detail',
                'v1/tutor/teacher/question/batch-delete' => 'v1/tutor/teacher/teacher/batch-delete',
                'v1/tutor/teacher/questions/<id:\\d+>' => [
                    'class'     => 'yii\rest\UrlRule',
                    'controller' => 'v1/tutor/teacher/teacher',
                    'pluralize' => false,
                ],
                // 学生学习报告
                'v1/tutor/study-report/list' => 'v1/tutor/study-report/list',
                'v1/tutor/study-report/view' => 'v1/tutor/study-report/view',
                'v1/tutor/study-report/generate' => 'v1/tutor/study-report/generate',
                'v1/tutor/study-report/mark-read' => 'v1/tutor/study-report/mark-read',
                // 作业管理
                'v1/tutor/homework/create' => 'v1/tutor/homework/create',
                'v1/tutor/homework/submit' => 'v1/tutor/homework/submit',
                'v1/tutor/homework/list' => 'v1/tutor/homework/list',
                'v1/tutor/homework/detail' => 'v1/tutor/homework/detail',
                'v1/tutor/homework/correction-progress' => 'v1/tutor/homework/correction-progress',
                'v1/tutor/homework/score' => 'v1/tutor/homework/score',
                // AI练习题路由
                'v1/tutor/practice/list' => 'v1/tutor/practice/list',
                'v1/tutor/practice/view/<id:\\d+>' => 'v1/tutor/practice/view',
                'v1/tutor/practice/submit-image' => 'v1/tutor/practice/submit-image',
                'v1/tutor/practice/submit' => 'v1/tutor/practice/submit',
                'v1/tutor/practice/report-view' => 'v1/tutor/practice/report-view',
                'v1/tutor/practice/student-list' => 'v1/tutor/practice/student-list',
            ],
        ],
        /** ------ 队列设置 (API应用) ------ **/
        'queue' => [
            'class' => 'yii\queue\redis\Queue',
            'channel' => 'yii2_queue',
            'as log' => 'yii\queue\LogBehavior',
        ],
    ],
    'as cors' => [
        'class' => \yii\filters\Cors::class,
    ],
    'params' => $params,
];
