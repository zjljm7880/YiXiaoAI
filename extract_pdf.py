# -*- coding: utf-8 -*-
"""
提取良田高拍仪WebSocket接口文档PDF内容
"""
import pdfplumber
import sys

pdf_path = "F:/良田高拍仪WEBSDK/websocket接口文档.pdf"

# 设置输出编码
sys.stdout.reconfigure(encoding='utf-8')

print("正在读取PDF文档...\n")

try:
    with pdfplumber.open(pdf_path) as pdf:
        print(f"总页数: {len(pdf.pages)}\n")
        print("=" * 60)
        
        for i, page in enumerate(pdf.pages):
            text = page.extract_text()
            if text:
                # 清理特殊字符
                text = text.replace('\uf0b7', '-').replace('\xa0', ' ').replace('\n\n\n', '\n\n')
                print(f"\n--- 第 {i+1} 页 ---\n")
                print(text)
except Exception as e:
    print(f"错误: {e}")
    import traceback
    traceback.print_exc()
