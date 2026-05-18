"""
智能作业批改独立服务 - 配置文件
"""

import os

# 基础配置
BASE_DIR = os.path.dirname(os.path.abspath(__file__))

# Flask 配置
SECRET_KEY = os.environ.get('SECRET_KEY', 'correction-service-secret-key-2024')
DEBUG = os.environ.get('DEBUG', 'True').lower() == 'true'

# 服务端口
PORT = int(os.environ.get('PORT', 5001))

# 数据库配置（使用 SQLite）
DATABASE_URI = os.environ.get(
    'DATABASE_URI',
    f'sqlite:///{os.path.join(BASE_DIR, "correction.db")}'
)

# 文件上传配置
UPLOAD_FOLDER = os.path.join(BASE_DIR, 'static', 'uploads')
MAX_CONTENT_LENGTH = 16 * 1024 * 1024  # 16MB
ALLOWED_EXTENSIONS = {'png', 'jpg', 'jpeg', 'gif', 'bmp', 'webp'}

# 百度 OCR 配置
BAIDU_OCR = {
    'app_id': os.environ.get('BAIDU_APP_ID', '7649374'),
    'api_key': os.environ.get('BAIDU_API_KEY', 'f8QLVzfvDK5qQKM4cFr29r1R'),
    'secret_key': os.environ.get('BAIDU_SECRET_KEY', 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi'),
    'token_cache_file': os.path.join(BASE_DIR, '.baidu_token_cache'),
}

# Token 缓存时间（秒）
BAIDU_TOKEN_EXPIRE_SECONDS = 30 * 24 * 60 * 60  # 30天

# 科目映射
SUBJECT_MAP = {
    'math': '数学',
    'chinese': '语文',
    'english': '英语',
    'physics': '物理',
    'chemistry': '化学',
    'biology': '生物',
    'history': '历史',
    'geography': '地理',
    'politics': '政治',
}

# 题目类型映射
QUESTION_TYPE_MAP = {
    0: '选择题',
    1: '判断题',
    2: '填空题',
    3: '问答题',
    4: '其他',
}
