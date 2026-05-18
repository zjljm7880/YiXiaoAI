<?php

namespace addons\TutorPro\backend\controllers;

use Yii;
use addons\TutorPro\common\helpers\ConfigHelper;
use addons\TutorPro\common\models\SettingForm;

/**
 * Class SettingController
 * @package addons\TutorPro\backend\controllers
 */
class SettingController extends BaseController
{
    /**
     * 参数设置
     *
     * @return string
     */
    public function actionConfig()
    {
        $model = new SettingForm();
        $configs = ConfigHelper::getAll();
        
        // 加载配置到模型
        if (!empty($configs)) {
            foreach ($configs as $key => $value) {
                if ($model->hasProperty($key)) {
                    $model->$key = $value;
                }
            }
        }
        
        if (Yii::$app->request->isPost) {
            $data = Yii::$app->request->post();
            unset($data['_csrf']);
            
            ConfigHelper::set($data);
            
            return $this->message('保存成功', $this->redirect(['config']));
        }
        
        return $this->render('config', [
            'model' => $model,
            'configs' => $configs,
        ]);
    }

    /**
     * 保存阿里云配置
     *
     * @return mixed
     */
    public function actionAliyun()
    {
        if (Yii::$app->request->isPost) {
            $data = Yii::$app->request->post();
            
            ConfigHelper::set([
                'access_key_id' => $data['access_key_id'] ?? '',
                'access_key_secret' => $data['access_key_secret'] ?? '',
                'workspace_id' => $data['workspace_id'] ?? '',
                'oss_bucket' => $data['oss_bucket'] ?? '',
                'oss_endpoint' => $data['oss_endpoint'] ?? 'oss-cn-hangzhou.aliyuncs.com',
                'dashscope_api_key' => $data['dashscope_api_key'] ?? '',
            ]);
            
            return $this->message('保存成功', $this->redirect(['config']));
        }
        
        return $this->redirect(['config']);
    }

    /**
     * 保存模型配置
     *
     * @return mixed
     */
    public function actionModel()
    {
        if (Yii::$app->request->isPost) {
            $data = Yii::$app->request->post();
            
            ConfigHelper::set([
                'ocr_model' => $data['ocr_model'] ?? 'qwen-vl-ocr-latest',
                'correction_model' => $data['correction_model'] ?? 'qwen3-vl-flash',
                'use_batch_api' => isset($data['use_batch_api']) ? 1 : 0,
            ]);
            
            return $this->message('保存成功', $this->redirect(['config']));
        }
        
        return $this->redirect(['config']);
    }
}
