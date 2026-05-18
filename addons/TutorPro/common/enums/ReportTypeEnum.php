<?php

namespace addons\TutorPro\common\enums;

use common\enums\BaseEnum;

/**
 * 报告类型枚举
 *
 * Class ReportTypeEnum
 * @package addons\TutorPro\common\enums
 */
class ReportTypeEnum extends BaseEnum
{
    const DAILY = 'daily';
    const WEEKLY = 'weekly';
    const MONTHLY = 'monthly';

    /**
     * @return array
     */
    public static function getMap()
    {
        return [
            self::DAILY => '日报',
            self::WEEKLY => '周报',
            self::MONTHLY => '月报',
        ];
    }
}
