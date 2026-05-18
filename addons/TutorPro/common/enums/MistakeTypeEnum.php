<?php

namespace addons\TutorPro\common\enums;

use common\enums\BaseEnum;

/**
 * 错误类型枚举
 *
 * Class MistakeTypeEnum
 * @package addons\TutorPro\common\enums
 */
class MistakeTypeEnum extends BaseEnum
{
    const CALCULATION = 'calculation';
    const CONCEPT = 'concept';
    const READING = 'reading';
    const CARELESS = 'careless';
    const OTHER = 'other';

    /**
     * @return array
     */
    public static function getMap()
    {
        return [
            self::CALCULATION => '计算错误',
            self::CONCEPT => '概念错误',
            self::READING => '审题错误',
            self::CARELESS => '粗心大意',
            self::OTHER => '其他错误',
        ];
    }
}
