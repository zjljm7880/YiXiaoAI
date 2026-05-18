# Design Document: Weeemake 传感器优化系统

## Overview

本设计文档描述了 Weeemake 传感器数据网页系统的性能优化和多用户功能的技术实现方案。系统基于 Yii2 框架，采用 MVC 架构模式。

### 设计目标

1. **性能优化**：通过数据库缓存机制将平均响应时间从 ~3-5 秒（9 个传感器 × 300-500ms/请求）降低到 <100ms
2. **多用户隔离**：实现用户级别的数据隔离，每个用户使用独立的 TinyWebDB 凭证
3. **可扩展性**：支持用户自定义传感器配置，便于添加新的传感器类型
4. **向后兼容**：保持现有 API 接口不变，确保平滑升级

### 核心策略

- **缓存优先策略**：优先从数据库缓存读取，缓存未命中或过期时才调用 TinyWebDB API
- **用户上下文**：所有数据操作都在用户上下文中执行，确保数据隔离
- **异步更新**：前端使用 AJAX 定期轮询更新数据，提供实时体验
- **降级处理**：缓存失败时自动降级到直接 API 调用，确保系统可用性

## Architecture

### 系统架构图

```mermaid
graph TB
    User[用户浏览器] -->|HTTP Request| Controller[WeeemakeController]
    Controller -->|获取用户凭证| CredentialModel[WeeemakeCredential Model]
    Controller -->|获取传感器配置| ConfigModel[WeeemakeSensorConfig Model]
    Controller -->|读取/写入数据| CacheService[CacheService]
    
    CacheService -->|缓存命中| CacheModel[WeeemakeCache Model]
    CacheService -->|缓存未命中| TinyWebDB[TinyWebDB Model]
    TinyWebDB -->|HTTP API| ExternalAPI[TinyWebDB API]
    
    CacheModel -->|读写| Database[(MySQL Database)]
    CredentialModel -->|读写| Database
    ConfigModel -->|读写| Database
    
    Controller -->|渲染视图| View[View Templates]
    View -->|HTML Response| User
```

### 分层架构

**表现层（Presentation Layer）**
- `WeeemakeController`: 处理 HTTP 请求，协调业务逻辑
- View 模板：渲染用户界面

**业务逻辑层（Business Logic Layer）**
- `CacheService`: 缓存管理服务，实现缓存策略
- `TinyWebDB`: TinyWebDB API 客户端，封装外部 API 调用

**数据访问层（Data Access Layer）**
- `WeeemakeCredential`: 用户凭证模型
- `WeeemakeSensorConfig`: 传感器配置模型
- `WeeemakeCache`: 缓存数据模型

### 数据流

**读取传感器数据流程：**
1. 用户请求传感器数据
2. Controller 验证用户登录状态
3. Controller 获取用户的 TinyWebDB 凭证
4. Controller 获取用户的传感器配置列表
5. CacheService 检查缓存是否有效
6. 如果缓存有效，返回缓存数据
7. 如果缓存无效，调用 TinyWebDB API 获取数据
8. 更新缓存并返回数据

**控制传感器流程：**
1. 用户发送控制命令（如开关继电器）
2. Controller 验证用户权限
3. Controller 使用用户凭证调用 TinyWebDB API
4. 清除相关传感器的缓存
5. 返回操作结果

## Components and Interfaces

### 1. CacheService 组件

**职责**：管理传感器数据缓存，实现缓存策略

**接口定义：**

```php
class CacheService
{
    /**
     * 获取单个传感器数据（带缓存）
     * @param int $memberId 用户ID
     * @param string $tag 传感器标签
     * @param WeeemakeCredential $credential 用户凭证
     * @param int $ttl 缓存过期时间（秒），默认30秒
     * @return mixed 传感器数据
     */
    public function getValue($memberId, $tag, $credential, $ttl = 30);

    /**
     * 批量获取传感器数据（带缓存）
     * @param int $memberId 用户ID
     * @param array $tags 传感器标签数组
     * @param WeeemakeCredential $credential 用户凭证
     * @param int $ttl 缓存过期时间（秒）
     * @return array 传感器数据数组，键为标签
     */
    public function getValues($memberId, array $tags, $credential, $ttl = 30);

    /**
     * 清除指定传感器的缓存
     * @param int $memberId 用户ID
     * @param string $tag 传感器标签
     * @return bool 是否成功
     */
    public function invalidate($memberId, $tag);

    /**
     * 清除用户的所有缓存
     * @param int $memberId 用户ID
     * @return bool 是否成功
     */
    public function invalidateAll($memberId);

    /**
     * 获取缓存统计信息
     * @param int $memberId 用户ID
     * @return array 统计信息（命中率、总请求数等）
     */
    public function getStats($memberId);
}
```

**实现策略：**
- 使用数据库表 `weeemake_cache` 存储缓存数据
- 每条缓存记录包含：member_id, tag, value, cached_at, expires_at
- 查询时先检查 `expires_at > NOW()`，如果有效则返回缓存
- 缓存未命中时调用 TinyWebDB API 并存储结果
- 使用 `ON DUPLICATE KEY UPDATE` 实现缓存更新

### 2. WeeemakeCredential 模型

**职责**：管理用户的 TinyWebDB 访问凭证

**数据库表结构：**
```sql
CREATE TABLE `weeemake_credential` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `member_id` INT(11) NOT NULL COMMENT '用户ID',
  `tinywebdb_user` VARCHAR(100) NOT NULL COMMENT 'TinyWebDB用户名',
  `tinywebdb_secret` VARCHAR(255) NOT NULL COMMENT 'TinyWebDB密钥（加密存储）',
  `status` TINYINT(4) DEFAULT 1 COMMENT '状态：1启用，0禁用',
  `created_at` INT(10) UNSIGNED DEFAULT 0,
  `updated_at` INT(10) UNSIGNED DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_member_id` (`member_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Weeemake TinyWebDB凭证表';
```

**接口定义：**

```php
class WeeemakeCredential extends ActiveRecord
{
    /**
     * 获取用户的凭证
     * @param int $memberId 用户ID
     * @return WeeemakeCredential|null
     */
    public static function findByMemberId($memberId);

    /**
     * 验证凭证是否有效
     * @return bool
     */
    public function validate();

    /**
     * 获取解密后的 secret
     * @return string
     */
    public function getDecryptedSecret();

    /**
     * 设置加密的 secret
     * @param string $secret 明文密钥
     */
    public function setEncryptedSecret($secret);
}
```

**安全考虑：**
- 使用 Yii2 的 `Security::encryptByPassword()` 加密存储 secret
- 读取时使用 `Security::decryptByPassword()` 解密
- 加密密钥存储在配置文件中，不提交到版本控制

### 3. WeeemakeSensorConfig 模型

**职责**：管理用户的传感器配置

**数据库表结构：**
```sql
CREATE TABLE `weeemake_sensor_config` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `member_id` INT(11) NOT NULL COMMENT '用户ID',
  `tag` VARCHAR(100) NOT NULL COMMENT '传感器标签',
  `display_name` VARCHAR(100) NOT NULL COMMENT '显示名称',
  `sensor_type` VARCHAR(50) NOT NULL COMMENT '传感器类型',
  `sort_order` INT(11) DEFAULT 0 COMMENT '排序顺序',
  `status` TINYINT(4) DEFAULT 1 COMMENT '状态：1启用，0禁用',
  `created_at` INT(10) UNSIGNED DEFAULT 0,
  `updated_at` INT(10) UNSIGNED DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_member_tag` (`member_id`, `tag`),
  KEY `idx_member_sort` (`member_id`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Weeemake传感器配置表';
```

**接口定义：**

```php
class WeeemakeSensorConfig extends ActiveRecord
{
    // 传感器类型常量
    const TYPE_TEMPERATURE = 'temperature';
    const TYPE_HUMIDITY = 'humidity';
    const TYPE_LIGHT = 'light';
    const TYPE_MOTION = 'motion';
    const TYPE_RELAY = 'relay';
    const TYPE_LIGHT_BULB = 'light_bulb';
    const TYPE_LED_STRIP = 'led_strip';

    /**
     * 获取用户的所有传感器配置
     * @param int $memberId 用户ID
     * @return WeeemakeSensorConfig[]
     */
    public static function findAllByMemberId($memberId);

    /**
     * 获取用户的特定传感器配置
     * @param int $memberId 用户ID
     * @param string $tag 传感器标签
     * @return WeeemakeSensorConfig|null
     */
    public static function findByMemberIdAndTag($memberId, $tag);

    /**
     * 获取所有支持的传感器类型
     * @return array
     */
    public static function getSensorTypes();

    /**
     * 获取传感器类型的显示名称
     * @param string $type 传感器类型
     * @return string
     */
    public static function getSensorTypeName($type);
}
```

### 4. WeeemakeCache 模型

**职责**：存储和管理缓存数据

**数据库表结构：**
```sql
CREATE TABLE `weeemake_cache` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `member_id` INT(11) NOT NULL COMMENT '用户ID',
  `tag` VARCHAR(100) NOT NULL COMMENT '传感器标签',
  `value` TEXT COMMENT '缓存的数据值',
  `cached_at` INT(10) UNSIGNED NOT NULL COMMENT '缓存时间',
  `expires_at` INT(10) UNSIGNED NOT NULL COMMENT '过期时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_member_tag` (`member_id`, `tag`),
  KEY `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Weeemake数据缓存表';
```

**接口定义：**

```php
class WeeemakeCache extends ActiveRecord
{
    /**
     * 获取有效的缓存数据
     * @param int $memberId 用户ID
     * @param string $tag 传感器标签
     * @return mixed|null 缓存数据或null
     */
    public static function getValid($memberId, $tag);

    /**
     * 批量获取有效的缓存数据
     * @param int $memberId 用户ID
     * @param array $tags 传感器标签数组
     * @return array 键为标签的数组
     */
    public static function getValidBatch($memberId, array $tags);

    /**
     * 设置缓存数据
     * @param int $memberId 用户ID
     * @param string $tag 传感器标签
     * @param mixed $value 数据值
     * @param int $ttl 过期时间（秒）
     * @return bool
     */
    public static function set($memberId, $tag, $value, $ttl);

    /**
     * 删除缓存
     * @param int $memberId 用户ID
     * @param string $tag 传感器标签
     * @return bool
     */
    public static function delete($memberId, $tag);

    /**
     * 清理过期缓存
     * @return int 清理的记录数
     */
    public static function cleanExpired();
}
```

### 5. TinyWebDB 模型更新

**更新现有模型以支持用户凭证：**

```php
class TinyWebDB extends Model
{
    public $serviceUrl = 'http://tinywebdb.appinventor.space/api';
    public $user;
    public $secret;

    /**
     * 使用凭证初始化
     * @param WeeemakeCredential $credential
     * @return TinyWebDB
     */
    public static function withCredential($credential)
    {
        $model = new self();
        $model->user = $credential->tinywebdb_user;
        $model->secret = $credential->getDecryptedSecret();
        return $model;
    }

    // 保持现有的 getValue() 和 storeValue() 方法不变
    // 移除 getAllWeeemakeData() 方法（由 CacheService 替代）
}
```

### 6. WeeemakeController 更新

**更新控制器以支持多用户和缓存：**

```php
class WeeemakeController extends Controller
{
    /**
     * 确保用户已登录
     */
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    [
                        'allow' => true,
                        'roles' => ['@'], // 仅登录用户
                    ],
                ],
            ],
        ];
    }

    /**
     * 显示传感器数据页面
     */
    public function actionIndex()
    {
        $memberId = Yii::$app->user->id;
        
        // 检查用户是否配置了凭证
        $credential = WeeemakeCredential::findByMemberId($memberId);
        if (!$credential) {
            return $this->redirect(['setup-credential']);
        }

        // 获取用户的传感器配置
        $sensorConfigs = WeeemakeSensorConfig::findAllByMemberId($memberId);
        if (empty($sensorConfigs)) {
            return $this->redirect(['setup-sensors']);
        }

        // 获取传感器数据（通过缓存）
        $cacheService = new CacheService();
        $tags = ArrayHelper::getColumn($sensorConfigs, 'tag');
        $data = $cacheService->getValues($memberId, $tags, $credential);

        return $this->render('index', [
            'sensorConfigs' => $sensorConfigs,
            'data' => $data,
        ]);
    }

    /**
     * AJAX 获取最新数据
     */
    public function actionGetData()
    {
        $memberId = Yii::$app->user->id;
        $credential = WeeemakeCredential::findByMemberId($memberId);
        
        if (!$credential) {
            return Json::encode(['success' => false, 'message' => '未配置凭证']);
        }

        $sensorConfigs = WeeemakeSensorConfig::findAllByMemberId($memberId);
        $cacheService = new CacheService();
        $tags = ArrayHelper::getColumn($sensorConfigs, 'tag');
        $data = $cacheService->getValues($memberId, $tags, $credential);

        return Json::encode([
            'success' => true,
            'data' => $data,
            'timestamp' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * 控制传感器
     */
    public function actionControl()
    {
        $memberId = Yii::$app->user->id;
        $tag = $this->request->get('tag');
        $value = $this->request->get('value');

        $credential = WeeemakeCredential::findByMemberId($memberId);
        if (!$credential) {
            return Json::encode(['success' => false, 'message' => '未配置凭证']);
        }

        // 验证用户是否有权限控制此传感器
        $config = WeeemakeSensorConfig::findByMemberIdAndTag($memberId, $tag);
        if (!$config) {
            return Json::encode(['success' => false, 'message' => '无权限']);
        }

        $tinyWebDB = TinyWebDB::withCredential($credential);
        $result = $tinyWebDB->storeValue($tag, $value);

        // 清除缓存
        if ($result) {
            $cacheService = new CacheService();
            $cacheService->invalidate($memberId, $tag);
        }

        return Json::encode([
            'success' => $result,
            'message' => $result ? '控制成功' : '控制失败',
        ]);
    }

    /**
     * 配置 TinyWebDB 凭证
     */
    public function actionSetupCredential()
    {
        $memberId = Yii::$app->user->id;
        $model = WeeemakeCredential::findByMemberId($memberId) ?? new WeeemakeCredential();
        $model->member_id = $memberId;

        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', '凭证配置成功');
            return $this->redirect(['setup-sensors']);
        }

        return $this->render('setup-credential', ['model' => $model]);
    }

    /**
     * 管理传感器配置
     */
    public function actionManageSensors()
    {
        $memberId = Yii::$app->user->id;
        $configs = WeeemakeSensorConfig::findAllByMemberId($memberId);

        return $this->render('manage-sensors', ['configs' => $configs]);
    }

    /**
     * 添加/编辑传感器配置
     */
    public function actionEditSensor($id = null)
    {
        $memberId = Yii::$app->user->id;
        
        if ($id) {
            $model = WeeemakeSensorConfig::findOne(['id' => $id, 'member_id' => $memberId]);
            if (!$model) {
                throw new NotFoundHttpException('传感器配置不存在');
            }
        } else {
            $model = new WeeemakeSensorConfig();
            $model->member_id = $memberId;
        }

        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', '保存成功');
            return $this->redirect(['manage-sensors']);
        }

        return $this->render('edit-sensor', ['model' => $model]);
    }

    /**
     * 删除传感器配置
     */
    public function actionDeleteSensor($id)
    {
        $memberId = Yii::$app->user->id;
        $model = WeeemakeSensorConfig::findOne(['id' => $id, 'member_id' => $memberId]);
        
        if ($model) {
            $tag = $model->tag;
            $model->delete();
            
            // 清除缓存
            $cacheService = new CacheService();
            $cacheService->invalidate($memberId, $tag);
            
            Yii::$app->session->setFlash('success', '删除成功');
        }

        return $this->redirect(['manage-sensors']);
    }
}
```

## Data Models

### 实体关系图

```mermaid
erDiagram
    MEMBER ||--o| WEEEMAKE_CREDENTIAL : has
    MEMBER ||--o{ WEEEMAKE_SENSOR_CONFIG : has
    MEMBER ||--o{ WEEEMAKE_CACHE : has
    
    MEMBER {
        int id PK
        string username
        string password_hash
        int status
    }
    
    WEEEMAKE_CREDENTIAL {
        int id PK
        int member_id FK
        string tinywebdb_user
        string tinywebdb_secret
        int status
        int created_at
        int updated_at
    }
    
    WEEEMAKE_SENSOR_CONFIG {
        int id PK
        int member_id FK
        string tag
        string display_name
        string sensor_type
        int sort_order
        int status
        int created_at
        int updated_at
    }
    
    WEEEMAKE_CACHE {
        int id PK
        int member_id FK
        string tag
        text value
        int cached_at
        int expires_at
    }
```

### 数据模型说明

**WeeemakeCredential（凭证模型）**
- 每个用户只有一条凭证记录（member_id 唯一索引）
- tinywebdb_secret 字段加密存储
- status 字段用于启用/禁用凭证

**WeeemakeSensorConfig（传感器配置模型）**
- 每个用户可以有多个传感器配置
- (member_id, tag) 组合唯一，防止重复配置
- sort_order 用于控制显示顺序
- sensor_type 使用预定义常量

**WeeemakeCache（缓存模型）**
- 每个用户的每个传感器标签只有一条缓存记录
- expires_at 用于判断缓存是否过期
- value 字段存储 JSON 编码的数据
- 定期清理过期缓存（通过 cron 任务）

### 数据验证规则

**WeeemakeCredential 验证：**
```php
public function rules()
{
    return [
        [['member_id', 'tinywebdb_user', 'tinywebdb_secret'], 'required'],
        ['member_id', 'integer'],
        ['tinywebdb_user', 'string', 'max' => 100],
        ['tinywebdb_secret', 'string', 'max' => 255],
        ['status', 'in', 'range' => [0, 1]],
        ['member_id', 'unique'],
    ];
}
```

**WeeemakeSensorConfig 验证：**
```php
public function rules()
{
    return [
        [['member_id', 'tag', 'display_name', 'sensor_type'], 'required'],
        ['member_id', 'integer'],
        ['tag', 'string', 'max' => 100],
        ['display_name', 'string', 'max' => 100],
        ['sensor_type', 'in', 'range' => array_keys(self::getSensorTypes())],
        ['sort_order', 'integer', 'min' => 0],
        ['status', 'in', 'range' => [0, 1]],
        [['member_id', 'tag'], 'unique', 'targetAttribute' => ['member_id', 'tag']],
    ];
}
```

## Correctness Properties

*属性（Property）是系统在所有有效执行中应该保持为真的特征或行为——本质上是关于系统应该做什么的形式化陈述。属性作为人类可读规范和机器可验证正确性保证之间的桥梁。*

### Property 1: 缓存优先策略

*对于任何*用户的传感器数据请求，系统应该首先检查缓存，只有当缓存不存在或已过期时才调用 TinyWebDB API。

**Validates: Requirements 1.1, 1.2, 1.3**

### Property 2: 缓存独立过期

*对于任何*传感器标签，系统应该为其设置独立的缓存过期时间，不同标签的缓存可以有不同的 TTL 值。

**Validates: Requirements 1.4, 1.5**

### Property 3: 控制操作清除缓存

*对于任何*用户执行的控制操作（如开关继电器），系统应该立即清除该传感器的缓存，确保下次读取获得最新状态。

**Validates: Requirements 1.6**

### Property 4: 批量缓存查询优化

*对于任何*需要获取多个传感器数据的请求，系统应该在单次数据库查询中获取所有缓存数据，而不是为每个传感器执行单独的查询。

**Validates: Requirements 2.1**

### Property 5: 批量获取时间戳记录

*对于任何*批量获取的传感器数据，每个标签都应该有独立的 cached_at 时间戳记录。

**Validates: Requirements 2.4**

### Property 6: 用户凭证独立存储

*对于任何*两个不同的用户，他们的 TinyWebDB 凭证应该独立存储，一个用户的凭证变更不应影响其他用户。

**Validates: Requirements 3.2**

### Property 7: 凭证验证后保存

*对于任何*凭证更新操作，系统应该先验证凭证的有效性，只有验证通过后才保存到数据库。

**Validates: Requirements 3.3, 8.4**

### Property 8: Secret 加密存储

*对于任何*存储到数据库的 TinyWebDB secret，都应该以加密形式存储，数据库中不应存在明文 secret。

**Validates: Requirements 3.4**

### Property 9: 未配置凭证的重定向

*对于任何*未配置 TinyWebDB 凭证的用户，当他们访问传感器数据页面时，系统应该重定向到凭证配置页面。

**Validates: Requirements 3.5**

### Property 10: 传感器配置 CRUD 完整性

*对于任何*用户的传感器配置，系统应该支持完整的 CRUD 操作（创建、读取、更新、删除），且每个操作都应该正确执行。

**Validates: Requirements 4.1, 4.4, 4.5**

### Property 11: 传感器配置必填字段验证

*对于任何*传感器配置的创建或更新操作，如果缺少必填字段（tag、display_name、sensor_type），系统应该拒绝保存并返回验证错误。

**Validates: Requirements 4.2**

### Property 12: 传感器类型白名单验证

*对于任何*传感器配置，如果 sensor_type 不在预定义的类型列表中（温度、湿度、光照、运动、继电器、灯光、灯带），系统应该拒绝保存。

**Validates: Requirements 4.3**

### Property 13: 删除配置同时清除缓存

*对于任何*传感器配置的删除操作，系统应该同时清除该传感器的所有缓存数据。

**Validates: Requirements 4.6**

### Property 14: 传感器配置排序

*对于任何*用户的传感器配置列表，系统应该按照 sort_order 字段排序返回，确保用户自定义的显示顺序。

**Validates: Requirements 4.7**

### Property 15: 用户数据隔离

*对于任何*用户，他们只能访问和操作自己的传感器配置和数据，不能访问其他用户的数据。

**Validates: Requirements 5.1, 5.4**

### Property 16: 操作使用正确的用户凭证

*对于任何*数据请求或控制操作，系统应该使用执行操作的用户的 TinyWebDB 凭证，而不是其他用户的凭证。

**Validates: Requirements 5.2, 5.3**

### Property 17: 缓存数据用户隔离

*对于任何*缓存记录，都应该关联到特定的用户（member_id），确保缓存数据按用户隔离存储。

**Validates: Requirements 5.5**

### Property 18: 配置页面显示用户所有传感器

*对于任何*用户访问传感器配置页面，页面应该显示该用户的所有传感器配置，不多不少。

**Validates: Requirements 7.2**

### Property 19: Secret 掩码显示

*对于任何*已保存的 TinyWebDB secret 的显示，系统应该以掩码形式（如 ****）显示，而不是明文。

**Validates: Requirements 8.7**

### Property 20: AJAX 数据更新不刷新页面

*对于任何*数据刷新操作，系统应该使用 AJAX 更新页面内容，而不是重新加载整个页面。

**Validates: Requirements 9.4**

### Property 21: 显示最后更新时间

*对于任何*数据更新操作，系统应该在页面上显示最后更新的时间戳。

**Validates: Requirements 9.5**

### Property 22: API 失败显示友好错误

*对于任何*TinyWebDB API 请求失败，系统应该向用户显示友好的错误消息，而不是技术性的错误堆栈。

**Validates: Requirements 10.1**

### Property 23: 缓存失败降级处理

*对于任何*缓存操作失败，系统应该能够降级到直接调用 TinyWebDB API，确保系统继续可用。

**Validates: Requirements 10.4**

### Property 24: 错误日志记录

*对于任何*系统错误（API 失败、缓存失败、验证失败等），系统都应该记录到日志系统中。

**Validates: Requirements 10.5**

### Property 25: 操作反馈完整性

*对于任何*控制操作，无论成功还是失败，系统都应该向用户显示相应的反馈消息。

**Validates: Requirements 10.6, 10.7**

### Property 26: API 调用响应时间记录

*对于任何*TinyWebDB API 调用，系统应该记录其响应时间到日志或监控系统中。

**Validates: Requirements 12.1**

### Property 27: 缓存命中日志标记

*对于任何*缓存命中的情况，系统应该在日志中明确标记为缓存命中，以便统计缓存命中率。

**Validates: Requirements 12.4**

### Property 28: 用户 API 调用计数

*对于任何*API 调用，系统应该记录发起调用的用户 ID，以便统计每个用户的 API 使用情况。

**Validates: Requirements 12.5**

## Error Handling

### 错误分类

**1. 外部 API 错误**
- TinyWebDB API 不可用（网络错误、服务器错误）
- API 返回错误响应（认证失败、参数错误）
- API 响应超时

**处理策略：**
```php
try {
    $response = $curl->get($this->serviceUrl);
    if ($curl->responseCode != 200) {
        Yii::error("TinyWebDB API error: " . $curl->responseCode, 'weeemake');
        throw new \Exception("无法连接到传感器服务，请稍后重试");
    }
} catch (\Exception $e) {
    Yii::error("TinyWebDB API exception: " . $e->getMessage(), 'weeemake');
    throw new \yii\web\ServerErrorHttpException("传感器服务暂时不可用");
}
```

**2. 缓存错误**
- 数据库连接失败
- 缓存读写失败
- 缓存数据损坏

**处理策略：**
```php
public function getValue($memberId, $tag, $credential, $ttl = 30)
{
    try {
        // 尝试从缓存获取
        $cached = WeeemakeCache::getValid($memberId, $tag);
        if ($cached !== null) {
            Yii::info("Cache hit for {$tag}", 'weeemake');
            return $cached;
        }
    } catch (\Exception $e) {
        // 缓存失败，记录日志但不中断流程
        Yii::warning("Cache read failed: " . $e->getMessage(), 'weeemake');
    }
    
    // 降级到直接 API 调用
    $tinyWebDB = TinyWebDB::withCredential($credential);
    $value = $tinyWebDB->getValue($tag);
    
    // 尝试更新缓存（失败不影响返回）
    try {
        WeeemakeCache::set($memberId, $tag, $value, $ttl);
    } catch (\Exception $e) {
        Yii::warning("Cache write failed: " . $e->getMessage(), 'weeemake');
    }
    
    return $value;
}
```

**3. 验证错误**
- 用户输入无效
- 凭证格式错误
- 传感器配置重复

**处理策略：**
```php
if (!$model->validate()) {
    return $this->render('edit-sensor', [
        'model' => $model,
        'errors' => $model->getErrors(),
    ]);
}
```

**4. 权限错误**
- 用户未登录
- 用户访问其他用户的数据
- 用户未配置凭证

**处理策略：**
```php
// 在 Controller 的 behaviors() 中配置访问控制
public function behaviors()
{
    return [
        'access' => [
            'class' => AccessControl::class,
            'rules' => [
                [
                    'allow' => true,
                    'roles' => ['@'],
                ],
            ],
            'denyCallback' => function ($rule, $action) {
                throw new \yii\web\ForbiddenHttpException('您没有权限访问此页面');
            },
        ],
    ];
}

// 在操作中验证数据所有权
$config = WeeemakeSensorConfig::findOne([
    'id' => $id,
    'member_id' => Yii::$app->user->id
]);
if (!$config) {
    throw new NotFoundHttpException('传感器配置不存在或您没有权限访问');
}
```

### 错误日志

所有错误都应该记录到 Yii2 的日志系统中，使用不同的日志级别：

- `Yii::error()`: 严重错误，需要立即处理
- `Yii::warning()`: 警告，系统可以继续运行但需要关注
- `Yii::info()`: 信息性日志，用于调试和监控

日志配置示例：
```php
'log' => [
    'targets' => [
        [
            'class' => 'yii\log\FileTarget',
            'levels' => ['error', 'warning'],
            'categories' => ['weeemake'],
            'logFile' => '@runtime/logs/weeemake.log',
        ],
    ],
],
```

## Testing Strategy

### 测试方法

本系统采用**双重测试策略**，结合单元测试和属性测试，确保全面的代码覆盖和正确性验证：

- **单元测试**：验证特定示例、边缘情况和错误条件
- **属性测试**：验证跨所有输入的通用属性
- 两者互补且都是必需的：单元测试捕获具体的 bug，属性测试验证一般正确性

### 属性测试配置

**测试库选择：** 使用 [PHP-QuickCheck](https://github.com/steos/php-quickcheck) 进行属性测试

**配置要求：**
- 每个属性测试最少运行 100 次迭代（由于随机化）
- 每个属性测试必须引用其设计文档中的属性
- 标签格式：`@property Feature: weeemake-sensor-optimization, Property {number}: {property_text}`

**安装：**
```bash
composer require --dev steos/quickcheck
```

### 测试用例示例

**1. 缓存优先策略测试（Property 1）**

```php
/**
 * @property Feature: weeemake-sensor-optimization, Property 1: 缓存优先策略
 */
public function testCachePriorityStrategy()
{
    $this->quickCheck(
        forAll(
            [Generator::ints(), Generator::strings(), Generator::ints()],
            function ($memberId, $tag, $ttl) {
                // 设置缓存
                WeeemakeCache::set($memberId, $tag, 'cached_value', $ttl);
                
                // Mock TinyWebDB API
                $apiMock = $this->createMock(TinyWebDB::class);
                $apiMock->expects($this->never())->method('getValue');
                
                // 获取数据
                $cacheService = new CacheService();
                $value = $cacheService->getValue($memberId, $tag, $credential, $ttl);
                
                // 验证返回缓存值
                return $value === 'cached_value';
            }
        ),
        ['numTests' => 100]
    );
}
```

**2. 用户数据隔离测试（Property 15）**

```php
/**
 * @property Feature: weeemake-sensor-optimization, Property 15: 用户数据隔离
 */
public function testUserDataIsolation()
{
    $this->quickCheck(
        forAll(
            [Generator::ints(), Generator::ints(), Generator::strings()],
            function ($userId1, $userId2, $tag) {
                // 确保两个用户ID不同
                if ($userId1 === $userId2) {
                    return true; // 跳过相同用户的情况
                }
                
                // 用户1创建传感器配置
                $config1 = new WeeemakeSensorConfig();
                $config1->member_id = $userId1;
                $config1->tag = $tag;
                $config1->display_name = 'Test Sensor';
                $config1->sensor_type = 'temperature';
                $config1->save();
                
                // 用户2尝试访问用户1的配置
                $config2 = WeeemakeSensorConfig::findOne([
                    'member_id' => $userId2,
                    'tag' => $tag
                ]);
                
                // 验证用户2无法访问用户1的配置
                return $config2 === null;
            }
        ),
        ['numTests' => 100]
    );
}
```

**3. Secret 加密存储测试（Property 8）**

```php
/**
 * @property Feature: weeemake-sensor-optimization, Property 8: Secret 加密存储
 */
public function testSecretEncryption()
{
    $this->quickCheck(
        forAll(
            [Generator::ints(), Generator::strings(), Generator::strings()],
            function ($memberId, $user, $secret) {
                // 创建凭证
                $credential = new WeeemakeCredential();
                $credential->member_id = $memberId;
                $credential->tinywebdb_user = $user;
                $credential->setEncryptedSecret($secret);
                $credential->save();
                
                // 从数据库读取
                $saved = WeeemakeCredential::findOne($credential->id);
                
                // 验证数据库中的secret不是明文
                $dbSecret = $saved->getAttribute('tinywebdb_secret');
                $isEncrypted = $dbSecret !== $secret;
                
                // 验证解密后能得到原始值
                $decrypted = $saved->getDecryptedSecret();
                $canDecrypt = $decrypted === $secret;
                
                return $isEncrypted && $canDecrypt;
            }
        ),
        ['numTests' => 100]
    );
}
```

### 单元测试示例

**1. 凭证验证失败测试**

```php
public function testCredentialValidationFailure()
{
    $credential = new WeeemakeCredential();
    $credential->member_id = 1;
    $credential->tinywebdb_user = 'invalid_user';
    $credential->tinywebdb_secret = 'wrong_secret';
    
    $this->assertFalse($credential->validate());
}
```

**2. 未登录用户重定向测试**

```php
public function testUnauthenticatedUserRedirect()
{
    Yii::$app->user->logout();
    
    $response = $this->get(['weeemake/index']);
    
    $this->assertRedirect(['site/login']);
}
```

**3. 缓存过期测试**

```php
public function testCacheExpiration()
{
    $memberId = 1;
    $tag = 'temperature';
    $ttl = 1; // 1秒过期
    
    // 设置缓存
    WeeemakeCache::set($memberId, $tag, '25.5', $ttl);
    
    // 立即读取应该命中
    $value1 = WeeemakeCache::getValid($memberId, $tag);
    $this->assertEquals('25.5', $value1);
    
    // 等待过期
    sleep(2);
    
    // 再次读取应该返回null
    $value2 = WeeemakeCache::getValid($memberId, $tag);
    $this->assertNull($value2);
}
```

### 集成测试

**1. 完整数据流测试**

```php
public function testCompleteDataFlow()
{
    // 1. 创建用户和凭证
    $user = $this->createTestUser();
    $credential = $this->createTestCredential($user->id);
    
    // 2. 创建传感器配置
    $config = $this->createTestSensorConfig($user->id, 'temperature');
    
    // 3. 模拟 TinyWebDB API
    $this->mockTinyWebDBApi('temperature', '25.5');
    
    // 4. 请求数据（应该调用 API 并缓存）
    $response1 = $this->actingAs($user)->get(['weeemake/get-data']);
    $this->assertSuccess($response1);
    $this->assertEquals('25.5', $response1['data']['temperature']);
    
    // 5. 再次请求（应该从缓存读取）
    $response2 = $this->actingAs($user)->get(['weeemake/get-data']);
    $this->assertSuccess($response2);
    $this->assertEquals('25.5', $response2['data']['temperature']);
    
    // 6. 验证 API 只被调用一次
    $this->assertApiCallCount(1);
}
```

### 性能测试

**1. 缓存性能对比测试**

```php
public function testCachePerformanceImprovement()
{
    $memberId = 1;
    $tags = ['temperature', 'humidity', 'light', 'motion', 'relay1', 'relay2'];
    
    // 测试无缓存的性能
    $start1 = microtime(true);
    foreach ($tags as $tag) {
        $this->callTinyWebDBApi($tag);
    }
    $timeWithoutCache = microtime(true) - $start1;
    
    // 设置缓存
    foreach ($tags as $tag) {
        WeeemakeCache::set($memberId, $tag, 'test_value', 30);
    }
    
    // 测试有缓存的性能
    $start2 = microtime(true);
    $cacheService = new CacheService();
    $cacheService->getValues($memberId, $tags, $credential);
    $timeWithCache = microtime(true) - $start2;
    
    // 验证缓存至少提升 10 倍性能
    $this->assertGreaterThan($timeWithCache * 10, $timeWithoutCache);
}
```

### 测试覆盖率目标

- **代码覆盖率**：≥ 80%
- **分支覆盖率**：≥ 70%
- **关键路径覆盖率**：100%（缓存逻辑、数据隔离、错误处理）

### 持续集成

所有测试应该在 CI/CD 流程中自动运行：

```yaml
# .github/workflows/test.yml
name: Tests

on: [push, pull_request]

jobs:
  test:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v2
      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: '7.4'
      - name: Install dependencies
        run: composer install
      - name: Run tests
        run: vendor/bin/phpunit --coverage-text
```

