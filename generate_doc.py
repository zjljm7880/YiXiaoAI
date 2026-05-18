#!/usr/bin/env python3
# -*- coding: utf-8 -*-

from docx import Document
from docx.enum.text import WD_ALIGN_PARAGRAPH

def main():
    doc = Document()
    
    # Title
    title = doc.add_heading('YiXiaoAi 智能作业批改系统 — 功能架构说明', level=0)
    title.alignment = WD_ALIGN_PARAGRAPH.CENTER
    
    # Section 1
    doc.add_paragraph()
    doc.add_paragraph('一、智能批改引擎（核心能力）', style='Heading 1')
    doc.add_paragraph('智能批改引擎是本系统的核心能力模块，负责处理所有与作业批改相关的 AI 任务。主要功能如下：', style='Normal')
    doc.add_paragraph('1. 多模态识别：支持拍照上传、高拍仪实时拍摄、图片批量导入等多种输入方式，能够处理不同来源的作业素材。', style='Normal')
    doc.add_paragraph('2. 试卷切题：自动将整张作业图片智能切分为单道题目，精准定位每道题的答题区域。', style='Normal')
    doc.add_paragraph('3. AI 批改：对客观题进行自动判分，对主观题提供评分建议，支持多种题型的智能识别与批改。', style='Normal')
    doc.add_paragraph('4. 手写识别：精准识别学生手写答案内容，支持多种字体和书写风格。', style='Normal')
    doc.add_paragraph('5. 结果标注：在原图上标注对错符号、得分点、错题位置等，直观展示批改结果。', style='Normal')
    doc.add_paragraph('6. 多模型融合：融合百度 OCR、千帆大模型、PaddleVL 等多种 AI 能力，根据题型自动选择最优模型。', style='Normal')
    doc.add_paragraph('7. 异步处理：采用后台队列处理机制，用户上传后立即返回，结果完成后通过消息通知用户。', style='Normal')
    
    # Section 2
    doc.add_paragraph('二、作业管理', style='Heading 1')
    doc.add_paragraph('作业管理模块负责教师与学生之间作业的全流程管理。主要功能如下：', style='Normal')
    doc.add_paragraph('1. 作业发布：教师可发布作业，支持文字、图片、附件等多种形式，满足不同学科的作业需求。', style='Normal')
    doc.add_paragraph('2. 作业提交：学生可通过拍照上传方式提交作业，支持批量上传多张图片，方便整理多页作业。', style='Normal')
    doc.add_paragraph('3. 作业追踪：教师可查看班级/个人的作业提交进度和完成率，及时了解学生作业情况。', style='Normal')
    doc.add_paragraph('4. 批改进度：实时追踪每道题的批改状态，让用户清楚了解当前批改进度。', style='Normal')
    doc.add_paragraph('5. 成绩汇总：自动统计作业总分、平均分、最高分、最低分等数据，生成成绩报表。', style='Normal')
    
    # Section 3
    doc.add_paragraph('三、错题本管理', style='Heading 1')
    doc.add_paragraph('错题本管理模块帮助学生系统化地整理和管理错题，促进知识巩固。主要功能如下：', style='Normal')
    doc.add_paragraph('1. 自动归集：批改完成后自动提取错题，无需手动操作，减轻学生负担。', style='Normal')
    doc.add_paragraph('2. 错题分类：按知识点、科目、错误类型自动归类错题，方便针对性复习。', style='Normal')
    doc.add_paragraph('3. 错题详情：展示原题、学生答案、正确答案、详细解析等完整信息。', style='Normal')
    doc.add_paragraph('4. 错题统计：统计错题数量、错误率、高频错题等数据，帮助学生了解薄弱环节。', style='Normal')
    doc.add_paragraph('5. 掌握标记：学生可标记错题已掌握，系统自动追踪掌握进度，形成个性化复习路径。', style='Normal')
    doc.add_paragraph('6. 错题回顾：按时间或知识点维度回顾错题，支持错题重做和对比分析。', style='Normal')
    
    # Section 4
    doc.add_paragraph('四、个性化练习', style='Heading 1')
    doc.add_paragraph('个性化练习模块根据学生的错题情况，提供针对性的练习推荐。主要功能如下：', style='Normal')
    doc.add_paragraph('1. 智能出题：根据错题知识点，AI 自动生成同类型练习题，确保练习内容与薄弱环节匹配。', style='Normal')
    doc.add_paragraph('2. 难度匹配：根据学生当前水平自动调整题目难度，避免过难或过易，保持适当挑战性。', style='Normal')
    doc.add_paragraph('3. 练习推送：将个性化练习精准推送给学生端，确保每位学生获得适合自己的练习内容。', style='Normal')
    doc.add_paragraph('4. 练习提交：学生拍照提交练习答案，支持多种提交方式。', style='Normal')
    doc.add_paragraph('5. 练习批改：自动批改练习，反馈对错与解析，帮助学生及时巩固。', style='Normal')
    doc.add_paragraph('6. 效果追踪：追踪练习正确率，评估巩固效果，动态调整后续练习策略。', style='Normal')
    
    # Section 5
    doc.add_paragraph('五、学情分析与报告', style='Heading 1')
    doc.add_paragraph('学情分析与报告模块通过数据分析，为教师、学生和家长提供全方位的学习洞察。主要功能如下：', style='Normal')
    doc.add_paragraph('1. 班级学情：分析班级整体正确率、薄弱知识点分布、需重点讲解题型，辅助教师调整教学策略。', style='Normal')
    doc.add_paragraph('2. 个人学情：展示每位学生的正确率趋势、易错题型、进步曲线，帮助学生了解自身学习状态。', style='Normal')
    doc.add_paragraph('3. 科目对比：对各科目表现进行对比分析，帮助学生发现学科差异，合理分配学习时间。', style='Normal')
    doc.add_paragraph('4. 学习报告：自动生成日/周/月学习报告，汇总学习数据，呈现学习成果。', style='Normal')
    doc.add_paragraph('5. AI 分析：基于 AI 生成个性化学习建议，为学生提供针对性的改进方案。', style='Normal')
    doc.add_paragraph('6. 家长报告：家长端可查看孩子学习情况汇总，及时了解孩子学习进展。', style='Normal')
    
    # Section 6
    doc.add_paragraph('六、教学管理工具', style='Heading 1')
    doc.add_paragraph('教学管理工具模块为教师提供全方位的教学辅助功能。主要功能如下：', style='Normal')
    doc.add_paragraph('1. 教师管理：维护教师信息、分配科目、管理班级关系。', style='Normal')
    doc.add_paragraph('2. 班级管理：创建班级、管理学生加入/移除、设置年级信息。', style='Normal')
    doc.add_paragraph('3. 学生管理：维护学生档案、绑定年级班级、建立学习档案。', style='Normal')
    doc.add_paragraph('4. 科目管理：维护科目体系、管理知识点层级结构。', style='Normal')
    doc.add_paragraph('5. 教案生成：AI 根据课题自动生成教学设计，辅助教师备课。', style='Normal')
    doc.add_paragraph('6. 试卷生成：AI 根据知识点和难度自动生成试卷，提高出题效率。', style='Normal')
    doc.add_paragraph('7. 考试管理：考试创建、学生参加管理、成绩记录与分析。', style='Normal')
    
    # Section 7
    doc.add_paragraph('七、题库系统', style='Heading 1')
    doc.add_paragraph('题库系统是本系统的知识基础，为 AI 批改和个性化练习提供题目支撑。主要功能如下：', style='Normal')
    doc.add_paragraph('1. 题目管理：支持题目的增删改查和分类管理，建立统一的题目资源库。', style='Normal')
    doc.add_paragraph('2. 知识点关联：建立题目与知识点的多对多关联，实现题目与知识体系的精准映射。', style='Normal')
    doc.add_paragraph('3. 题目分类：按科目、年级、题型、难度等多维度分类，方便检索和使用。', style='Normal')
    doc.add_paragraph('4. 答题记录：记录学生每题的答题情况，为学情分析提供数据基础。', style='Normal')
    doc.add_paragraph('5. 题目来源：标注题目来源（原创、AI 生成、导入），便于题目质量管理和版权追溯。', style='Normal')
    
    # Section 8
    doc.add_paragraph('八、用户角色体系', style='Heading 1')
    doc.add_paragraph('系统面向三类用户角色设计，满足不同角色的使用需求。各角色核心功能如下：', style='Normal')
    doc.add_paragraph('1. 教师：负责作业发布、批改复核、学情查看、教案生成、试卷生成、题库管理等教学管理工作。', style='Normal')
    doc.add_paragraph('2. 学生：负责作业提交、错题本管理、个性化练习完成、个人报告查看等学习相关功能。', style='Normal')
    doc.add_paragraph('3. 家长：可查看孩子作业情况、错题汇总、学习报告等，及时了解孩子学习进展。', style='Normal')
    
    # Section 9
    doc.add_paragraph('九、核心业务流程', style='Heading 1')
    doc.add_paragraph('系统的核心业务流程如下：', style='Normal')
    doc.add_paragraph('教师发布作业 → 学生拍照提交 → AI 自动批改 → 教师复核 → 错题自动归集 → 个性化练习推送 → 学生完成练习 → 学情报告生成 → 家长查看 → 教师调整教学策略', style='Normal')
    
    # Save
    output_path = '/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/YiXiaoAi_功能架构说明_纯文本版.docx'
    doc.save(output_path)
    print(f"Document saved to: {output_path}")

if __name__ == '__main__':
    main()
