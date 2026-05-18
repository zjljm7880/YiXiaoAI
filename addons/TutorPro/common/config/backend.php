<?php

return [

    // ----------------------- 参数配置 ----------------------- //
    'config' => [
        'menu' => [
            'location' => 'addons',
            'icon' => 'fa fa-graduation-cap',
        ],
        'modules' => [
        ],
    ],

    // ----------------------- 菜单配置 ----------------------- //

    'menu' => [
        // === 管理员菜单 ===
        [
            'title' => '教师管理',
            'name' => 'teacher/index',
            'icon' => 'fa fa-chalkboard-teacher',
        ],
        [
            'title' => '科目管理',
            'name' => 'subject/index',
            'icon' => 'fa fa-book-open',
        ],
        [
            'title' => '班级管理',
            'name' => 'class/index',
            'icon' => 'fa fa-users',
        ],
        // === 教师端菜单 ===
        [
            'title' => '作业批改',
            'name' => 'correction/index',
            'icon' => 'fa fa-camera'
        ],
        [
            'title' => '错题管理',
            'name' => 'mistake/index',
            'icon' => 'fa fa-exclamation-triangle'
        ],
        [
            'title' => '个性化练习',
            'name' => 'exercise/index',
            'icon' => 'fa fa-brain',
            'child' => [
                [
                    'title' => '生成练习',
                    'name' => 'exercise/create',
                ],
                [
                    'title' => '练习记录',
                    'name' => 'exercise/index',
                ],
            ],
        ],

        [
            'title' => '学生报告',
            'name' => 'report/index',
            'icon' => 'fa fa-chart-pie',
        ],
        // === 系统 ===
        [
            'title' => '参数设置',
            'name' => 'setting/config',
            'icon' => 'fa fa-cog',
        ],
        [
            'title' => 'API测试',
            'name' => 'setting/test-api',
            'icon' => 'fa fa-plug',
        ],
    ],

    // ----------------------- 权限配置 ----------------------- //

    'authItem' => [
        [
            'title' => '所有权限',
            'name' => '*',
        ],
    ],
];
