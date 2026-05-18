<?php

return [
    'id' => 'tutor-pro-api',
    'name' => '教师辅助系统 API',
    'defaultRoute' => 'v1/correction/index',
    
    // 模块配置
    'modules' => [
        'v1' => [
            'class' => 'addons\TutorPro\api\modules\v1\Module',
        ],
    ],
];
