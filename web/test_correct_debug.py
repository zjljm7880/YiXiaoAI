#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
诊断百度 correct_edu API 问题
"""

import urllib.request
import urllib.parse
import json
import base64
import time
import glob
import os
import sys

# 设置输出编码
if sys.platform == 'win32':
    import codecs
    sys.stdout = codecs.getwriter('utf-8')(sys.stdout.buffer, 'strict')

print("=== Baidu correct_edu API Diagnosis ===\n")

# 1. 配置
API_KEY = 'f8QLVzfvDK5qQKM4cFr29r1R'
SECRET_KEY = 'EyPTHODndeizyolbyxzdh2xpzZHfRPSi'

print("API Key: " + API_KEY[:10] + "...\n")

# 2. 获取 Access Token
print("2. Getting Access Token...")
token_url = 'https://aip.baidubce.com/oauth/2.0/token'
params = urllib.parse.urlencode({
    'grant_type': 'client_credentials',
    'client_id': API_KEY,
    'client_secret': SECRET_KEY,
})

req = urllib.request.Request(token_url + '?' + params)
with urllib.request.urlopen(req, timeout=30) as resp:
    token_data = json.loads(resp.read().decode())
    access_token = token_data.get('access_token', '')
    print("   Token: " + access_token[:20] + "...")
    print("   Expires In: " + str(token_data.get('expires_in', 'N/A')) + "s\n")

# 3. 测试 correct_edu create_task
print("3. Testing correct_edu create_task...")

# 查找测试图片
uploads_dir = 'H:/phpstudy_pro/WWW/YiXiaoAi/web/uploads'
test_image = None

if os.path.isdir(uploads_dir):
    files = glob.glob(uploads_dir + '/*.jpg') + glob.glob(uploads_dir + '/*.jpeg') + glob.glob(uploads_dir + '/*.png')
    if files:
        test_image = files[0]
        print("   Using image: " + os.path.basename(test_image) + "\n")

if not test_image or not os.path.exists(test_image):
    print("   [ERROR] No test image found\n")
    exit(1)

with open(test_image, 'rb') as f:
    image_data = base64.b64encode(f.read()).decode('utf-8')

create_url = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/create_task?access_token=' + access_token

post_data = json.dumps({'image': image_data, 'only_split': False}).encode('utf-8')
req = urllib.request.Request(
    create_url,
    data=post_data,
    headers={'Content-Type': 'application/json'}
)

try:
    with urllib.request.urlopen(req, timeout=60) as resp:
        result = json.loads(resp.read().decode())
except Exception as e:
    print("   [ERROR] Request failed: " + str(e) + "\n")
    exit(1)

if result.get('error_code') and result['error_code'] != 0:
    print("   [ERROR] API Error!")
    print("   error_code: " + str(result.get('error_code')))
    print("   error_msg: " + str(result.get('error_msg', 'N/A')) + "\n")

    # 检查具体错误
    if result['error_code'] == 216630:
        print("   [WARNING] Error 216630 = Access Token 无权访问此接口")
        print("   Possible reasons:")
        print("   1. This API Key doesn't have correct_edu service enabled")
        print("   2. Need to enable correct_edu in Baidu AI Console")
        print("   3. May need to purchase correct_edu separately")
elif 'result' in result and 'task_id' in result['result']:
    task_id = result['result']['task_id']
    print("   [OK] Task created successfully!")
    print("   Task ID: " + task_id + "\n")

    # 4. 轮询获取结果
    print("4. Polling results (max 30 times)...")
    get_url = 'https://aip.baidubce.com/rest/2.0/ocr/v1/correct_edu/get_result?access_token=' + access_token

    for i in range(1, 31):
        time.sleep(2)

        post_data = json.dumps({'task_id': task_id}).encode('utf-8')
        req = urllib.request.Request(
            get_url,
            data=post_data,
            headers={'Content-Type': 'application/json'}
        )

        try:
            with urllib.request.urlopen(req, timeout=30) as resp:
                poll_result = json.loads(resp.read().decode())
        except Exception as e:
            print("   Poll #" + str(i) + " request failed: " + str(e))
            continue

        err_code = poll_result.get('error_code', 'N/A')
        is_finished = poll_result.get('isAllFinished', False)

        print("   Poll #" + str(i) + ": error_code=" + str(err_code) + ", isAllFinished=" + str(is_finished))

        if is_finished:
            questions = poll_result.get('imageResults', [{}])[0].get('result', [])
            print("\n   [OK] Correction completed!")
            print("   Questions: " + str(len(questions)))

            correct = wrong = 0
            for q in questions:
                cr = q.get('correctResult', 0)
                if cr == 1:
                    correct += 1
                elif cr == 2:
                    wrong += 1
            print("   Correct: " + str(correct) + ", Wrong: " + str(wrong) + "\n")
            break

        if err_code != 1 and str(err_code) != 'Pending':
            print("   Poll error: " + str(poll_result.get('error_msg', str(poll_result))) + "\n")
            break
else:
    print("   [ERROR] Unknown response!")
    print("   Response: " + str(result) + "\n")

print("=== Diagnosis Complete ===")
