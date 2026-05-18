<?php

namespace common\models\api;

use Yii;
use yii\db\ActiveRecord;
use yii\web\UnauthorizedHttpException;
use common\enums\StatusEnum;
use common\models\member\Member;
use common\models\rbac\AuthAssignment;
use common\models\base\User;

/**
 * This is the model class for table "{{%api_access_token}}".
 *
 * @property int $id
 * @property int|null $merchant_id 商户ID
 * @property int|null $store_id 店铺ID
 * @property string|null $refresh_token 刷新令牌
 * @property string|null $access_token 授权令牌
 * @property int|null $member_id 用户id
 * @property int|null $member_type 用户类型
 * @property string|null $group 组别
 * @property int|null $status 状态[-1:删除;0:禁用;1启用]
 * @property int|null $created_at 创建时间
 * @property int|null $updated_at 修改时间
 */
class AccessToken extends User
{
    /**
     * {@inheritdoc}
     */
    public static function tableName()
    {
        return '{{%api_access_token}}';
    }

    /**
     * {@inheritdoc}
     */
    public function rules()
    {
        return [
            [['merchant_id', 'member_id', 'store_id', 'member_type', 'status', 'created_at', 'updated_at'], 'integer'],
            [['refresh_token', 'access_token'], 'string', 'max' => 60],
            [['group'], 'string', 'max' => 100],
            [['access_token'], 'unique'],
            [['refresh_token'], 'unique'],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'merchant_id' => '商户ID',
            'store_id' => '店铺ID',
            'refresh_token' => '刷新令牌',
            'access_token' => '授权令牌',
            'member_id' => '用户id',
            'member_type' => '用户类型',
            'group' => '组别',
            'status' => '状态',
            'created_at' => '创建时间',
            'updated_at' => '修改时间',
        ];
    }

    /**
     * @param mixed $token
     * @param null $type
     * @return array|mixed|ActiveRecord|\yii\web\IdentityInterface|null
     * @throws UnauthorizedHttpException
     */
    public static function findIdentityByAccessToken($token, $type = null)
    {
        // 直接查询数据库，不使用缓存服务层
        Yii::info("findIdentityByAccessToken called with token: " . substr($token, 0, 20), __METHOD__);
        
        // 1. 先查 rf_api_access_token（标准 API 令牌）
        $model = self::find()
            ->where(['access_token' => $token, 'status' => StatusEnum::ENABLED])
            ->one();
        
        if ($model) {
            Yii::info("Token found in rf_api_access_token, member_id: " . $model->member_id, __METHOD__);
            return $model;
        }
        
        // 2. 再查 rf_member_access_token（学生/家长/教师登录令牌）
        $row = (new \yii\db\Query())
            ->from('rf_member_access_token')
            ->where(['token' => $token, 'status' => 1])
            ->andWhere(['>', 'expire_time', time()])
            ->one();
        
        if ($row) {
            Yii::info("Token found in rf_member_access_token, member_id: " . $row['member_id'] . ", group: " . $row['group'], __METHOD__);
            // 创建一个临时 identity 对象
            $identity = new static(null);
            $identity->setAttribute('id', $row['id']);
            $identity->setAttribute('member_id', $row['member_id']);
            $identity->setAttribute('member_type', $row['group'] === 'student' ? 1 : ($row['group'] === 'parent' ? 2 : 10));
            return $identity;
        }
        
        Yii::warning("Token not found in DB: " . substr($token, 0, 20), __METHOD__);
        return null;
    }

    /**
     * @param $token
     * @param null $group
     * @return AccessToken|\common\models\base\User|null
     */
    public static function findIdentityByRefreshToken($token, $group = null)
    {
        return static::findOne(['group' => $group, 'refresh_token' => $token, 'status' => StatusEnum::ENABLED]);
    }

    /**
     * 重写 getId() 方法，返回 member_id 而不是主键 id
     * 这样 Yii::$app->user->id 才能正确返回用户ID
     *
     * @return int|mixed|null
     */
    public function getId()
    {
        return $this->member_id;
    }

    /**
     * 关联用户
     *
     * @return \yii\db\ActiveQuery
     */
    public function getMember()
    {
        return $this->hasOne(Member::class, ['id' => 'member_id']);
    }

    /**
     * 关联授权角色
     *
     * @return \yii\db\ActiveQuery
     */
    public function getAssignment()
    {
        return $this->hasOne(AuthAssignment::class, ['user_id' => 'member_id'])->where(['app_id' => Yii::$app->id]);
    }
}
