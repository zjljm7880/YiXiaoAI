#!/usr/bin/env python3
"""
检查百度 API 配置和 Token
"""

import pymysql
import requests
import json
from datetime import datetime, timedelta

# 数据库配置
DB_CONFIG = {
    'host': '127.0.0.1',
    'user': 'yixiao',
    'password': '402203',
    'database': 'yixiaoai',
    'charset': 'utf8mb4'
}

# 百度 API 配置表
CONFIG_TABLE = '{{%addon_tutor_config}}'


def get_baidu_config():
    """从数据库获取百度 API 配置"""
    try:
        conn = pymysql.connect(**DB_CONFIG)
        with conn.cursor(pymysql.cursors.DictCursor) as cursor:
            cursor.execute(f"""
                SELECT `key`, value 
                FROM {CONFIG_TABLE} 
                WHERE `key` IN ('baidu_app_id', 'baidu_api_key', 'baidu_secret_key')
            """)
            configs = cursor.fetchall()
        
        config_map = {row['key']: row['value'] for row in configs}
        conn.close()
        
        return {
            'app_id': config_map.get('baidu_app_id', ''),
            'api_key': config_map.get('baidu_api_key', ''),
            'secret_key': config_map.get('baidu_secret_key', '')
        }
    except Exception as e:
        print(f"❌ 获取配置失败：{e}")
        return None


def check_token(api_key, secret_key):
    """检查并获取百度 Token"""
    token_url = "https://aip.baidubce.com/oauth/2.0/token"
    
    params = {
        'grant_type': 'client_credentials',
        'client_id': api_key,
        'client_secret': secret_key
    }
    
    try:
        print("\n正在请求百度 Token...")
        response = requests.post(token_url, params=params, timeout=10)
        result = response.json()
        
        if 'access_token' in result:
            print("✅ Token 获取成功")
            
            # 显示 Token 信息（部分隐藏）
            token = result['access_token']
            expires_in = result.get('expires_in', 2592000)
            
            print(f"   Token: {token[:20]}...")
            print(f"   有效期：{expires_in} 秒 ({expires_in // 86400} 天)")
            print(f"   过期时间：{datetime.now() + timedelta(seconds=expires_in)}")
            
            return True, result
        else:
            error_desc = result.get('error_description', '未知错误')
            print(f"❌ Token 获取失败：{error_desc}")
            return False, result
            
    except Exception as e:
        print(f"❌ Token 请求异常：{e}")
        return False, None


def check_recent_tasks():
    """检查最近的任务状态"""
    try:
        conn = pymysql.connect(**DB_CONFIG)
        
        # 统计各状态任务数量
        with conn.cursor() as cursor:
            cursor.execute("""
                SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN status = 'processing' THEN 1 ELSE 0 END) as processing,
                    SUM(CASE WHEN status = 'submitting' THEN 1 ELSE 0 END) as submitting,
                    SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                    SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
                FROM rf_addon_tutor_task
            """)
            stats = cursor.fetchone()
            
        print("\n📊 任务状态统计:")
        print(f"   总任务数：{stats[0]}")
        print(f"   待处理 (pending): {stats[1]}")
        print(f"   处理中 (processing): {stats[2]}")
        print(f"   提交中 (submitting): {stats[3]}")
        print(f"   已完成 (completed): {stats[4]}")
        print(f"   失败 (failed): {stats[5]}")
        
        # 查看最近失败的 3 个任务
        with conn.cursor() as cursor:
            cursor.execute("""
                SELECT task_id, error_msg, retry_count, created_at 
                FROM rf_addon_tutor_task 
                WHERE status = 'failed'
                ORDER BY created_at DESC 
                LIMIT 3
            """)
            failed_tasks = cursor.fetchall()
        
        if failed_tasks:
            print("\n❌ 最近失败的任务:")
            for task in failed_tasks:
                print(f"   Task ID: {task[0]}")
                print(f"      错误：{task[1][:100]}...")
                print(f"      重试次数：{task[2]}")
        
        conn.close()
        
    except Exception as e:
        print(f"❌ 查询任务失败：{e}")


def main():
    """主函数"""
    print("=" * 60)
    print("YiXiaoAi 百度 API 配置检查工具")
    print("=" * 60)
    
    # 1. 获取配置
    print("\n📋 步骤 1: 检查百度 API 配置")
    config = get_baidu_config()
    
    if not config:
        print("\n❌ 无法从数据库获取配置，请检查数据库连接")
        return
    
    print(f"   baidu_app_id: {config['app_id'][:4] + '...' if config['app_id'] else '未配置'}")
    print(f"   baidu_api_key: {config['api_key'][:8] + '...' if config['api_key'] else '未配置'}")
    print(f"   baidu_secret_key: {config['secret_key'][:8] + '...' if config['secret_key'] else '未配置'}")
    
    has_all_config = all([config['app_id'], config['api_key'], config['secret_key']])
    
    if not has_all_config:
        print("\n⚠️  配置不完整，请先在后台配置百度 API")
        return
    
    print("\n✅ 所有配置已设置")
    
    # 2. 检查 Token
    print("\n🔑 步骤 2: 检查百度 Token")
    success, token_result = check_token(config['api_key'], config['secret_key'])
    
    if not success:
        print("\n❌ Token 获取失败，请检查 API Key/Secret Key 是否正确")
        return
    
    # 3. 查看任务状态
    print("\n📊 步骤 3: 检查任务状态")
    check_recent_tasks()
    
    # 4. 总结和建议
    print("\n" + "=" * 60)
    print("📝 总结和建议")
    print("=" * 60)
    
    if has_all_config and success:
        print("✅ 百度 API 配置正常，Token 有效")
        print("\n下一步:")
        print("1. 启动队列 Worker: cd /Users/liujiaming/Sites/localhost/www/YiXiaoAi/web && php yii tutor-pro/process --watch")
        print("2. 访问诊断页面：http://yixiaoai/diagnose_queue.php")
        print("3. 重新上传图片测试")
    else:
        print("❌ 存在问题，请根据上述提示修复")


if __name__ == '__main__':
    main()
