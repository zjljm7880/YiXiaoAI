# Implementation Plan: Weeemake 传感器优化系统

## Overview

本实现计划将 Weeemake 传感器系统从单用户共享账户模式升级为多用户隔离系统，并通过数据库缓存机制显著提升性能。实现将分为数据库层、业务逻辑层和表现层三个主要阶段，每个阶段都包含相应的测试任务。

## Tasks

- [ ] 1. 数据库迁移和模型创建
  - [x] 1.1 创建数据库迁移文件
    - 创建 `m{timestamp}_create_weeemake_tables.php` 迁移文件
    - 定义三个表：weeemake_credential, weeemake_sensor_config, weeemake_cache
    - 设置适当的索引和外键约束
    - 添加默认数据（为现有用户创建默认配置）
    - _Requirements: 6.1, 6.2, 6.3, 6.4, 6.5, 6.6, 6.7_

  - [x] 1.2 创建 WeeemakeCredential 模型
    - 创建 `frontend/models/WeeemakeCredential.php`
    - 实现验证规则（必填字段、唯一性约束）
    - 实现 `findByMemberId()` 静态方法
    - 实现 `setEncryptedSecret()` 和 `getDecryptedSecret()` 方法
    - 实现 `validate()` 方法验证凭证有效性
    - _Requirements: 3.2, 3.3, 3.4_

  - [ ] 1.3 编写 WeeemakeCredential 模型的属性测试
    - **Property 6**: 用户凭证独立存储
    - **Property 7**: 凭证验证后保存
    - **Property 8**: Secret 加密存储
    - **Validates: Requirements 3.2, 3.3, 3.4**

  - [ ] 1.4 创建 WeeemakeSensorConfig 模型
    - 创建 `frontend/models/WeeemakeSensorConfig.php`
    - 定义传感器类型常量
    - 实现验证规则（必填字段、类型白名单、唯一性约束）
    - 实现 `findAllByMemberId()` 和 `findByMemberIdAndTag()` 方法
    - 实现 `getSensorTypes()` 和 `getSensorTypeName()` 静态方法
    - _Requirements: 4.1, 4.2, 4.3, 4.7_

  - [ ] 1.5 编写 WeeemakeSensorConfig 模型的属性测试
    - **Property 10**: 传感器配置 CRUD 完整性
    - **Property 11**: 传感器配置必填字段验证
    - **Property 12**: 传感器类型白名单验证
    - **Property 14**: 传感器配置排序
    - **Validates: Requirements 4.1, 4.2, 4.3, 4.4, 4.5, 4.7**

  - [ ] 1.6 创建 WeeemakeCache 模型
    - 创建 `frontend/models/WeeemakeCache.php`
    - 实现 `getValid()` 方法（检查过期时间）
    - 实现 `getValidBatch()` 方法（批量获取）
    - 实现 `set()` 方法（使用 ON DUPLICATE KEY UPDATE）
    - 实现 `delete()` 和 `cleanExpired()` 方法
    - _Requirements: 1.1, 1.2, 1.3, 1.4, 2.1, 2.4_

  - [ ] 1.7 编写 WeeemakeCache 模型的属性测试
    - **Property 2**: 缓存独立过期
    - **Property 4**: 批量缓存查询优化
    - **Property 5**: 批量获取时间戳记录
    - **Property 17**: 缓存数据用户隔离
    - **Validates: Requirements 1.4, 1.5, 2.1, 2.4, 5.5**

- [ ] 2. Checkpoint - 数据库层验证
  - 运行数据库迁移，确保所有表创建成功
  - 运行模型测试，确保所有测试通过
  - 如有问题请向用户询问

- [ ] 3. 缓存服务和业务逻辑层
  - [ ] 3.1 创建 CacheService 组件
    - 创建 `frontend/services/CacheService.php`
    - 实现 `getValue()` 方法（单个传感器数据获取）
    - 实现 `getValues()` 方法（批量传感器数据获取）
    - 实现 `invalidate()` 和 `invalidateAll()` 方法
    - 实现 `getStats()` 方法（缓存统计）
    - 添加错误处理和降级逻辑
    - 添加日志记录（缓存命中/未命中、API 调用时间）
    - _Requirements: 1.1, 1.2, 1.3, 1.5, 1.6, 2.1, 10.4, 10.5, 12.1, 12.4, 12.5_

  - [ ] 3.2 编写 CacheService 的属性测试
    - **Property 1**: 缓存优先策略
    - **Property 3**: 控制操作清除缓存
    - **Property 23**: 缓存失败降级处理
    - **Property 24**: 错误日志记录
    - **Property 26**: API 调用响应时间记录
    - **Property 27**: 缓存命中日志标记
    - **Property 28**: 用户 API 调用计数
    - **Validates: Requirements 1.1, 1.2, 1.3, 1.6, 10.4, 10.5, 12.1, 12.4, 12.5**

  - [ ] 3.3 更新 TinyWebDB 模型
    - 修改 `frontend/models/TinyWebDB.php`
    - 添加 `withCredential()` 静态工厂方法
    - 移除 `getAllWeeemakeData()` 方法（由 CacheService 替代）
    - 保持 `getValue()` 和 `storeValue()` 方法不变
    - _Requirements: 11.5_

  - [ ] 3.4 编写 TinyWebDB 更新的单元测试
    - 测试 `withCredential()` 方法正确设置凭证
    - 测试向后兼容性（现有方法仍然工作）
    - _Requirements: 11.5_

- [ ] 4. Checkpoint - 业务逻辑层验证
  - 运行 CacheService 测试，确保缓存逻辑正确
  - 验证降级处理和错误日志记录
  - 如有问题请向用户询问

- [ ] 5. 控制器更新和访问控制
  - [ ] 5.1 更新 WeeemakeController 基础设置
    - 修改 `frontend/controllers/WeeemakeController.php`
    - 添加 `behaviors()` 方法配置访问控制（仅登录用户）
    - 添加私有方法 `getUserCredential()` 获取当前用户凭证
    - 添加私有方法 `getUserSensorConfigs()` 获取当前用户传感器配置
    - _Requirements: 5.6_

  - [ ] 5.2 重构 actionIndex() 方法
    - 检查用户是否配置凭证，未配置则重定向
    - 检查用户是否有传感器配置，没有则重定向
    - 使用 CacheService 获取传感器数据
    - 传递传感器配置和数据到视图
    - _Requirements: 3.5, 5.1, 5.2_

  - [ ] 5.3 重构 actionGetData() 方法
    - 验证用户凭证存在
    - 使用 CacheService 批量获取数据
    - 返回 JSON 格式的数据和时间戳
    - _Requirements: 5.2, 9.2, 9.5_

  - [ ] 5.4 重构 actionControl() 方法
    - 验证用户凭证存在
    - 验证用户对传感器的权限
    - 使用用户凭证调用 TinyWebDB API
    - 成功后清除相关缓存
    - 返回操作结果和反馈消息
    - _Requirements: 1.6, 5.3, 5.4, 10.6, 10.7_

  - [ ] 5.5 编写控制器核心功能的属性测试
    - **Property 9**: 未配置凭证的重定向
    - **Property 15**: 用户数据隔离
    - **Property 16**: 操作使用正确的用户凭证
    - **Property 25**: 操作反馈完整性
    - **Validates: Requirements 3.5, 5.1, 5.2, 5.3, 5.4, 10.6, 10.7**

- [ ] 6. 凭证配置功能
  - [ ] 6.1 实现 actionSetupCredential() 方法
    - 创建或加载用户的凭证模型
    - 处理表单提交和验证
    - 保存成功后重定向到传感器配置页面
    - 显示成功/失败消息
    - _Requirements: 3.1, 3.3, 8.1, 8.2, 8.4, 8.5_

  - [ ] 6.2 创建凭证配置视图
    - 创建 `frontend/views/weeemake/setup-credential.php`
    - 显示 user 和 secret 输入框
    - 添加表单验证（客户端和服务器端）
    - 显示已保存的 secret 为掩码形式
    - 添加帮助文本和说明
    - _Requirements: 8.3, 8.7_

  - [ ] 6.3 编写凭证配置的单元测试
    - 测试首次配置流程
    - 测试凭证验证失败的情况
    - 测试 secret 掩码显示
    - _Requirements: 3.1, 3.3, 8.4, 8.7_

- [ ] 7. 传感器配置管理功能
  - [ ] 7.1 实现 actionManageSensors() 方法
    - 获取当前用户的所有传感器配置
    - 按 sort_order 排序
    - 传递配置列表到视图
    - _Requirements: 4.7, 7.1, 7.2_

  - [ ] 7.2 实现 actionEditSensor() 方法
    - 支持添加新传感器和编辑现有传感器
    - 验证用户权限（只能编辑自己的配置）
    - 处理表单提交和验证
    - 保存成功后重定向到管理页面
    - _Requirements: 4.1, 4.2, 4.4, 5.4_

  - [ ] 7.3 实现 actionDeleteSensor() 方法
    - 验证用户权限
    - 删除传感器配置
    - 同时清除相关缓存
    - 显示成功消息
    - _Requirements: 4.5, 4.6_

  - [ ] 7.4 创建传感器管理视图
    - 创建 `frontend/views/weeemake/manage-sensors.php`
    - 显示传感器配置列表（表格形式）
    - 添加"添加传感器"按钮
    - 为每个配置添加"编辑"和"删除"按钮
    - 支持拖拽排序（可选）
    - _Requirements: 7.2, 7.3, 7.4_

  - [ ] 7.5 创建传感器编辑视图
    - 创建 `frontend/views/weeemake/edit-sensor.php`
    - 显示传感器配置表单
    - 提供传感器类型下拉选择
    - 添加表单验证
    - 显示验证错误消息
    - _Requirements: 7.5, 7.6, 7.7_

  - [ ] 7.6 编写传感器配置管理的属性测试
    - **Property 13**: 删除配置同时清除缓存
    - **Property 18**: 配置页面显示用户所有传感器
    - **Validates: Requirements 4.6, 7.2**

- [ ] 8. Checkpoint - 配置功能验证
  - 测试凭证配置流程
  - 测试传感器配置的增删改查
  - 验证权限控制和数据隔离
  - 如有问题请向用户询问

- [ ] 9. 前端视图更新
  - [ ] 9.1 更新传感器数据显示视图
    - 修改 `frontend/views/weeemake/index.php`
    - 根据用户的传感器配置动态显示传感器
    - 使用传感器的 display_name 而不是硬编码名称
    - 根据 sensor_type 显示不同的图标和样式
    - 添加最后更新时间显示
    - _Requirements: 5.1, 9.5_

  - [ ] 9.2 实现 AJAX 自动刷新
    - 添加 JavaScript 代码实现定期刷新
    - 每 5 秒调用 actionGetData() 获取最新数据
    - 更新页面显示而不刷新整个页面
    - 页面卸载时停止刷新
    - 添加加载指示器
    - _Requirements: 9.1, 9.2, 9.3, 9.4, 9.6_

  - [ ] 9.3 添加错误提示和用户反馈
    - 使用 Yii2 的 flash 消息显示成功/失败提示
    - 添加友好的错误消息（API 失败、网络错误等）
    - 添加操作确认对话框（删除传感器等）
    - _Requirements: 10.1, 10.2, 10.3_

  - [ ] 9.4 编写前端功能的单元测试
    - 测试 AJAX 刷新逻辑
    - 测试错误消息显示
    - 测试页面卸载时停止刷新
    - _Requirements: 9.1, 9.4, 9.6, 10.1_

- [ ] 10. 错误处理和日志完善
  - [ ] 10.1 完善 CacheService 错误处理
    - 添加 try-catch 块捕获所有异常
    - 实现降级逻辑（缓存失败时直接调用 API）
    - 记录详细的错误日志
    - _Requirements: 10.4, 10.5_

  - [ ] 10.2 完善 Controller 错误处理
    - 添加统一的异常处理
    - 为不同错误类型返回友好消息
    - 记录用户操作日志
    - _Requirements: 10.1, 10.2, 10.3, 10.5_

  - [ ] 10.3 配置日志系统
    - 在 `common/config/main.php` 中配置日志目标
    - 为 weeemake 模块创建独立的日志文件
    - 配置日志轮转和清理
    - _Requirements: 10.5_

  - [ ] 10.4 编写错误处理的属性测试
    - **Property 22**: API 失败显示友好错误
    - **Validates: Requirements 10.1**

- [ ] 11. 数据迁移和向后兼容
  - [ ] 11.1 创建数据迁移脚本
    - 为现有用户创建默认凭证（使用共享账户）
    - 为现有用户创建默认传感器配置
    - 迁移现有的传感器数据到新结构
    - _Requirements: 11.3, 11.4_

  - [ ] 11.2 添加向后兼容性支持
    - 保持 actionGetTag() 方法不变（如果有外部调用）
    - 确保现有的 API 接口继续工作
    - 添加兼容性测试
    - _Requirements: 11.1, 11.2_

  - [ ] 11.3 编写向后兼容性测试
    - 测试现有 API 接口仍然工作
    - 测试数据迁移的正确性
    - _Requirements: 11.1, 11.2, 11.3, 11.4_

- [ ] 12. 性能监控和优化
  - [ ] 12.1 添加性能监控代码
    - 在 CacheService 中记录 API 调用响应时间
    - 记录缓存命中率
    - 记录每个用户的 API 调用次数
    - _Requirements: 12.1, 12.2, 12.5_

  - [ ] 12.2 创建性能统计页面（可选）
    - 创建 actionStats() 方法
    - 显示缓存命中率、平均响应时间等指标
    - 仅管理员可访问
    - _Requirements: 12.3_

  - [ ] 12.3 添加缓存清理定时任务
    - 创建 console 命令清理过期缓存
    - 配置 cron 任务定期执行
    - 记录清理日志
    - _Requirements: 数据维护_

  - [ ] 12.4 编写性能测试
    - 测试缓存性能提升（对比有无缓存）
    - 测试批量查询性能
    - 验证性能目标达成（响应时间 <100ms）
    - _Requirements: 性能目标_

- [ ] 13. 最终集成测试和文档
  - [ ] 13.1 运行完整的集成测试
    - 测试完整的用户注册到使用流程
    - 测试多用户并发访问
    - 测试数据隔离和权限控制
    - 测试错误处理和降级逻辑
    - _Requirements: 所有需求_

  - [ ] 13.2 编写端到端测试
    - 使用 Codeception 编写端到端测试
    - 测试完整的用户流程
    - _Requirements: 所有需求_

  - [ ] 13.3 更新用户文档
    - 编写用户使用指南
    - 编写管理员配置指南
    - 更新 API 文档
    - _Requirements: 文档_

  - [ ] 13.4 代码审查和优化
    - 审查代码质量和规范
    - 优化性能瓶颈
    - 添加必要的注释
    - _Requirements: 代码质量_

- [ ] 14. Final Checkpoint - 确保所有测试通过
  - 运行所有单元测试和属性测试
  - 运行集成测试和端到端测试
  - 验证性能指标达标
  - 确认所有需求都已实现
  - 如有问题请向用户询问

## Notes

- 所有任务都是必需的，包括测试任务，以确保全面的质量保证
- 每个任务都引用了具体的需求编号，确保可追溯性
- Checkpoint 任务确保增量验证，及时发现问题
- 属性测试验证通用正确性属性，单元测试验证具体示例和边缘情况
- 建议按顺序执行任务，每个阶段完成后进行 checkpoint 验证
