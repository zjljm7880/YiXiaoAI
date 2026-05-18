<?php

namespace addons\TutorPro\common\enums;

use common\enums\BaseEnum;

/**
 * 科目枚举
 *
 * Class SubjectEnum
 * @package addons\TutorPro\common\enums
 */
class SubjectEnum extends BaseEnum
{
    const MATH = 'math';
    const CHINESE = 'chinese';
    const ENGLISH = 'english';
    const PHYSICS = 'physics';
    const CHEMISTRY = 'chemistry';
    const BIOLOGY = 'biology';
    const HISTORY = 'history';
    const GEOGRAPHY = 'geography';
    const POLITICS = 'politics';

    /**
     * @return array
     */
    public static function getMap()
    {
        return [
            self::MATH => '数学',
            self::CHINESE => '语文',
            self::ENGLISH => '英语',
            self::PHYSICS => '物理',
            self::CHEMISTRY => '化学',
            self::BIOLOGY => '生物',
            self::HISTORY => '历史',
            self::GEOGRAPHY => '地理',
            self::POLITICS => '政治',
        ];
    }
}
