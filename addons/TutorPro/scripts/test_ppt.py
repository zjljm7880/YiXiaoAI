# -*- coding: utf-8 -*-
import sys
import os

# 强制输出编码
import io
sys.stdout = io.TextIOWrapper(sys.stdout.buffer, encoding='utf-8')

sys.path.insert(0, r'C:\Users\Administrator\AppData\Roaming\Python\Python314\site-packages')

from generate_ppt import generate_ppt

lesson_plan = {
    "title": "测试教案",
    "objectives": ["掌握基本概念", "理解原理", "能够应用"],
    "contents": [{"title": "第一节", "description": "这是第一节的内容"}],
    "exercises": ["练习1", "练习2"],
    "homework": ["作业1", "作业2"]
}

output_path = generate_ppt(lesson_plan, "二元一次方程", "数学", "初一")
print(f"PPT生成成功: {output_path}")
