"""
智能作业批改独立服务 - 数据库模型
"""

from datetime import datetime
from flask_sqlalchemy import SQLAlchemy

db = SQLAlchemy()


class CorrectionTask(db.Model):
    """批改任务表"""
    __tablename__ = 'correction_tasks'

    id = db.Column(db.Integer, primary_key=True, autoincrement=True)
    task_id = db.Column(db.String(64), unique=True, nullable=False, index=True)
    
    # 学生信息
    student_name = db.Column(db.String(64), default='')
    
    # 任务信息
    subject = db.Column(db.String(32), default='math')
    grade_level = db.Column(db.Integer, default=1)
    
    # 图片
    image_path = db.Column(db.String(256), default='')
    
    # 状态：pending/processing/completed/failed
    status = db.Column(db.String(32), default='pending')
    
    # 批改结果（JSON格式）
    results = db.Column(db.Text, default='')
    
    # 百度任务ID
    baidu_task_id = db.Column(db.String(64), default='')
    
    # 错误信息
    error_message = db.Column(db.Text, default='')
    
    # 重试次数
    retry_count = db.Column(db.Integer, default=0)
    
    # 时间戳
    created_at = db.Column(db.Integer, default=lambda: int(datetime.now().timestamp()))
    completed_at = db.Column(db.Integer, nullable=True)
    
    def to_dict(self):
        """转换为字典"""
        import json
        
        results_data = {}
        if self.results:
            try:
                results_data = json.loads(self.results)
            except:
                pass
        
        return {
            'id': self.id,
            'task_id': self.task_id,
            'student_name': self.student_name,
            'subject': self.subject,
            'grade_level': self.grade_level,
            'image_url': f'/static/uploads/{self.image_path}' if self.image_path else '',
            'status': self.status,
            'results': results_data,
            'error_message': self.error_message,
            'retry_count': self.retry_count,
            'created_at': datetime.fromtimestamp(self.created_at).strftime('%Y-%m-%d %H:%M:%S') if self.created_at else '',
            'completed_at': datetime.fromtimestamp(self.completed_at).strftime('%Y-%m-%d %H:%M:%S') if self.completed_at else '',
        }
    
    def get_summary(self):
        """获取批改摘要"""
        import json
        
        if not self.results:
            return None
        
        try:
            data = json.loads(self.results)
            return data.get('summary', {})
        except:
            return None
    
    def get_questions(self):
        """获取题目列表"""
        import json
        
        if not self.results:
            return []
        
        try:
            data = json.loads(self.results)
            return data.get('questions', [])
        except:
            return []
