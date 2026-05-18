<?php

namespace frontend\models;

use Yii;
use common\models\base\BaseModel;

/**
 * WeeemakeCredential 模型
 * 
 * 管理用户的 TinyWebDB 访问凭证
 * 
 * @property int $id
 * @property int $member_id 用户ID
 * @property string $tinywebdb_user TinyWebDB用户名
 * @property string $tinywebdb_secret TinyWebDB密钥（加密存储）
 * @property int $status 状态：1启用，0禁用
 * @property int $created_at 创建时间
 * @property int $updated_at 修改时间
 */
class WeeemakeCredential extends BaseModel
{
    /**
     * 状态常量
     */
    const STATUS_DISABLED = 0;
    const STATUS_ENABLED = 1;

    /**
     * 临时存储明文 secret（不保存到数据库）
     * @var string
     */
    private $_plainSecret;

    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%weeemake_credential}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['member_id', 'tinywebdb_user', 'tinywebdb_secret'], 'required'],
            ['member_id', 'integer'],
            ['member_id', 'unique', 'message' => '该用户已配置凭证'],
            ['tinywebdb_user', 'string', 'max' => 100],
            ['tinywebdb_user', 'trim'],
            ['tinywebdb_secret', 'string', 'max' => 255],
            ['status', 'in', 'range' => [self::STATUS_DISABLED, self::STATUS_ENABLED]],
            ['status', 'default', 'value' => self::STATUS_ENABLED],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'member_id' => '用户ID',
            'tinywebdb_user' => 'TinyWebDB 用户名',
            'tinywebdb_secret' => 'TinyWebDB 密钥',
            'status' => '状态',
            'created_at' => '创建时间',
            'updated_at' => '更新时间',
        ];
    }

    /**
     * 根据用户ID查找凭证
     * 
     * @param int $memberId 用户ID
     * @return WeeemakeCredential|null
     */
    public static function findByMemberId($memberId)
    {
        return static::findOne(['member_id' => $memberId, 'status' => self::STATUS_ENABLED]);
    }

    /**
     * 设置加密的 secret
     * 
     * 此方法接收明文密钥，加密后存储到数据库
     * 
     * @param string $secret 明文密钥
     */
    public function setEncryptedSecret($secret)
    {
        if (empty($secret)) {
            return;
        }

        $this->_plainSecret = $secret;
        
        // 使用 Yii2 Security 组件加密
        // 使用应用密钥作为加密密码
        $encryptionKey = $this->getEncryptionKey();
        
        try {
            $this->tinywebdb_secret = Yii::$app->security->encryptByPassword($secret, $encryptionKey);
        } catch (\Exception $e) {
            Yii::error("Failed to encrypt secret: " . $e->getMessage(), 'weeemake');
            throw new \yii\base\Exception('密钥加密失败');
        }
    }

    /**
     * 获取解密后的 secret
     * 
     * @return string 明文密钥
     * @throws \yii\base\Exception 解密失败时抛出异常
     */
    public function getDecryptedSecret()
    {
        // 如果有临时存储的明文，直接返回
        if ($this->_plainSecret !== null) {
            return $this->_plainSecret;
        }

        if (empty($this->tinywebdb_secret)) {
            return '';
        }

        // 使用应用密钥解密
        $encryptionKey = $this->getEncryptionKey();
        
        try {
            return Yii::$app->security->decryptByPassword($this->tinywebdb_secret, $encryptionKey);
        } catch (\Exception $e) {
            Yii::error("Failed to decrypt secret for member_id {$this->member_id}: " . $e->getMessage(), 'weeemake');
            throw new \yii\base\Exception('密钥解密失败');
        }
    }

    /**
     * 获取加密密钥
     * 
     * @return string
     */
    private function getEncryptionKey()
    {
        // 优先使用专用的加密密钥，否则使用系统密钥
        return Yii::$app->params['weeemakeEncryptionKey'] ?? Yii::$app->params['secret_key'] ?? 'default_encryption_key';
    }

    /**
     * 验证凭证是否有效（通过 TinyWebDB API）
     * 
     * 此方法通过实际调用 TinyWebDB API 来验证凭证的有效性
     * 注意：这是一个独立的验证方法，不在模型的 validate() 中自动调用
     * 
     * @return bool 凭证是否有效
     */
    public function validateCredential()
    {
        // 验证凭证是否能够成功调用 TinyWebDB API
        try {
            $tinyWebDB = new TinyWebDB();
            $tinyWebDB->user = $this->tinywebdb_user;
            $tinyWebDB->secret = $this->getDecryptedSecret();
            
            // 尝试获取一个测试标签来验证凭证
            // 使用一个不太可能存在的标签，避免影响实际数据
            $testTag = '_credential_validation_test_' . time();
            $result = $tinyWebDB->getValue($testTag);
            
            // 如果没有抛出异常，说明凭证有效（即使返回 false 也表示 API 调用成功）
            return true;
        } catch (\Exception $e) {
            Yii::error("Credential validation failed for member_id {$this->member_id}: " . $e->getMessage(), 'weeemake');
            $this->addError('tinywebdb_user', '凭证验证失败，请检查用户名和密钥是否正确');
            return false;
        }
    }

    /**
     * 在保存前处理
     * 
     * @param bool $insert 是否为插入操作
     * @return bool
     */
    public function beforeSave($insert)
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }

        // 如果有新的明文密钥，进行加密
        if ($this->_plainSecret !== null && !empty($this->_plainSecret)) {
            $this->setEncryptedSecret($this->_plainSecret);
        }

        return true;
    }

    /**
     * 获取掩码显示的 secret
     * 
     * 用于在界面上显示，隐藏真实密钥
     * 
     * @return string 掩码形式的密钥
     */
    public function getMaskedSecret()
    {
        if (empty($this->tinywebdb_secret)) {
            return '';
        }
        
        return '********';
    }
}
