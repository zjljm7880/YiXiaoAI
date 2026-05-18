# 智能作业批改独立服务

## 项目概述

独立的作业批改服务，基于 Python Flask，提供拍照批改 API。

## 技术架构

- **框架**：Flask + SQLAlchemy
- **数据库**：SQLite（轻量级，可切换 MySQL）
- **OCR 服务**：百度 OCR API（correct_edu 作业批改）
- **端口**：5001（避免与主服务 5000 冲突）

## API 接口

### 1. 上传图片批改
```
POST /api/correct
Content-Type: multipart/form-data

参数：
- image: 图片文件
- subject: 科目（math/chinese/english/physics/chemistry）
- grade_level: 年级（1-12）
- student_name: 学生姓名（可选）

返回：
{
  "success": true,
  "task_id": "xxx",
  "status": "completed",
  "summary": {
    "total": 10,
    "correct": 8,
    "wrong": 2,
    "score": 80
  },
  "questions": [
    {
      "num": 1,
      "type": "选择题",
      "stem": "题目内容",
      "student_answer": "A",
      "correct_answer": "B",
      "is_correct": false,
      "reason": "解析..."
    }
  ]
}
```

### 2. 查询任务状态
```
GET /api/task/{task_id}

返回：
{
  "task_id": "xxx",
  "status": "completed|processing|failed",
  "result": {...}
}
```

### 3. 历史记录
```
GET /api/history?page=1&page_size=20

返回：
{
  "list": [...],
  "total": 100,
  "page": 1
}
```

### 4. 健康检查
```
GET /api/health

返回：
{
  "status": "ok",
  "baidu_token": "valid|invalid|missing"
}
```

## 目录结构

```
correction_service/
├── app.py                 # 主应用
├── config.py             # 配置
├── models.py             # 数据库模型
├── services/
│   ├── baidu_ocr.py      # 百度 OCR 服务
│   └── corrector.py      # 批改逻辑
├── routes/
│   └── api.py            # API 路由
├── static/
│   └── uploads/          # 上传文件目录
└── requirements.txt      # 依赖
```

## 百度 OCR correct_edu API

### 创建批改任务
```
POST https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/create_task
access_token: {token}
Content-Type: application/json

Body:
{"image": "base64数据", "only_split": false}
```

### 获取结果
```
POST https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/get_result
access_token: {token}
Content-Type: application/json

Body:
{"task_id": "xxx"}
```

## 运行方式

```bash
cd correction_service
pip install -r requirements.txt
python app.py
```

服务将在 http://0.0.0.0:5001 启动
