"""
API 路由
"""

import os
import uuid
import time
import json
from datetime import datetime
from flask import Blueprint, request, jsonify, send_from_directory
from werkzeug.utils import secure_filename
from models import db, CorrectionTask
from services.baidu_ocr import get_correct_service
from services.corrector import get_corrector
from config import UPLOAD_FOLDER, ALLOWED_EXTENSIONS, SUBJECT_MAP


api_bp = Blueprint('api', __name__)


def allowed_file(filename):
    """检查文件扩展名是否允许"""
    return '.' in filename and filename.rsplit('.', 1)[1].lower() in ALLOWED_EXTENSIONS


def generate_task_id():
    """生成任务ID"""
    return f'task_{int(time.time())}_{uuid.uuid4().hex[:8]}'


# ========== 健康检查 ==========

@api_bp.route('/health', methods=['GET'])
def health_check():
    """健康检查"""
    from services import get_token_service
    
    token_service = get_token_service()
    token_valid = token_service.is_valid()
    
    return jsonify({
        'status': 'ok',
        'service': 'correction-service',
        'version': '1.0.0',
        'timestamp': datetime.now().isoformat(),
        'baidu_token': 'valid' if token_valid else 'invalid',
    })


# ========== 批改接口 ==========

@api_bp.route('/correct', methods=['POST'])
def correct_homework():
    """
    上传图片进行批改
    
    参数：
    - image: 图片文件（multipart/form-data）
    - subject: 科目（默认 math）
    - grade_level: 年级（默认 1）
    - student_name: 学生姓名（可选）
    
    或者：
    - image_base64: base64 编码的图片（application/json）
    """
    corrector = get_corrector()
    
    # 处理 base64 上传（JSON 格式）
    if request.is_json:
        data = request.get_json()
        image_base64 = data.get('image_base64', '')
        
        if not image_base64:
            return jsonify({'success': False, 'error': '请提供图片数据'}), 400
        
        # 移除可能的前缀
        if ',' in image_base64:
            image_base64 = image_base64.split(',')[1]
        
        # 验证
        is_valid, error = corrector.validate_image(image_base64)
        if not is_valid:
            return jsonify({'success': False, 'error': error}), 400
        
        # 获取参数
        subject = data.get('subject', 'math')
        grade_level = int(data.get('grade_level', 1))
        student_name = data.get('student_name', '')
        
        # 直接调用批改
        return process_correction(image_base64, subject, grade_level, student_name)
    
    # 处理文件上传
    if 'image' not in request.files:
        return jsonify({'success': False, 'error': '请上传图片'}), 400
    
    file = request.files['image']
    
    if file.filename == '':
        return jsonify({'success': False, 'error': '未选择文件'}), 400
    
    if not allowed_file(file.filename):
        return jsonify({'success': False, 'error': '不支持的文件格式'}), 400
    
    # 保存文件
    filename = secure_filename(f"{uuid.uuid4().hex}.{file.filename.rsplit('.', 1)[1].lower()}")
    filepath = os.path.join(UPLOAD_FOLDER, filename)
    
    # 确保目录存在
    os.makedirs(UPLOAD_FOLDER, exist_ok=True)
    file.save(filepath)
    
    # 转为 base64
    image_base64 = corrector.image_to_base64(filepath)
    
    # 获取参数
    subject = request.form.get('subject', 'math')
    grade_level = int(request.form.get('grade_level', 1))
    student_name = request.form.get('student_name', '')
    
    # 调用批改
    return process_correction(image_base64, subject, grade_level, student_name, filename)


def process_correction(image_base64, subject, grade_level, student_name='', image_path=''):
    """处理批改的核心逻辑"""
    corrector = get_corrector()
    correct_service = get_correct_service()
    
    # 生成任务ID
    task_id = generate_task_id()
    
    # 创建任务记录
    task = CorrectionTask(
        task_id=task_id,
        student_name=student_name,
        subject=subject,
        grade_level=grade_level,
        image_path=image_path,
        status='processing',
    )
    db.session.add(task)
    db.session.commit()
    
    print(f'[API] 创建任务 {task_id}')
    
    try:
        # 调用百度 API
        result = correct_service.correct(image_base64, only_split=False)
        
        if 'error' in result:
            task.status = 'failed'
            task.error_message = result['error']
            db.session.commit()
            
            return jsonify({
                'success': False,
                'task_id': task_id,
                'error': result['error'],
            }), 500
        
        # 解析结果
        raw_data = result.get('data', {})
        parsed = corrector.parse_result(raw_data)
        formatted = corrector.format_for_frontend(parsed)
        
        # 更新任务
        task.status = 'completed'
        task.results = json.dumps(formatted, ensure_ascii=False)
        task.completed_at = int(time.time())
        db.session.commit()
        
        print(f'[API] 任务 {task_id} 完成')
        
        return jsonify({
            'success': True,
            'task_id': task_id,
            'status': 'completed',
            **formatted,
        })
        
    except Exception as e:
        task.status = 'failed'
        task.error_message = str(e)
        db.session.commit()
        
        print(f'[API] 任务 {task_id} 失败: {str(e)}')
        
        return jsonify({
            'success': False,
            'task_id': task_id,
            'error': str(e),
        }), 500


# ========== 任务查询 ==========

@api_bp.route('/task/<task_id>', methods=['GET'])
def get_task(task_id):
    """查询任务状态"""
    task = CorrectionTask.query.filter_by(task_id=task_id).first()
    
    if not task:
        return jsonify({'success': False, 'error': '任务不存在'}), 404
    
    result = task.to_dict()
    
    if task.status == 'completed':
        result['summary'] = task.get_summary()
        result['questions'] = task.get_questions()
    
    return jsonify({
        'success': True,
        **result,
    })


@api_bp.route('/history', methods=['GET'])
def get_history():
    """获取历史记录"""
    page = max(1, int(request.args.get('page', 1)))
    page_size = min(50, max(10, int(request.args.get('page_size', 20))))
    
    # 构建查询
    query = CorrectionTask.query.order_by(CorrectionTask.created_at.desc())
    
    # 筛选
    subject = request.args.get('subject', '')
    status = request.args.get('status', '')
    
    if subject:
        query = query.filter_by(subject=subject)
    if status:
        query = query.filter_by(status=status)
    
    # 分页
    pagination = query.paginate(page=page, per_page=page_size, error_out=False)
    
    items = []
    for task in pagination.items:
        item = task.to_dict()
        item['summary'] = task.get_summary()
        items.append(item)
    
    return jsonify({
        'success': True,
        'list': items,
        'total': pagination.total,
        'page': page,
        'page_size': page_size,
        'pages': pagination.pages,
    })


@api_bp.route('/stats', methods=['GET'])
def get_stats():
    """获取统计信息"""
    total = CorrectionTask.query.count()
    completed = CorrectionTask.query.filter_by(status='completed').count()
    failed = CorrectionTask.query.filter_by(status='failed').count()
    processing = CorrectionTask.query.filter_by(status='processing').count()
    
    return jsonify({
        'success': True,
        'total': total,
        'completed': completed,
        'failed': failed,
        'processing': processing,
    })


# ========== 文件服务 ==========

@api_bp.route('/uploads/<filename>', methods=['GET'])
def serve_upload(filename):
    """提供上传文件访问"""
    return send_from_directory(UPLOAD_FOLDER, filename)


# ========== 重试失败任务 ==========

@api_bp.route('/retry/<task_id>', methods=['POST'])
def retry_task(task_id):
    """重试失败的任务"""
    task = CorrectionTask.query.filter_by(task_id=task_id).first()
    
    if not task:
        return jsonify({'success': False, 'error': '任务不存在'}), 404
    
    if task.status != 'failed':
        return jsonify({'success': False, 'error': '只能重试失败的任务'}), 400
    
    # 重置状态
    task.status = 'processing'
    task.error_message = ''
    task.retry_count = task.retry_count + 1
    db.session.commit()
    
    # 获取图片
    if task.image_path:
        image_path = os.path.join(UPLOAD_FOLDER, task.image_path)
        if os.path.exists(image_path):
            corrector = get_corrector()
            image_base64 = corrector.image_to_base64(image_path)
            
            # 重新处理
            return process_correction(
                image_base64,
                task.subject,
                task.grade_level,
                task.student_name,
                task.image_path
            )
    
    return jsonify({'success': False, 'error': '图片文件不存在'}), 400
