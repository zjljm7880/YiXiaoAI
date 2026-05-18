"""
批改逻辑处理服务
"""

import json
import re
import base64
from config import SUBJECT_MAP, QUESTION_TYPE_MAP


class Corrector:
    """批改结果解析和格式化"""
    
    @staticmethod
    def parse_result(raw_result):
        """
        解析百度 OCR 返回的原始结果
        
        Args:
            raw_result: 百度 API 返回的原始数据
            
        Returns:
            dict: 解析后的标准化结果
        """
        result = {
            'success': False,
            'summary': {
                'total': 0,
                'correct': 0,
                'wrong': 0,
                'unanswered': 0,
                'score': 0,
            },
            'questions': [],
            'raw_data': raw_result,
        }
        
        # 检查是否有图片结果
        image_results = raw_result.get('imageResults', [])
        if not image_results:
            result['error'] = '未找到批改结果'
            return result
        
        total = 0
        correct_count = 0
        wrong_count = 0
        unanswered_count = 0
        
        for img_result in image_results:
            questions = img_result.get('result', [])
            
            for q_idx, question in enumerate(questions):
                total += 1
                
                # 获取题目类型
                q_type_code = question.get('type', 4)
                q_type = QUESTION_TYPE_MAP.get(q_type_code, '其他')
                
                # 解析 slots（答题槽）
                slots = question.get('slot', [])
                
                for slot in slots:
                    # 获取批改结果
                    # 1=正确, 2=错误, 3=未作答
                    slot_result = slot.get('correctResult', 0)
                    
                    # 获取位置信息
                    location = slot.get('location', {})
                    
                    # 获取解析/原因
                    reason = slot.get('reason', '')
                    
                    # 提取学生答案
                    student_answer = slot.get('studentAnswer', '')
                    if not student_answer:
                        student_answer = Corrector._extract_student_answer(reason)
                    
                    # 提取正确答案
                    correct_answer = slot.get('correctAnswer', '')
                    if not correct_answer:
                        correct_answer = Corrector._extract_correct_answer(reason)
                    
                    # 判断对错
                    is_correct = None
                    if slot_result == 1:
                        correct_count += 1
                        is_correct = True
                    elif slot_result == 2:
                        wrong_count += 1
                        is_correct = False
                    elif slot_result == 3:
                        unanswered_count += 1
                    
                    result['questions'].append({
                        'num': len(result['questions']) + 1,
                        'type': q_type,
                        'type_code': q_type_code,
                        'stem': Corrector._extract_stem(reason),
                        'student_answer': student_answer,
                        'correct_answer': correct_answer,
                        'is_correct': is_correct,
                        'correct_result': slot_result,
                        'reason': reason,
                        'location': location,
                    })
        
        # 计算统计
        result['summary']['total'] = total
        result['summary']['correct'] = correct_count
        result['summary']['wrong'] = wrong_count
        result['summary']['unanswered'] = unanswered_count
        
        # 计算得分
        if total > 0:
            result['summary']['score'] = round((correct_count + unanswered_count) / total * 100, 1)
        
        result['success'] = total > 0
        
        return result
    
    @staticmethod
    def _extract_student_answer(reason):
        """从 reason 中提取学生答案"""
        patterns = [
            r'用户(?:选|作答|填写)(?:为)?([A-Za-z0-9a-zA-Z\u4e00-\u9fa5]+)',
            r'作答(?:为|：|:)([^，。；;、]+)',
            r'识别到.*?选([A-Z])',
        ]
        
        for pattern in patterns:
            match = re.search(pattern, reason)
            if match:
                answer = match.group(1).strip()
                # 排除干扰词
                if answer not in ['正确', '错误', '一致', '不符', '识别']:
                    return answer
        
        return ''
    
    @staticmethod
    def _extract_correct_answer(reason):
        """从 reason 中提取正确答案"""
        patterns = [
            r'正确(?:答案是?|答)(?:为)?([A-Za-z0-9a-zA-Z\u4e00-\u9fa5]+)',
            r'正确结果(?:为)?([A-Za-z0-9a-zA-Z\u4e00-\u9fa5]+)',
            r'与正确答案([A-Z0-9a-zA-Z\u4e00-\u9fa5]+)不符',
        ]
        
        for pattern in patterns:
            match = re.search(pattern, reason)
            if match:
                answer = match.group(1).strip()
                # 排除干扰词
                if answer not in ['一致', '不符', '错误', '正确']:
                    return answer
        
        return ''
    
    @staticmethod
    def _extract_stem(reason):
        """从 reason 中提取题干"""
        patterns = [
            r'^(?:本题要求|题干要求)[^，,用户]+',
            r'题干中[^。，]+',
            r'^([^，,用户]+)',
        ]
        
        for pattern in patterns:
            match = re.search(pattern, reason)
            if match:
                stem = match.group(1).strip()
                if len(stem) >= 5:
                    return stem
        
        return ''
    
    @staticmethod
    def format_for_frontend(parsed_result):
        """
        格式化为前端友好的格式
        
        Args:
            parsed_result: parse_result 返回的结果
            
        Returns:
            dict: 前端格式
        """
        return {
            'success': parsed_result.get('success', False),
            'summary': parsed_result.get('summary', {}),
            'questions': parsed_result.get('questions', []),
            'question_count': len(parsed_result.get('questions', [])),
            'has_mistakes': parsed_result.get('summary', {}).get('wrong', 0) > 0,
        }
    
    @staticmethod
    def image_to_base64(image_path):
        """
        图片文件转 base64
        
        Args:
            image_path: 图片文件路径
            
        Returns:
            str: base64 编码（不含 data:image/xxx;base64, 前缀）
        """
        with open(image_path, 'rb') as f:
            return base64.b64encode(f.read()).decode('utf-8')
    
    @staticmethod
    def validate_image(image_data):
        """
        验证图片数据
        
        Args:
            image_data: base64 编码的图片数据
            
        Returns:
            tuple: (is_valid, error_message)
        """
        if not image_data:
            return False, '图片数据为空'
        
        # 检查大小（限制 10MB）
        try:
            data_len = len(image_data)
            if data_len > 10 * 1024 * 1024:
                return False, '图片大小超过 10MB'
            if data_len < 1000:
                return False, '图片数据不完整'
        except:
            return False, '图片数据解析失败'
        
        return True, None


def get_corrector():
    """获取批改处理器实例"""
    return Corrector()
