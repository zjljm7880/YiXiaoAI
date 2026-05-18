"""
百度 OCR 服务 - 获取 Access Token
"""

import requests
import json
import os
import time
from datetime import datetime, timedelta


class BaiduTokenService:
    """百度 Access Token 管理"""
    
    TOKEN_URL = 'https://aip.baidubce.com/oauth/2.0/token'
    
    def __init__(self, app_id, api_key, secret_key, cache_file):
        self.app_id = app_id
        self.api_key = api_key
        self.secret_key = secret_key
        self.cache_file = cache_file
        self._token = None
    
    def get_token(self, force_refresh=False):
        """
        获取 Access Token（带缓存）
        
        Args:
            force_refresh: 是否强制刷新
            
        Returns:
            str: access_token
        """
        # 检查缓存
        if not force_refresh:
            cached = self._load_from_cache()
            if cached:
                return cached
        
        # 请求新 token
        print('[百度Token] 正在获取新 Token...')
        
        params = {
            'grant_type': 'client_credentials',
            'client_id': self.api_key,
            'client_secret': self.secret_key,
        }
        
        try:
            response = requests.post(self.TOKEN_URL, params=params, timeout=30)
            result = response.json()
            
            if 'access_token' in result:
                self._token = result['access_token']
                expires_in = result.get('expires_in', 2592000)  # 默认30天
                
                # 缓存到文件
                self._save_to_cache(self._token, expires_in)
                
                print(f'[百度Token] 获取成功: {self._token[:20]}...')
                return self._token
            else:
                error_msg = result.get('error_description', result.get('error', '未知错误'))
                print(f'[百度Token] 获取失败: {error_msg}')
                return None
                
        except Exception as e:
            print(f'[百度Token] 请求异常: {str(e)}')
            return None
    
    def _load_from_cache(self):
        """从缓存加载 Token"""
        if not os.path.exists(self.cache_file):
            return None
        
        try:
            with open(self.cache_file, 'r', encoding='utf-8') as f:
                data = json.load(f)
            
            token = data.get('token', '')
            expires_at = data.get('expires_at', 0)
            
            # 检查是否过期（提前5分钟）
            if token and expires_at > time.time() + 300:
                print(f'[百度Token] 使用缓存 Token: {token[:20]}...')
                return token
            
            return None
        except Exception as e:
            print(f'[百度Token] 读取缓存失败: {e}')
            return None
    
    def _save_to_cache(self, token, expires_in):
        """保存 Token 到缓存"""
        try:
            cache_data = {
                'token': token,
                'expires_at': int(time.time()) + expires_in,
            }
            
            # 确保目录存在
            os.makedirs(os.path.dirname(self.cache_file), exist_ok=True)
            
            with open(self.cache_file, 'w', encoding='utf-8') as f:
                json.dump(cache_data, f)
            
            print(f'[百度Token] Token 已缓存')
        except Exception as e:
            print(f'[百度Token] 保存缓存失败: {e}')
    
    def is_valid(self):
        """检查 Token 是否有效"""
        token = self.get_token()
        return token is not None


def get_token_service():
    """获取全局 Token 服务实例"""
    from config import BAIDU_OCR
    
    return BaiduTokenService(
        app_id=BAIDU_OCR['app_id'],
        api_key=BAIDU_OCR['api_key'],
        secret_key=BAIDU_OCR['secret_key'],
        cache_file=BAIDU_OCR['token_cache_file'],
    )
