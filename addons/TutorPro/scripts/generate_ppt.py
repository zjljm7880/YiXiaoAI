# -*- coding: utf-8 -*-
"""
教案PPT生成脚本
根据教案内容生成PowerPoint演示文稿
"""
import sys
import json
import os
from datetime import datetime

# 添加 pptx 安装路径
sys.path.insert(0, r'C:\Users\Administrator\AppData\Roaming\Python\Python314\site-packages')

from pptx import Presentation
from pptx.util import Inches, Pt
from pptx.dml.color import RGBColor
from pptx.enum.text import PP_ALIGN, MSO_ANCHOR
from pptx.enum.shapes import MSO_SHAPE


def create_presentation():
    """创建演示文稿"""
    prs = Presentation()
    prs.slide_width = Inches(13.333)
    prs.slide_height = Inches(7.5)
    return prs


def add_title_slide(prs, title, subject, grade_level):
    """添加标题幻灯片"""
    slide_layout = prs.slide_layouts[6]  # 空白布局
    slide = prs.slides.add_slide(slide_layout)

    # 添加背景色块
    shape = slide.shapes.add_shape(
        MSO_SHAPE.RECTANGLE, 0, Inches(2.5), prs.slide_width, Inches(2.5)
    )
    shape.fill.solid()
    shape.fill.fore_color.rgb = RGBColor(41, 98, 255)  # 蓝色
    shape.line.fill.background()

    # 添加标题
    title_box = slide.shapes.add_textbox(Inches(0.5), Inches(2.8), Inches(12.333), Inches(1.2))
    tf = title_box.text_frame
    p = tf.paragraphs[0]
    p.text = title
    p.font.size = Pt(48)
    p.font.bold = True
    p.font.color.rgb = RGBColor(255, 255, 255)
    p.alignment = PP_ALIGN.CENTER

    # 添加副标题
    subtitle_box = slide.shapes.add_textbox(Inches(0.5), Inches(4.2), Inches(12.333), Inches(0.6))
    tf = subtitle_box.text_frame
    p = tf.paragraphs[0]
    p.text = f"{subject} · {grade_level}"
    p.font.size = Pt(24)
    p.font.color.rgb = RGBColor(255, 255, 255)
    p.alignment = PP_ALIGN.CENTER


def add_content_slide(prs, title, content_list, slide_type='bullets'):
    """添加内容幻灯片"""
    slide_layout = prs.slide_layouts[6]  # 空白布局
    slide = prs.slides.add_slide(slide_layout)

    # 添加标题栏背景
    header_shape = slide.shapes.add_shape(
        MSO_SHAPE.RECTANGLE, 0, 0, prs.slide_width, Inches(1.2)
    )
    header_shape.fill.solid()
    header_shape.fill.fore_color.rgb = RGBColor(41, 98, 255)
    header_shape.line.fill.background()

    # 添加标题
    title_box = slide.shapes.add_textbox(Inches(0.5), Inches(0.25), Inches(12.333), Inches(0.7))
    tf = title_box.text_frame
    p = tf.paragraphs[0]
    p.text = title
    p.font.size = Pt(32)
    p.font.bold = True
    p.font.color.rgb = RGBColor(255, 255, 255)

    if slide_type == 'bullets' and content_list:
        # 添加要点内容
        content_box = slide.shapes.add_textbox(Inches(0.7), Inches(1.6), Inches(12), Inches(5.5))
        tf = content_box.text_frame
        tf.word_wrap = True

        for i, item in enumerate(content_list):
            if i == 0:
                p = tf.paragraphs[0]
            else:
                p = tf.add_paragraph()
            p.text = f"• {item}"
            p.font.size = Pt(22)
            p.space_after = Pt(16)
            p.font.color.rgb = RGBColor(51, 51, 51)

    elif slide_type == 'two_column' and content_list:
        # 双栏布局
        left_box = slide.shapes.add_textbox(Inches(0.5), Inches(1.6), Inches(6), Inches(5.5))
        tf_left = left_box.text_frame
        tf_left.word_wrap = True

        right_box = slide.shapes.add_textbox(Inches(6.8), Inches(1.6), Inches(6), Inches(5.5))
        tf_right = right_box.text_frame
        tf_right.word_wrap = True

        mid = len(content_list) // 2
        left_items = content_list[:mid]
        right_items = content_list[mid:]

        for i, item in enumerate(left_items):
            if i == 0:
                p = tf_left.paragraphs[0]
            else:
                p = tf_left.add_paragraph()
            p.text = f"• {item}"
            p.font.size = Pt(18)
            p.space_after = Pt(10)
            p.font.color.rgb = RGBColor(51, 51, 51)

        for i, item in enumerate(right_items):
            if i == 0:
                p = tf_right.paragraphs[0]
            else:
                p = tf_right.add_paragraph()
            p.text = f"• {item}"
            p.font.size = Pt(18)
            p.space_after = Pt(10)
            p.font.color.rgb = RGBColor(51, 51, 51)


def add_section_slide(prs, title):
    """添加章节分隔幻灯片"""
    slide_layout = prs.slide_layouts[6]
    slide = prs.slides.add_slide(slide_layout)

    # 添加背景色块
    shape = slide.shapes.add_shape(
        MSO_SHAPE.RECTANGLE, Inches(1), Inches(2.8), Inches(11.333), Inches(2)
    )
    shape.fill.solid()
    shape.fill.fore_color.rgb = RGBColor(41, 98, 255)
    shape.line.fill.background()

    # 添加章节标题
    title_box = slide.shapes.add_textbox(Inches(1), Inches(3.2), Inches(11.333), Inches(1.2))
    tf = title_box.text_frame
    p = tf.paragraphs[0]
    p.text = title
    p.font.size = Pt(40)
    p.font.bold = True
    p.font.color.rgb = RGBColor(255, 255, 255)
    p.alignment = PP_ALIGN.CENTER


def generate_ppt(lesson_plan, topic, subject, grade_level, output_dir=None):
    """
    根据教案生成PPT

    Args:
        lesson_plan: 教案数据字典
        topic: 课题名称
        subject: 科目
        grade_level: 年级
        output_dir: 输出目录，默认为系统临时目录

    Returns:
        str: 生成的PPT文件路径
    """
    prs = create_presentation()

    # 标题页
    title = lesson_plan.get('title', topic)
    add_title_slide(prs, title, subject, grade_level)

    # 教学目标
    objectives = lesson_plan.get('objectives', [])
    if objectives:
        add_section_slide(prs, "📌 教学目标")
        add_content_slide(prs, "教学目标", objectives)

    # 教学内容
    contents = lesson_plan.get('contents', [])
    if contents:
        add_section_slide(prs, "📚 教学内容")
        for i, content in enumerate(contents):
            content_title = content.get('title', f'第{i+1}节')
            content_desc = content.get('description', '')
            if content_desc:
                # 将描述文本按句子分割
                sentences = [s.strip() for s in content_desc.split('。') if s.strip()]
                if sentences:
                    add_content_slide(prs, content_title, sentences)
                else:
                    add_content_slide(prs, content_title, [content_desc])

    # 课堂练习
    exercises = lesson_plan.get('exercises', [])
    if exercises:
        add_section_slide(prs, "✏️ 课堂练习")
        add_content_slide(prs, "课堂练习", exercises)

    # 课后作业
    homework = lesson_plan.get('homework', [])
    if homework:
        add_section_slide(prs, "📋 课后作业")
        add_content_slide(prs, "课后作业", homework)

    # 总结页
    add_section_slide(prs, "谢谢观看")

    # 保存文件
    if output_dir is None:
        output_dir = os.path.join(os.environ.get('TEMP', '/tmp'), 'lesson_plans')

    os.makedirs(output_dir, exist_ok=True)

    # 生成文件名
    safe_title = "".join(c for c in title if c.isalnum() or c in (' ', '-', '_')).strip()
    safe_title = safe_title[:30] if len(safe_title) > 30 else safe_title
    filename = f"教案_{safe_title}_{datetime.now().strftime('%Y%m%d%H%M%S')}.pptx"
    output_path = os.path.join(output_dir, filename)

    prs.save(output_path)
    return output_path


if __name__ == '__main__':
    if len(sys.argv) < 2:
        print("Usage: python generate_ppt.py <lesson_plan_json>")
        sys.exit(1)

    try:
        # 从命令行参数读取教案JSON
        lesson_plan_json = sys.argv[1]
        lesson_plan = json.loads(lesson_plan_json)

        topic = sys.argv[2] if len(sys.argv) > 2 else '教案'
        subject = sys.argv[3] if len(sys.argv) > 3 else '数学'
        grade_level = sys.argv[4] if len(sys.argv) > 4 else '初一'

        output_path = generate_ppt(lesson_plan, topic, subject, grade_level)
        print(f"PPT生成成功: {output_path}")

    except json.JSONDecodeError as e:
        print(f"JSON解析错误: {e}")
        sys.exit(1)
    except Exception as e:
        print(f"生成失败: {e}")
        sys.exit(1)
