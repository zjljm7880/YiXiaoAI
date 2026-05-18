# Requirements Document

## Introduction

本文档定义了 Weeemake 传感器数据网页系统的性能优化和多用户功能需求。该系统基于 Yii2 框架，通过 TinyWebDB API 获取和控制传感器数据。当前系统存在性能问题（每次获取数据需要多次 HTTP 请求）且所有用户共享同一个 TinyWebDB 账户。本规范旨在通过缓存机制优化性能，并实现多用户隔离系统。

## Glossary

- **System**: Weeemake 传感器数据网页系统
- **TinyWebDB**: 外部数据存储服务，提供 HTTP API 用于存储和获取传感器数据
- **Sensor**: 传感器，包括温度、湿度、光照、运动检测等设备
- **Tag**: TinyWebDB 中的数据标签，用于标识不同的传感器数据
- **Cache**: 缓存系统，用于临时存储从 TinyWebDB 获取的数据
- **User**: 系统用户，每个用户拥有独立的 TinyWebDB 凭证和传感器配置
- **Credential**: TinyWebDB 访问凭证，包括 user 和 secret
- **Member**: 系统现有的用户实体，存储在 member 表中
- **Sensor_Config**: 用户的传感器配置，定义传感器的标签、名称和类型

## Requirements

### Requirement 1: 数据缓存机制

**User Story:** 作为系统管理员，我希望实现数据缓存机制，以便减少对 TinyWebDB API 的请求频率，提升系统响应速度。

#### Acceptance Criteria

1. WHEN 用户请求传感器数据 THEN THE System SHALL 首先检查缓存中是否存在有效数据
2. WHEN 缓存中存在有效数据（未过期）THEN THE System SHALL 直接返回缓存数据而不调用 TinyWebDB API
3. WHEN 缓存中不存在数据或数据已过期 THEN THE System SHALL 从 TinyWebDB API 获取数据并更新缓存
4. THE System SHALL 为每个传感器标签设置独立的缓存过期时间
5. WHERE 缓存配置可调整，THE System SHALL 允许管理员配置缓存过期时间（默认 30 秒）
6. WHEN 用户执行控制操作（如开关继电器）THEN THE System SHALL 立即清除相关传感器的缓存

### Requirement 2: 批量数据获取优化

**User Story:** 作为开发者，我希望优化数据获取逻辑，以便减少 HTTP 请求次数，降低网络延迟。

#### Acceptance Criteria

1. WHEN 需要获取多个传感器数据 THEN THE System SHALL 尝试在单次缓存查询中获取所有数据
2. WHEN 缓存未命中时 THEN THE System SHALL 批量从 TinyWebDB 获取所需的传感器数据
3. THE System SHALL 使用数据库表存储缓存数据以支持批量查询
4. WHEN 批量获取数据时 THEN THE System SHALL 记录每个标签的获取时间戳

### Requirement 3: 用户 TinyWebDB 凭证管理

**User Story:** 作为用户，我希望配置自己的 TinyWebDB 凭证，以便使用自己的传感器账户而不是共享账户。

#### Acceptance Criteria

1. WHEN 用户首次登录系统 THEN THE System SHALL 提示用户配置 TinyWebDB 凭证
2. THE System SHALL 为每个用户存储独立的 TinyWebDB user 和 secret
3. WHEN 用户更新凭证 THEN THE System SHALL 验证凭证有效性后再保存
4. THE System SHALL 加密存储用户的 TinyWebDB secret
5. WHEN 用户未配置凭证 THEN THE System SHALL 显示配置引导页面而不是传感器数据

### Requirement 4: 用户传感器配置管理

**User Story:** 作为用户，我希望管理自己的传感器列表，以便只显示和控制我关心的传感器。

#### Acceptance Criteria

1. THE System SHALL 允许用户添加新的传感器配置
2. WHEN 添加传感器时 THEN THE System SHALL 要求用户提供传感器标签、显示名称和类型
3. THE System SHALL 支持以下传感器类型：温度、湿度、光照、运动、继电器、灯光、灯带
4. THE System SHALL 允许用户编辑已有传感器的显示名称和类型
5. THE System SHALL 允许用户删除不需要的传感器配置
6. WHEN 用户删除传感器配置 THEN THE System SHALL 同时清除该传感器的缓存数据
7. THE System SHALL 为每个用户的传感器配置设置排序顺序

### Requirement 5: 用户数据隔离

**User Story:** 作为用户，我希望只能看到和控制自己的传感器数据，以便保护数据隐私和安全。

#### Acceptance Criteria

1. WHEN 用户访问传感器数据页面 THEN THE System SHALL 只显示该用户配置的传感器
2. WHEN 用户请求传感器数据 THEN THE System SHALL 使用该用户的 TinyWebDB 凭证
3. WHEN 用户执行控制操作 THEN THE System SHALL 使用该用户的 TinyWebDB 凭证
4. THE System SHALL 确保用户 A 无法访问用户 B 的传感器数据
5. THE System SHALL 确保缓存数据按用户隔离存储
6. WHEN 用户未登录 THEN THE System SHALL 重定向到登录页面

### Requirement 6: 数据库表结构

**User Story:** 作为开发者，我需要设计数据库表结构，以便存储用户凭证、传感器配置和缓存数据。

#### Acceptance Criteria

1. THE System SHALL 创建 weeemake_credential 表存储用户的 TinyWebDB 凭证
2. THE System SHALL 创建 weeemake_sensor_config 表存储用户的传感器配置
3. THE System SHALL 创建 weeemake_cache 表存储传感器数据缓存
4. WHEN 创建表时 THEN THE System SHALL 设置适当的索引以优化查询性能
5. THE System SHALL 在 weeemake_credential 表中包含字段：id, member_id, tinywebdb_user, tinywebdb_secret, status, created_at, updated_at
6. THE System SHALL 在 weeemake_sensor_config 表中包含字段：id, member_id, tag, display_name, sensor_type, sort_order, status, created_at, updated_at
7. THE System SHALL 在 weeemake_cache 表中包含字段：id, member_id, tag, value, cached_at, expires_at

### Requirement 7: 用户界面更新

**User Story:** 作为用户，我希望有友好的界面来管理我的传感器配置，以便轻松添加、编辑和删除传感器。

#### Acceptance Criteria

1. THE System SHALL 提供传感器配置管理页面
2. WHEN 用户访问配置页面 THEN THE System SHALL 显示当前所有传感器配置列表
3. THE System SHALL 在配置页面提供"添加传感器"按钮
4. THE System SHALL 为每个传感器配置提供"编辑"和"删除"操作按钮
5. WHEN 用户点击"添加传感器"THEN THE System SHALL 显示传感器配置表单
6. THE System SHALL 在表单中提供传感器类型的下拉选择
7. WHEN 用户提交表单 THEN THE System SHALL 验证必填字段后保存配置

### Requirement 8: TinyWebDB 凭证配置界面

**User Story:** 作为用户，我希望有简单的界面来配置我的 TinyWebDB 凭证，以便连接到我的传感器账户。

#### Acceptance Criteria

1. THE System SHALL 提供 TinyWebDB 凭证配置页面
2. WHEN 用户首次访问系统 THEN THE System SHALL 自动跳转到凭证配置页面
3. THE System SHALL 在配置页面显示 user 和 secret 输入框
4. WHEN 用户提交凭证 THEN THE System SHALL 验证凭证格式的有效性
5. WHEN 凭证验证通过 THEN THE System SHALL 保存凭证并跳转到传感器数据页面
6. THE System SHALL 在用户设置页面提供修改凭证的入口
7. WHEN 显示已保存的 secret THEN THE System SHALL 以掩码形式显示（如 ****）

### Requirement 9: 异步数据更新

**User Story:** 作为用户，我希望传感器数据能够自动刷新，以便实时查看最新的传感器状态。

#### Acceptance Criteria

1. WHEN 用户打开传感器数据页面 THEN THE System SHALL 自动开始定期刷新数据
2. THE System SHALL 使用 AJAX 请求异步获取最新数据
3. THE System SHALL 每 5 秒自动刷新一次传感器数据
4. WHEN 数据刷新时 THEN THE System SHALL 更新页面显示而不刷新整个页面
5. THE System SHALL 在页面上显示最后更新时间
6. WHEN 用户离开页面 THEN THE System SHALL 停止自动刷新

### Requirement 10: 错误处理和用户反馈

**User Story:** 作为用户，我希望在操作失败时能看到清晰的错误信息，以便了解问题并采取相应措施。

#### Acceptance Criteria

1. WHEN TinyWebDB API 请求失败 THEN THE System SHALL 显示友好的错误消息
2. WHEN 凭证验证失败 THEN THE System SHALL 提示用户检查凭证是否正确
3. WHEN 网络连接失败 THEN THE System SHALL 显示网络错误提示
4. WHEN 缓存操作失败 THEN THE System SHALL 降级到直接调用 TinyWebDB API
5. THE System SHALL 记录所有错误到日志系统
6. WHEN 控制操作成功 THEN THE System SHALL 显示成功提示消息
7. WHEN 控制操作失败 THEN THE System SHALL 显示失败原因

### Requirement 11: 向后兼容性

**User Story:** 作为系统管理员，我希望新功能不破坏现有功能，以便平滑升级系统。

#### Acceptance Criteria

1. THE System SHALL 保持现有的 WeeemakeController API 接口不变
2. WHEN 系统升级后 THEN THE System SHALL 继续支持现有的前端页面
3. THE System SHALL 为现有的共享账户创建默认用户配置
4. WHEN 数据库迁移执行时 THEN THE System SHALL 自动为现有用户创建默认传感器配置
5. THE System SHALL 保持 TinyWebDB 模型的现有方法签名

### Requirement 12: 性能监控

**User Story:** 作为系统管理员，我希望监控系统性能指标，以便评估优化效果。

#### Acceptance Criteria

1. THE System SHALL 记录每次 TinyWebDB API 调用的响应时间
2. THE System SHALL 记录缓存命中率
3. THE System SHALL 提供性能统计页面显示关键指标
4. WHEN 缓存命中时 THEN THE System SHALL 在日志中标记为缓存命中
5. THE System SHALL 记录每个用户的 API 调用次数
