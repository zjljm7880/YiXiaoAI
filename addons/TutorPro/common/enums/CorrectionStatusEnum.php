<?php

namespace addons\TutorPro\common\enums;

use common\enums\BaseEnum;

/**
 * 批改状态枚举
 *
 * Class CorrectionStatusEnum
 * @package addons\TutorPro\common\enums
 */
class CorrectionStatusEnum extends BaseEnum
{
    const PENDING = 0;
    const PROCESSING = 1;
    const COMPLETED = 2;
    const FAILED = 3;

    /**
     * @return array
     */
    public static function getMap()
    {
        return [
            self::PENDING => '待批改',
            self::PROCESSING => '批改中',
            self::COMPLETED => '已完成',
            self::FAILED => '批改失败',
        ];
    }
}
