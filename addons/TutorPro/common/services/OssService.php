<?php

namespace addons\TutorPro\common\services;

use Yii;
use OSS\OssClient;
use OSS\Core\OssException;

/**
 * OSS上传服务
 */
class OssService
{
    /**
     * Bucket配置
     */
    protected $bucket;
    protected $endpoint;
    protected $accessKeyId;
    protected $accessKeySecret;

    public function __construct()
    {
        $this->bucket = getenv('TUTOR_OSS_BUCKET') ?: 'tutor-pro';
        $this->endpoint = getenv('TUTOR_OSS_ENDPOINT') ?: 'oss-cn-hangzhou.aliyuncs.com';
        $this->accessKeyId = getenv('TUTOR_ALIYUN_ACCESS_KEY_ID') ?: '';
        $this->accessKeySecret = getenv('TUTOR_ALIYUN_ACCESS_KEY_SECRET') ?: '';
    }

    /**
     * 检查OSS是否已配置
     */
    public function isConfigured()
    {
        return !empty($this->accessKeyId) && !empty($this->accessKeySecret);
    }

    /**
     * 上传图片
     *
     * @param string $tmpFile 临时文件路径
     * @param string $originalName 原始文件名
     * @return string|null
     */
    public function uploadImage($tmpFile, $originalName)
    {
        try {
            $ossClient = new OssClient(
                getenv('TUTOR_ALIYUN_ACCESS_KEY_ID'),
                getenv('TUTOR_ALIYUN_ACCESS_KEY_SECRET'),
                $this->endpoint
            );

            // 生成唯一文件名
            $extension = pathinfo($originalName, PATHINFO_EXTENSION);
            $object = 'homework/' . date('Ymd') . '/' . uniqid() . '.' . $extension;

            // 上传
            $ossClient->uploadFile($this->bucket, $object, $tmpFile);

            // 返回URL
            return 'https://' . $this->bucket . '.' . $this->endpoint . '/' . $object;
        } catch (OssException $e) {
            Yii::error('OSS上传失败: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * 上传Base64图片
     *
     * @param string $base64Data Base64数据
     * @param string $prefix 前缀
     * @return string|null
     */
    public function uploadBase64Image($base64Data, $prefix = 'homework')
    {
        try {
            $ossClient = new OssClient(
                getenv('TUTOR_ALIYUN_ACCESS_KEY_ID'),
                getenv('TUTOR_ALIYUN_ACCESS_KEY_SECRET'),
                $this->endpoint
            );

            // 解析Base64
            if (preg_match('/^data:image\/(\w+);base64,(.+)$/', $base64Data, $matches)) {
                $extension = $matches[1];
                $data = base64_decode($matches[2]);
            } else {
                $extension = 'png';
                $data = base64_decode($base64Data);
            }

            // 生成文件名
            $object = $prefix . '/' . date('Ymd') . '/' . uniqid() . '.' . $extension;

            // 上传
            $ossClient->putObject($this->bucket, $object, $data);

            return 'https://' . $this->bucket . '.' . $this->endpoint . '/' . $object;
        } catch (OssException $e) {
            Yii::error('OSS上传失败: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * 删除文件
     */
    public function deleteFile($object)
    {
        try {
            $ossClient = new OssClient(
                getenv('TUTOR_ALIYUN_ACCESS_KEY_ID'),
                getenv('TUTOR_ALIYUN_ACCESS_KEY_SECRET'),
                $this->endpoint
            );

            $ossClient->deleteObject($this->bucket, $object);
            return true;
        } catch (OssException $e) {
            Yii::error('OSS删除失败: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 获取签名URL（用于私有访问）
     */
    public function getSignedUrl($object, $timeout = 3600)
    {
        try {
            $ossClient = new OssClient(
                getenv('TUTOR_ALIYUN_ACCESS_KEY_ID'),
                getenv('TUTOR_ALIYUN_ACCESS_KEY_SECRET'),
                $this->endpoint
            );

            return $ossClient->getSignedUrl($this->bucket, $object, $timeout);
        } catch (OssException $e) {
            Yii::error('OSS签名URL生成失败: ' . $e->getMessage());
            return null;
        }
    }
}
