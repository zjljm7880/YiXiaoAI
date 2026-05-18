#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
YiXiaoAi 智能作业批改系统 演讲稿生成器
结构：先功能演示，再设计初衷，最后价值展望
"""

from docx import Document
from docx.shared import Pt, RGBColor, Cm, Inches
from docx.enum.text import WD_PARAGRAPH_ALIGNMENT
from docx.oxml.ns import qn
from docx.oxml import OxmlElement


def set_font(run, size=12, bold=False, color=None, italic=False):
    run.bold = bold
    run.italic = italic
    run.font.size = Pt(size)
    run.font.name = '微软雅黑'
    run._r.rPr.rFonts.set(qn('w:eastAsia'), '微软雅黑')
    if color:
        run.font.color.rgb = RGBColor(*color)


def add_para(doc, text, size=12, bold=False, color=None, italic=False,
             align=WD_PARAGRAPH_ALIGNMENT.LEFT,
             space_before=0, space_after=6, indent=0):
    p = doc.add_paragraph()
    p.alignment = align
    p.paragraph_format.space_before = Pt(space_before)
    p.paragraph_format.space_after = Pt(space_after)
    if indent:
        p.paragraph_format.left_indent = Cm(indent)
    run = p.add_run(text)
    set_font(run, size=size, bold=bold, color=color, italic=italic)
    return p


def add_title(doc, text):
    """大标题"""
    add_para(doc, text, size=20, bold=True,
             color=(0x2E, 0x75, 0xB6),
             align=WD_PARAGRAPH_ALIGNMENT.CENTER,
             space_before=0, space_after=4)


def add_h1(doc, text):
    """一级段落标题（带序号）"""
    add_para(doc, text, size=14, bold=True,
             color=(0x1F, 0x49, 0x7D),
             space_before=16, space_after=6)


def add_h2(doc, text):
    """二级小标题"""
    add_para(doc, text, size=12, bold=True,
             color=(0x2E, 0x75, 0xB6),
             space_before=10, space_after=4)


def add_body(doc, text, indent=0):
    """正文段落（首行缩进2字符）"""
    p = doc.add_paragraph()
    p.alignment = WD_PARAGRAPH_ALIGNMENT.JUSTIFY
    p.paragraph_format.space_before = Pt(0)
    p.paragraph_format.space_after = Pt(6)
    p.paragraph_format.first_line_indent = Cm(0.85)  # 约2字符
    if indent:
        p.paragraph_format.left_indent = Cm(indent)
    run = p.add_run(text)
    set_font(run, size=12)
    return p


def add_note(doc, text):
    """旁注/提示文字（浅灰色，缩进）"""
    p = doc.add_paragraph()
    p.alignment = WD_PARAGRAPH_ALIGNMENT.LEFT
    p.paragraph_format.space_before = Pt(0)
    p.paragraph_format.space_after = Pt(4)
    p.paragraph_format.left_indent = Cm(1.2)
    run = p.add_run(f'【{text}】')
    set_font(run, size=10, italic=True, color=(0x70, 0x70, 0x70))
    return p


def add_divider(doc):
    """分割线段落"""
    p = doc.add_paragraph()
    p.paragraph_format.space_before = Pt(8)
    p.paragraph_format.space_after = Pt(8)
    pPr = p._p.get_or_add_pPr()
    pBdr = OxmlElement('w:pBdr')
    bottom = OxmlElement('w:bottom')
    bottom.set(qn('w:val'), 'single')
    bottom.set(qn('w:sz'), '6')
    bottom.set(qn('w:space'), '1')
    bottom.set(qn('w:color'), 'BDD7EE')
    pBdr.append(bottom)
    pPr.append(pBdr)


def generate():
    doc = Document()

    # 全局默认样式
    style = doc.styles['Normal']
    style.font.name = '微软雅黑'
    style.element.rPr.rFonts.set(qn('w:eastAsia'), '微软雅黑')
    style.font.size = Pt(12)

    # 页边距
    for section in doc.sections:
        section.top_margin    = Cm(2.5)
        section.bottom_margin = Cm(2.5)
        section.left_margin   = Cm(3.0)
        section.right_margin  = Cm(3.0)

    # ───────────────────────────────────────────
    # 封面信息
    # ───────────────────────────────────────────
    add_para(doc, '', space_before=0, space_after=20)  # 顶部留白
    add_title(doc, 'YiXiaoAi 智能作业批改系统')
    add_para(doc, '演  讲  稿', size=16, bold=True,
             align=WD_PARAGRAPH_ALIGNMENT.CENTER, space_before=4, space_after=4)
    add_para(doc, '（配音文字稿 · 建议录制配音后再匹配画面）', size=10, italic=True,
             color=(0x70, 0x70, 0x70),
             align=WD_PARAGRAPH_ALIGNMENT.CENTER, space_before=0, space_after=30)

    add_divider(doc)

    # ───────────────────────────────────────────
    # 【开场】
    # ───────────────────────────────────────────
    add_h1(doc, '【开场】')
    add_body(doc,
        '大家好！今天我要向大家介绍的，是一款我们自主研发的智能教育辅助工具——'
        'YiXiaoAi 智能作业批改系统。')
    add_body(doc,
        '接下来，我先带大家看看这套系统能做什么，再来聊聊我们当初为什么要做它。')
    add_note(doc, '画面建议：系统首页或Logo动画')

    add_divider(doc)

    # ───────────────────────────────────────────
    # 第一部分：系统功能演示
    # ───────────────────────────────────────────
    add_h1(doc, '第一部分  系统功能演示')

    # 1.1
    add_h2(doc, '一、上传作业，一键发起批改')
    add_body(doc,
        '首先是最核心的功能——智能批改。教师只需在系统中选择对应的班级和学生，'
        '拍照上传作业图片，系统便会自动发起批改任务，整个提交过程不超过30秒。')
    add_body(doc,
        '系统在后台调用多个AI接口协同工作：先对试卷进行文档解析，识别印刷体与'
        '手写体内容；再对每道题目进行切割定位；最后调用百度智能批改接口，逐题判断'
        '对错，并给出错误原因。')
    add_note(doc, '画面建议：演示上传图片→提交→等待→结果展示的完整流程')

    # 1.2
    add_h2(doc, '二、批改结果展示')
    add_body(doc,
        '批改完成后，系统会将结果清晰呈现：每道题的正确与否、得分情况，以及对于'
        '错题的简要原因说明，教师可一目了然地看到整份作业的批改详情，也可在此基础'
        '上进行人工复核与微调。')
    add_note(doc, '画面建议：批改结果页面截图，标注各题状态')

    # 1.3
    add_h2(doc, '三、个性化学习报告自动生成')
    add_body(doc,
        '这是我认为系统最有价值的功能之一。')
    add_body(doc,
        '系统自动批改试卷后，会依据每位学生在各知识点上的掌握情况，生成一份'
        '个性化学习报告。报告内容涵盖：错误类型分布、薄弱知识点归纳、'
        '针对性改进建议，以及相似题目的练习推荐。')
    add_body(doc,
        '这份报告既能为教师开展分层教学、精准辅导提供数据支撑，'
        '也能帮助教师更清晰、更全面地掌握每位学生的知识薄弱点与学习现状，'
        '从而在后续教学工作中便于精准因材施教、高效开展针对性教学，'
        '大幅提升教学质量与辅导效率。')
    add_note(doc, '画面建议：学习报告页面，展示知识点分布图表和改进建议')

    # 1.4
    add_h2(doc, '四、错题本自动归档')
    add_body(doc,
        '系统会将每次批改中识别到的错题，按科目、知识点和错误类型自动归档，'
        '形成专属错题本。学生和家长可以随时查阅，还支持导出打印，方便课后复习。')
    add_note(doc, '画面建议：错题本列表页，展示分类筛选功能')

    # 1.5
    add_h2(doc, '五、教案辅助生成')
    add_body(doc,
        '针对教师备课需求，系统还集成了教案辅助生成功能。教师输入课题名称、'
        '年级、学科，系统便能调用大模型自动生成教案框架草稿，节省备课时间，'
        '让教师将精力集中在内容的打磨与课堂的互动上。')
    add_note(doc, '画面建议：教案生成页面操作演示')

    # 1.6
    add_h2(doc, '六、多端访问，家校协同')
    add_body(doc,
        '系统支持教师端（PC网页/后台）、学生端（H5移动网页）和家长端（微信小程序）'
        '三种访问方式，实现家校数据同步。家长可随时通过手机查看孩子的批改结果和'
        '学习报告，真正做到家校协同、共同关注学生成长。')
    add_note(doc, '画面建议：三端界面对比展示')

    add_divider(doc)

    # ───────────────────────────────────────────
    # 第二部分：设计初衷与背景
    # ───────────────────────────────────────────
    add_h1(doc, '第二部分  设计初衷——我们为什么要做这套系统？')

    add_body(doc,
        '看完功能演示，相信大家对系统能做什么已经有了直观的印象。'
        '接下来，我想跟大家聊聊我们当初为什么要做这套系统。')

    add_h2(doc, '一、来自课堂的真实困惑')
    add_body(doc,
        '作业批改，是每一位一线教师每天都要面对的工作。'
        '对于班额较大的班级，单科教师每天批改的作业少则几十份，多则上百份；'
        '加上多个班级的轮流批改、错题统计、反馈发放……')
    add_body(doc,
        '大量时间和精力被消耗在这些高度重复、机械性的环节上，'
        '留给教学设计、个别辅导、和学生深度沟通的时间反而越来越少。')
    add_body(doc,
        '这并不是个别现象。我们在与多位一线教师交流后发现，'
        '这一痛点在各学校中普遍存在，尤其在毕业年级和大班额班级中更为突出。')

    add_h2(doc, '二、AI技术带来的新可能')
    add_body(doc,
        '近年来，AI技术在图像识别、文字理解、内容生成等领域取得了长足进步。'
        '百度AI开放平台推出了专门面向教育场景的智能批改接口，'
        '能够识别手写体和印刷体，支持多种题型的自动评判。')
    add_body(doc,
        '我们意识到，这正是解决作业批改痛点的技术时机。'
        '于是，我们将百度的多个AI接口整合到一个统一的教育管理平台中，'
        '形成了这套完整的YiXiaoAi智能作业批改系统。')

    add_h2(doc, '三、目标：让技术真正服务于教学')
    add_body(doc,
        '我们的目标不是用AI替代教师，而是让AI承担那些重复性高、'
        '机械性强的批改工作，把时间还给教师，让教师把精力放在'
        '更有价值的地方——课堂设计、学生引导、和因材施教。')
    add_body(doc,
        '同时，通过数据积累和智能分析，帮助教师更清晰地看见每一个学生，'
        '让教学决策有据可依，而不是仅凭经验和直觉。')

    add_divider(doc)

    # ───────────────────────────────────────────
    # 第三部分：技术实现简述
    # ───────────────────────────────────────────
    add_h1(doc, '第三部分  技术实现简述')
    add_body(doc,
        '系统基于 Yii2 高级框架（RageFrame3）开发，后端集成了百度AI开放平台的'
        '五个核心接口：PaddleVL文档解析、PaperCut试卷切题、'
        'correct_edu智能批改、DocAnalysis文档识别，以及千帆大模型（ERNIE-4.0）。')
    add_body(doc,
        '各接口通过自研的"数据融合服务"（DataFusionService）进行统一协调和结果整合，'
        '确保多源数据的准确对齐；异步队列机制（Redis Queue）则保障了高并发场景下的'
        '系统稳定性，用户无需长时间等待。')
    add_body(doc,
        '整套系统代码结构清晰，采用插件化架构，各功能模块独立可扩展，'
        '具备良好的可复现性和二次开发基础。')
    add_note(doc, '画面建议：系统架构示意图，简洁展示各层关系')

    add_divider(doc)

    # ───────────────────────────────────────────
    # 第四部分：应用效果与展望
    # ───────────────────────────────────────────
    add_h1(doc, '第四部分  应用效果与未来展望')

    add_h2(doc, '一、初步应用反馈')
    add_body(doc,
        '系统目前已在小范围内进行了试点使用。参与试用的教师普遍反映，'
        '使用系统后，在客观题批改方面所需投入的时间明显减少，'
        '能够将更多精力用于主观题的点评和课堂教学的准备工作。')
    add_body(doc,
        '学生和家长对即时反馈功能的满意度较高，尤其是家长端的学习报告，'
        '让家长对孩子的学习情况有了更直观的了解。')
    add_para(doc,
        '注：以上反馈来源于试点阶段的定性访谈，后续将通过更大规模的使用数据'
        '进行量化评估。',
        size=10, italic=True, color=(0x80, 0x80, 0x80), space_before=0, space_after=6)

    add_h2(doc, '二、未来改进方向')
    add_body(doc,
        '当然，系统目前还存在一些不足，例如：手写体识别在笔迹潦草时准确率'
        '有待提升；对于作文、开放题等主观题的评判能力尚不完善。')
    add_body(doc,
        '接下来，我们计划从以下几个方向持续迭代：')
    # 手动添加几条改进措施
    for item in [
        '引入更强的手写体识别模型，提升复杂笔迹的识别准确率；',
        '逐步扩展主观题评分能力，探索AI辅助作文批改的可行路径；',
        '建立本地化题库与知识图谱，减少对外部API的单一依赖；',
        '持续优化学习报告的个性化程度，真正做到"千人千报"。',
    ]:
        p = doc.add_paragraph()
        p.paragraph_format.left_indent = Cm(1.2)
        p.paragraph_format.first_line_indent = Cm(-0.6)
        p.paragraph_format.space_after = Pt(4)
        run = p.add_run(f'• {item}')
        set_font(run, size=12)

    add_divider(doc)

    # ───────────────────────────────────────────
    # 结语
    # ───────────────────────────────────────────
    add_h1(doc, '【结语】')
    add_body(doc,
        '我们相信，好的技术应当是无声的——它不应该喧宾夺主，'
        '而是默默做好那些繁琐的事，把更多的空间留给人与人之间真实的教育。')
    add_body(doc,
        'YiXiaoAi，目前还在成长中。但我们坚定地认为，这个方向是对的。')
    add_body(doc,
        '谢谢大家！欢迎体验，也期待您的宝贵意见。')
    add_note(doc, '画面建议：系统二维码 / 联系方式 / 致谢页')

    # ───────────────────────────────────────────
    # 保存
    # ───────────────────────────────────────────
    out = '/Users/liujiaming/Desktop/YiXiaoAi演讲稿.docx'
    doc.save(out)
    print(f'✅ 演讲稿已生成：{out}')
    return out


if __name__ == '__main__':
    generate()
