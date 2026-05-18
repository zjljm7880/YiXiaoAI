# -*- coding: utf-8 -*-
"""
Test DashScope API Key
"""
import urllib.request
import urllib.error
import json

api_key = "sk-0aa7af106418470b8e06d7693a80709b"

print("Testing DashScope API Key...")
print(f"API Key: {api_key[:10]}***\n")

url = "https://dashscope.aliyuncs.com/compatible-mode/v1/chat/completions"

# 正确的格式 - messages 直接在 body 中
data = {
    "model": "qwen-plus",
    "messages": [
        {"role": "user", "content": "Hello, please respond 'Test OK'"}
    ]
}

req = urllib.request.Request(
    url,
    data=json.dumps(data).encode('utf-8'),
    headers={
        'Authorization': f'Bearer {api_key}',
        'Content-Type': 'application/json'
    },
    method='POST'
)

try:
    with urllib.request.urlopen(req, timeout=30) as response:
        result = json.loads(response.read().decode('utf-8'))
        if 'choices' in result and len(result['choices']) > 0:
            content = result['choices'][0]['message']['content']
            print(f"SUCCESS!")
            print(f"Response: {content}")
        else:
            print(f"Response: {json.dumps(result, ensure_ascii=False, indent=2)}")
except urllib.error.HTTPError as e:
    print(f"HTTP Error: {e.code}")
    error_body = e.read().decode('utf-8')
    print(f"Response: {error_body}")
except Exception as e:
    print(f"Error: {e}")
