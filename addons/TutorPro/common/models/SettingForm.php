<?php

namespace addons\TutorPro\common\models;

use Yii;
use yii\base\Model;

/**
 * Class SettingForm
 * @package addons\TutorPro\common\models
 */
class SettingForm extends Model
{
    public $app_name;
    public $default_subject;
    public $default_grade;
    public $auto_generate_report;
    public $enable_voice;
    
    public $access_key_id;
    public $access_key_secret;
    public $workspace_id;
    public $oss_bucket;
    public $oss_endpoint;
    public $dashscope_api_key;
    
    public $ocr_model;
    public $correction_model;
    public $use_batch_api;

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['app_name'], 'string', 'max' => 50],
            [['default_subject'], 'string', 'max' => 20],
            [['default_grade'], 'string', 'max' => 20],
            [['auto_generate_report', 'enable_voice'], 'in', 'range' => [0, 1]],
            [['use_batch_api'], 'in', 'range' => [0, 1]],
            [['access_key_id', 'access_key_secret', 'dashscope_api_key'], 'string', 'max' => 100],
            [['workspace_id', 'oss_bucket'], 'string', 'max' => 50],
            [['oss_endpoint'], 'string', 'max' => 100],
            [['ocr_model', 'correction_model'], 'string', 'max' => 50],
        ];
    }

    /**
     * @return array
     */
    public function attributeLabels()
    {
        return [
            'app_name' => '应用名称',
            'default_subject' => '默认科目',
            'default_grade' => '默认年级',
            'auto_generate_report' => '自动生成报告',
            'enable_voice' => '启用语音播报',
            'access_key_id' => 'AccessKey ID',
            'access_key_secret' => 'AccessKey Secret',
            'workspace_id' => 'Workspace ID',
            'oss_bucket' => 'OSS Bucket',
            'oss_endpoint' => 'OSS Endpoint',
            'dashscope_api_key' => 'DashScope API Key',
            'ocr_model' => 'OCR模型',
            'correction_model' => '批改模型',
            'use_batch_api' => '使用批量API',
        ];
    }
}
