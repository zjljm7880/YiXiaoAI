"""
百度 OCR correct_edu 作业批改服务
"""

import requests
import base64
import json
import time
from . import BaiduTokenService


class BaiduCorrectEdu:
    """百度 correct_edu 作业批改 API"""
    
    # API 端点
    CREATE_TASK_URL = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/create_task'
    GET_RESULT_URL = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/get_result'
    
    def __init__(self, token_service):
        self.token_service = token_service
    
    def _get_access_token(self):
        """获取 access_token"""
        return self.token_service.get_token()
    
    def create_task(self, image_base64, only_split=False):
        """
        创建作业批改任务
        
        Args:
            image_base64: 图片的 base64 编码（不需要 URL 编码）
            only_split: 是否只切题不批改
            
        Returns:
            dict: {"task_id": "xxx"} 或 {"error": "xxx"}
        """
        token = self._get_access_token()
        if not token:
            return {'error': '无法获取 access_token'}
        
        url = f'{self.CREATE_TASK_URL}?access_token={token}'
        
        # 构建请求体
        payload = {
            'image': image_base64,
            'only_split': only_split,
        }
        
        headers = {
            'Content-Type': 'application/json',
        }
        
        try:
            print(f'[百度批改] 提交任务...')
            response = requests.post(url, json=payload, headers=headers, timeout=30)
            result = response.json()
            
            print(f'[百度批改] 响应: {json.dumps(result, ensure_ascii=False)[:200]}')
            
            if 'task_id' in result:
                return {'success': True, 'task_id': result['task_id']}
            else:
                error_msg = result.get('error_msg', result.get('error', json.dumps(result)))
                return {'error': error_msg, 'code': result.get('error_code', 'unknown')}
                
        except Exception as e:
            print(f'[百度批改] 提交异常: {str(e)}')
            return {'error': str(e)}
    
    def get_result(self, task_id, max_wait=120, poll_interval=3):
        """
        获取批改结果（轮询直到完成）
        
        Args:
            task_id: 任务ID
            max_wait: 最大等待时间（秒）
            poll_interval: 轮询间隔（秒）
            
        Returns:
            dict: 批改结果 或 超时/错误信息
        """
        token = self._get_access_token()
        if not token:
            return {'error': '无法获取 access_token'}
        
        url = f'{self.GET_RESULT_URL}?access_token={token}'
        
        headers = {
            'Content-Type': 'application/json',
        }
        
        payload = {
            'task_id': task_id,
        }
        
        start_time = time.time()
        poll_count = 0
        
        print(f'[百度批改] 开始轮询任务 {task_id}...')
        
        while time.time() - start_time < max_wait:
            poll_count += 1
            
            try:
                response = requests.post(url, json=payload, headers=headers, timeout=30)
                result = response.json()
                
                print(f'[百度批改] 轮询 #{poll_count}: {json.dumps(result, ensure_ascii=False)[:200]}')
                
                # 检查是否完成
                if result.get('isAllFinished') == True or result.get('error_code') == 0:
                    print(f'[百度批改] 任务完成！')
                    return {'success': True, 'data': result}
                
                # 检查错误
                if 'error_code' in result and result['error_code'] != 0:
                    error_msg = result.get('error_msg', f"错误码: {result['error_code']}")
                    return {'error': error_msg, 'code': result['error_code']}
                
                # 等待后继续轮询
                time.sleep(poll_interval)
                
            except Exception as e:
                print(f'[百度批改] 轮询异常: {str(e)}')
                return {'error': str(e)}
        
        return {'error': '轮询超时', 'timeout': True}
    
    def correct(self, image_base64, only_split=False, max_wait=120):
        """
        完整的批改流程：提交任务 -> 轮询结果
        
        Args:
            image_base64: 图片 base64
            only_split: 是否只切题
            max_wait: 最大等待时间
            
        Returns:
            dict: 批改结果
        """
        # 1. 创建任务
        create_result = self.create_task(image_base64, only_split)
        
        if 'error' in create_result:
            return create_result
        
        task_id = create_result['task_id']
        print(f'[百度批改] 任务创建成功: {task_id}')
        
        # 2. 轮询获取结果
        return self.get_result(task_id, max_wait)


def get_correct_service():
    """获取全局批改服务实例"""
    from . import get_token_service
    
    return BaiduCorrectEdu(get_token_service())
