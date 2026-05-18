# -*- coding: utf-8 -*-
"""
提取PDF特定页面内容
"""
import pdfplumber
import sys

pdf_path = "F:/良田高拍仪WEBSDK/websocket接口文档.pdf"
sys.stdout.reconfigure(encoding='utf-8')

with pdfplumber.open(pdf_path) as pdf:
    for i in [6, 7, 8, 9, 10, 11, 12]:  # 第7-13页
        if i < len(pdf.pages):
            text = pdf.pages[i].extract_text()
            if text:
                text = text.replace('\uf0b7', '-').replace('\xa0', ' ')
                print(f"\n{'='*60}")
                print(f"--- 第 {i+1} 页 ---")
                print('='*60)
                print(text)
