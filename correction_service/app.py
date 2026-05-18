"""
智能作业批改独立服务 - 主应用
"""

import os
from flask import Flask, send_from_directory
from flask_cors import CORS

from config import (
    BASE_DIR, SECRET_KEY, DEBUG, PORT,
    DATABASE_URI, UPLOAD_FOLDER, MAX_CONTENT_LENGTH
)
from models import db


def create_app():
    """创建 Flask 应用"""
    app = Flask(__name__,
        static_folder=os.path.join(BASE_DIR, 'static'),
        static_url_path='/static'
    )
    
    # 配置
    app.config['SECRET_KEY'] = SECRET_KEY
    app.config['SQLALCHEMY_DATABASE_URI'] = DATABASE_URI
    app.config['SQLALCHEMY_TRACK_MODIFICATIONS'] = False
    app.config['UPLOAD_FOLDER'] = UPLOAD_FOLDER
    app.config['MAX_CONTENT_LENGTH'] = MAX_CONTENT_LENGTH
    
    # CORS
    CORS(app, resources={r"/api/*": {"origins": "*"}})
    
    # 初始化数据库
    db.init_app(app)
    
    # 创建上传目录
    os.makedirs(UPLOAD_FOLDER, exist_ok=True)
    
    # 注册蓝图
    from routes.api import api_bp
    app.register_blueprint(api_bp, url_prefix='/api')
    
    # 前端页面
    @app.route('/')
    def index():
        return send_from_directory(os.path.join(BASE_DIR, 'static'), 'index.html')
    
    @app.route('/dashboard')
    def dashboard():
        return send_from_directory(os.path.join(BASE_DIR, 'static'), 'dashboard.html')
    
    # 创建数据库表
    with app.app_context():
        db.create_all()
        print('[服务] 数据库初始化完成')
    
    return app


if __name__ == '__main__':
    app = create_app()
    
    print(f"""
╔════════════════════════════════════════════════════╗
║       智能作业批改独立服务                         ║
╠════════════════════════════════════════════════════╣
║  服务地址: http://localhost:{PORT}                   ║
║  API文档: http://localhost:{PORT}/api/health         ║
║  管理面板: http://localhost:{PORT}/dashboard         ║
╚════════════════════════════════════════════════════╝
    """)
    
    app.run(host='0.0.0.0', port=PORT, debug=DEBUG)
