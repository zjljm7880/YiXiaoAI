<?php

namespace addons\TutorPro\common\components;

use Yii;
use common\interfaces\AddonWidget;

/**
 * Class Bootstrap
 * @package addons\TutorPro\common\components
 */
class Bootstrap implements AddonWidget
{
    /**
     * @param $addon
     * @return mixed|void
     */
    public function run($addon)
    {
        // 插件初始化逻辑
        // 如果不需要特殊初始化，可以留空
    }
}
