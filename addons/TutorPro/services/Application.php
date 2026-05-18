<?php

namespace addons\TutorPro\services;

use common\services\BaseApplication;

/**
 * Class Application
 * @package addons\TutorPro\services
 */
class Application extends BaseApplication
{
    /**
     * @var string 模型路径
     */
    public $modelPath = '@addons/TutorPro/common/models';

    /**
     * @var string 视图路径
     */
    public $viewPath = '@addons/TutorPro/backend/views';

    /**
     * @var string 控制器路径
     */
    public $controllerNamespace = 'addons\TutorPro\backend\controllers';

    /**
     * 获取服务
     *
     * @return array
     */
    public function getServices()
    {
        return [
            'correction' => CorrectionService::class,
            'aligenie' => \addons\TutorPro\common\services\AligenieService::class,
            'oss' => \addons\TutorPro\common\services\OssService::class,
        ];
    }
}
