<?php

namespace addons\TutorPro;

use Yii;
use common\interfaces\AddonWidget;

/**
 * 升级
 *
 * Class Upgrade
 * @package addons\TutorPro
 */
class Upgrade implements AddonWidget
{
    /**
     * @param $addon
     * @return mixed|void
     */
    public function run($addon)
    {
        return true;
    }
}
