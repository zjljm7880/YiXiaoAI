const pptxgen = require("pptxgenjs");
const fs = require("fs");
const path = require("path");

// 创建演示文稿
let pres = new pptxgen();
pres.layout = 'LAYOUT_16x9';
pres.author = 'YiXiaoAi Team';
pres.title = 'YiXiaoAi 智能作业批改系统';

// 定义配色方案 - 教育科技风格 (蓝绿色系)
const colors = {
    primary: "0D9488",      // 深青色
    secondary: "14B8A6",    // 中青色
    accent: "5EEAD4",       // 浅青色
    dark: "134E4A",         // 暗青色
    light: "F0FDFA",        // 极浅青
    white: "FFFFFF",
    gray: "64748B",
    text: "1E293B"
};

// 图片路径
const imgPath = "/Users/liujiaming/Sites/localhost/WWW/YiXiaoAi/web/resources/img/";

// 辅助函数：创建带阴影的形状
function makeShadow() {
    return { type: "outer", blur: 6, offset: 2, color: "000000", opacity: 0.15 };
}

// ========== 第1页：封面 ==========
let slide1 = pres.addSlide();
slide1.background = { color: colors.dark };

// 装饰形状
slide1.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 5.625,
    fill: { color: colors.dark }
});

// 左侧装饰条
slide1.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 0.15, h: 5.625,
    fill: { color: colors.accent }
});

// Logo区域（如果有的话）
slide1.addShape(pres.shapes.OVAL, {
    x: 4.25, y: 0.8, w: 1.5, h: 1.5,
    fill: { color: colors.secondary },
    shadow: makeShadow()
});

// 标题
slide1.addText("YiXiaoAi", {
    x: 1, y: 2.5, w: 8, h: 0.8,
    fontSize: 48, bold: true, color: colors.white,
    align: "center", fontFace: "Arial Black"
});

// 副标题
slide1.addText("智能作业批改系统", {
    x: 1, y: 3.3, w: 8, h: 0.6,
    fontSize: 28, color: colors.accent,
    align: "center", fontFace: "Arial"
});

// 底部说明
slide1.addText("让AI承担重复工作，把时间还给教师", {
    x: 1, y: 4.2, w: 8, h: 0.5,
    fontSize: 16, color: "94A3B8",
    align: "center", italic: true
});

// ========== 第2页：开场 ==========
let slide2 = pres.addSlide();
slide2.background = { color: colors.light };

// 顶部装饰
slide2.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.primary }
});

// 标题
slide2.addText("开场", {
    x: 0.5, y: 0.4, w: 9, h: 0.6,
    fontSize: 36, bold: true, color: colors.dark,
    fontFace: "Arial Black"
});

// 内容卡片
slide2.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 1.2, w: 9, h: 3.8,
    fill: { color: colors.white },
    shadow: makeShadow()
});

slide2.addText([
    { text: "大家好！", options: { breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "今天我要向大家介绍的，是一款我们自主研发的智能教育辅助工具——", options: { breakLine: true } },
    { text: "YiXiaoAi 智能作业批改系统", options: { bold: true, color: colors.primary, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "接下来，我先带大家看看这套系统能做什么，", options: { breakLine: true } },
    { text: "再来聊聊我们当初为什么要做它。", options: { breakLine: true } }
], {
    x: 0.8, y: 1.5, w: 8.4, h: 3.2,
    fontSize: 20, color: colors.text,
    fontFace: "Arial"
});

// 底部提示
slide2.addText("【画面建议：系统首页或Logo动画】", {
    x: 0.5, y: 5.1, w: 9, h: 0.4,
    fontSize: 12, color: colors.gray, italic: true
});

// ========== 第3页：功能演示 - 标题页 ==========
let slide3 = pres.addSlide();
slide3.background = { color: colors.primary };

slide3.addText("第一部分", {
    x: 0.5, y: 1.8, w: 9, h: 0.6,
    fontSize: 24, color: colors.accent,
    align: "center"
});

slide3.addText("系统功能演示", {
    x: 0.5, y: 2.4, w: 9, h: 0.9,
    fontSize: 44, bold: true, color: colors.white,
    align: "center", fontFace: "Arial Black"
});

// 装饰圆圈
slide3.addShape(pres.shapes.OVAL, {
    x: 3.5, y: 3.8, w: 0.4, h: 0.4,
    fill: { color: colors.accent }
});
slide3.addShape(pres.shapes.OVAL, {
    x: 4.3, y: 3.8, w: 0.4, h: 0.4,
    fill: { color: colors.accent, transparency: 60 }
});
slide3.addShape(pres.shapes.OVAL, {
    x: 5.1, y: 3.8, w: 0.4, h: 0.4,
    fill: { color: colors.accent, transparency: 30 }
});

// ========== 第4页：功能1 - 上传作业 ==========
let slide4 = pres.addSlide();
slide4.background = { color: colors.light };

// 顶部装饰条
slide4.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.primary }
});

// 左侧序号
slide4.addShape(pres.shapes.OVAL, {
    x: 0.5, y: 0.4, w: 0.6, h: 0.6,
    fill: { color: colors.primary }
});
slide4.addText("1", {
    x: 0.5, y: 0.45, w: 0.6, h: 0.5,
    fontSize: 24, bold: true, color: colors.white,
    align: "center", valign: "middle"
});

// 标题
slide4.addText("上传作业，一键发起批改", {
    x: 1.3, y: 0.45, w: 8, h: 0.6,
    fontSize: 28, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// 内容区域 - 左列
slide4.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 1.2, w: 4.2, h: 3.6,
    fill: { color: colors.white },
    shadow: makeShadow()
});

slide4.addText([
    { text: "核心功能", options: { bold: true, color: colors.primary, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "• 选择班级和学生", options: { bullet: true, breakLine: true } },
    { text: "• 拍照上传作业图片", options: { bullet: true, breakLine: true } },
    { text: "• 自动发起批改任务", options: { bullet: true, breakLine: true } },
    { text: "• 提交过程 < 30秒", options: { bullet: true, breakLine: true } }
], {
    x: 0.8, y: 1.5, w: 3.6, h: 3,
    fontSize: 16, color: colors.text
});

// 右列 - AI工作流程
slide4.addShape(pres.shapes.RECTANGLE, {
    x: 5.3, y: 1.2, w: 4.2, h: 3.6,
    fill: { color: colors.white },
    shadow: makeShadow()
});

slide4.addText([
    { text: "AI协同工作流程", options: { bold: true, color: colors.primary, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "1. 文档解析", options: { breakLine: true } },
    { text: "   识别印刷体与手写体", options: { color: colors.gray, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "2. 试卷切题", options: { breakLine: true } },
    { text: "   每道题目切割定位", options: { color: colors.gray, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "3. 智能批改", options: { breakLine: true } },
    { text: "   逐题判断对错，给出原因", options: { color: colors.gray, breakLine: true } }
], {
    x: 5.6, y: 1.5, w: 3.6, h: 3,
    fontSize: 14, color: colors.text
});

// 底部提示
slide4.addText("【画面建议：演示上传图片→提交→等待→结果展示的完整流程】", {
    x: 0.5, y: 5.1, w: 9, h: 0.4,
    fontSize: 12, color: colors.gray, italic: true
});

// ========== 第5页：功能2 - 批改结果展示 ==========
let slide5 = pres.addSlide();
slide5.background = { color: colors.light };

// 顶部装饰条
slide5.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.primary }
});

// 左侧序号
slide5.addShape(pres.shapes.OVAL, {
    x: 0.5, y: 0.4, w: 0.6, h: 0.6,
    fill: { color: colors.primary }
});
slide5.addText("2", {
    x: 0.5, y: 0.45, w: 0.6, h: 0.5,
    fontSize: 24, bold: true, color: colors.white,
    align: "center", valign: "middle"
});

// 标题
slide5.addText("批改结果展示", {
    x: 1.3, y: 0.45, w: 8, h: 0.6,
    fontSize: 28, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// 内容卡片
slide5.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 1.2, w: 9, h: 3.6,
    fill: { color: colors.white },
    shadow: makeShadow()
});

// 结果展示模拟
slide5.addText("批改完成后，系统清晰呈现：", {
    x: 0.8, y: 1.5, w: 8.4, h: 0.4,
    fontSize: 18, color: colors.text
});

// 三个结果卡片
const resultItems = [
    { icon: "✓", title: "正确/错误", desc: "每道题的对错状态", color: "22C55E" },
    { icon: "★", title: "得分情况", desc: "各题得分一目了然", color: "F59E0B" },
    { icon: "?", title: "错误原因", desc: "错题简要说明", color: "EF4444" }
];

resultItems.forEach((item, idx) => {
    const x = 0.8 + idx * 3;
    slide5.addShape(pres.shapes.RECTANGLE, {
        x: x, y: 2.2, w: 2.6, h: 2.2,
        fill: { color: colors.light },
        shadow: makeShadow()
    });
    
    slide5.addShape(pres.shapes.OVAL, {
        x: x + 0.9, y: 2.4, w: 0.8, h: 0.8,
        fill: { color: item.color }
    });
    
    slide5.addText(item.title, {
        x: x, y: 3.3, w: 2.6, h: 0.4,
        fontSize: 16, bold: true, color: colors.dark,
        align: "center"
    });
    
    slide5.addText(item.desc, {
        x: x, y: 3.7, w: 2.6, h: 0.5,
        fontSize: 12, color: colors.gray,
        align: "center"
    });
});

// 底部提示
slide5.addText("【画面建议：批改结果页面截图，标注各题状态】", {
    x: 0.5, y: 5.1, w: 9, h: 0.4,
    fontSize: 12, color: colors.gray, italic: true
});

// ========== 第6页：功能3 - 个性化学习报告 ==========
let slide6 = pres.addSlide();
slide6.background = { color: colors.light };

// 顶部装饰条
slide6.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.primary }
});

// 左侧序号
slide6.addShape(pres.shapes.OVAL, {
    x: 0.5, y: 0.4, w: 0.6, h: 0.6,
    fill: { color: colors.primary }
});
slide6.addText("3", {
    x: 0.5, y: 0.45, w: 0.6, h: 0.5,
    fontSize: 24, bold: true, color: colors.white,
    align: "center", valign: "middle"
});

// 标题
slide6.addText("个性化学习报告自动生成", {
    x: 1.3, y: 0.45, w: 8, h: 0.6,
    fontSize: 28, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// 核心价值标签
slide6.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 1.1, w: 2.5, h: 0.4,
    fill: { color: colors.accent }
});
slide6.addText("★ 系统最有价值的功能", {
    x: 0.5, y: 1.12, w: 2.5, h: 0.36,
    fontSize: 12, bold: true, color: colors.dark,
    align: "center"
});

// 报告内容列表
slide6.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 1.7, w: 4.5, h: 3.2,
    fill: { color: colors.white },
    shadow: makeShadow()
});

slide6.addText([
    { text: "报告内容涵盖：", options: { bold: true, color: colors.primary, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "• 错误类型分布", options: { bullet: true, breakLine: true } },
    { text: "• 薄弱知识点归纳", options: { bullet: true, breakLine: true } },
    { text: "• 针对性改进建议", options: { bullet: true, breakLine: true } },
    { text: "• 相似题目练习推荐", options: { bullet: true, breakLine: true } }
], {
    x: 0.8, y: 2, w: 4, h: 2.6,
    fontSize: 16, color: colors.text
});

// 价值说明
slide6.addShape(pres.shapes.RECTANGLE, {
    x: 5.3, y: 1.7, w: 4.2, h: 3.2,
    fill: { color: colors.primary }
});

slide6.addText([
    { text: "核心价值", options: { bold: true, color: colors.white, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "为教师开展分层教学、", options: { color: colors.accent, breakLine: true } },
    { text: "精准辅导提供数据支撑", options: { color: colors.accent, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "帮助教师更清晰、更全面地", options: { color: colors.white, breakLine: true } },
    { text: "掌握每位学生的知识薄弱点", options: { color: colors.white, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "便于精准因材施教", options: { bold: true, color: colors.accent, breakLine: true } },
    { text: "高效开展针对性教学", options: { bold: true, color: colors.accent, breakLine: true } }
], {
    x: 5.6, y: 2, w: 3.6, h: 2.6,
    fontSize: 14, color: colors.white
});

// 底部提示
slide6.addText("【画面建议：学习报告页面，展示知识点分布图表和改进建议】", {
    x: 0.5, y: 5.1, w: 9, h: 0.4,
    fontSize: 12, color: colors.gray, italic: true
});

// ========== 第7页：功能4 - 错题本 ==========
let slide7 = pres.addSlide();
slide7.background = { color: colors.light };

// 顶部装饰条
slide7.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.primary }
});

// 左侧序号
slide7.addShape(pres.shapes.OVAL, {
    x: 0.5, y: 0.4, w: 0.6, h: 0.6,
    fill: { color: colors.primary }
});
slide7.addText("4", {
    x: 0.5, y: 0.45, w: 0.6, h: 0.5,
    fontSize: 24, bold: true, color: colors.white,
    align: "center", valign: "middle"
});

// 标题
slide7.addText("错题本自动归档", {
    x: 1.3, y: 0.45, w: 8, h: 0.6,
    fontSize: 28, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// 内容卡片
slide7.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 1.2, w: 9, h: 3.6,
    fill: { color: colors.white },
    shadow: makeShadow()
});

// 自动归档说明
slide7.addText("每次批改中识别到的错题，按以下维度自动归档：", {
    x: 0.8, y: 1.5, w: 8.4, h: 0.4,
    fontSize: 16, color: colors.text
});

// 三个分类维度
const archiveItems = [
    { title: "科目", desc: "数学、语文、英语...", icon: "📚" },
    { title: "知识点", desc: "函数、几何、代数...", icon: "🎯" },
    { title: "错误类型", desc: "计算错误、概念不清...", icon: "📝" }
];

archiveItems.forEach((item, idx) => {
    const x = 0.8 + idx * 3;
    slide7.addShape(pres.shapes.RECTANGLE, {
        x: x, y: 2.1, w: 2.6, h: 2.2,
        fill: { color: colors.light }
    });
    
    slide7.addText(item.title, {
        x: x, y: 2.3, w: 2.6, h: 0.5,
        fontSize: 20, bold: true, color: colors.primary,
        align: "center"
    });
    
    slide7.addText(item.desc, {
        x: x, y: 2.9, w: 2.6, h: 0.8,
        fontSize: 14, color: colors.gray,
        align: "center"
    });
});

// 底部功能说明
slide7.addText("✓ 学生和家长随时查阅    ✓ 支持导出打印    ✓ 方便课后复习", {
    x: 0.8, y: 4.5, w: 8.4, h: 0.4,
    fontSize: 14, color: colors.text,
    align: "center"
});

// 底部提示
slide7.addText("【画面建议：错题本列表页，展示分类筛选功能】", {
    x: 0.5, y: 5.1, w: 9, h: 0.4,
    fontSize: 12, color: colors.gray, italic: true
});

// ========== 第8页：功能5 - 教案辅助生成 ==========
let slide8 = pres.addSlide();
slide8.background = { color: colors.light };

// 顶部装饰条
slide8.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.primary }
});

// 左侧序号
slide8.addShape(pres.shapes.OVAL, {
    x: 0.5, y: 0.4, w: 0.6, h: 0.6,
    fill: { color: colors.primary }
});
slide8.addText("5", {
    x: 0.5, y: 0.45, w: 0.6, h: 0.5,
    fontSize: 24, bold: true, color: colors.white,
    align: "center", valign: "middle"
});

// 标题
slide8.addText("教案辅助生成", {
    x: 1.3, y: 0.45, w: 8, h: 0.6,
    fontSize: 28, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// 左侧输入说明
slide8.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 1.2, w: 4, h: 3.6,
    fill: { color: colors.white },
    shadow: makeShadow()
});

slide8.addText([
    { text: "教师输入", options: { bold: true, color: colors.primary, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "• 课题名称", options: { bullet: true, breakLine: true } },
    { text: "• 年级", options: { bullet: true, breakLine: true } },
    { text: "• 学科", options: { bullet: true, breakLine: true } }
], {
    x: 0.8, y: 1.5, w: 3.4, h: 2,
    fontSize: 16, color: colors.text
});

// 箭头
slide8.addShape(pres.shapes.RECTANGLE, {
    x: 4.7, y: 2.5, w: 0.6, h: 0.2,
    fill: { color: colors.primary }
});
slide8.addShape(pres.shapes.RECTANGLE, {
    x: 5.1, y: 2.4, w: 0.3, h: 0.4,
    fill: { color: colors.primary }
});

// 右侧输出说明
slide8.addShape(pres.shapes.RECTANGLE, {
    x: 5.7, y: 1.2, w: 3.8, h: 3.6,
    fill: { color: colors.secondary }
});

slide8.addText([
    { text: "系统输出", options: { bold: true, color: colors.white, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "教案框架草稿", options: { bold: true, color: colors.accent, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "→ 节省备课时间", options: { color: colors.white, breakLine: true } },
    { text: "→ 教师专注内容打磨", options: { color: colors.white, breakLine: true } },
    { text: "→ 提升课堂互动质量", options: { color: colors.white, breakLine: true } }
], {
    x: 6, y: 1.5, w: 3.2, h: 3,
    fontSize: 16, color: colors.white
});

// 底部提示
slide8.addText("【画面建议：教案生成页面操作演示】", {
    x: 0.5, y: 5.1, w: 9, h: 0.4,
    fontSize: 12, color: colors.gray, italic: true
});

// ========== 第9页：功能6 - 多端访问 ==========
let slide9 = pres.addSlide();
slide9.background = { color: colors.light };

// 顶部装饰条
slide9.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.primary }
});

// 左侧序号
slide9.addShape(pres.shapes.OVAL, {
    x: 0.5, y: 0.4, w: 0.6, h: 0.6,
    fill: { color: colors.primary }
});
slide9.addText("6", {
    x: 0.5, y: 0.45, w: 0.6, h: 0.5,
    fontSize: 24, bold: true, color: colors.white,
    align: "center", valign: "middle"
});

// 标题
slide9.addText("多端访问，家校协同", {
    x: 1.3, y: 0.45, w: 8, h: 0.6,
    fontSize: 28, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// 三端展示
const platforms = [
    { name: "教师端", type: "PC网页/后台", color: colors.primary, x: 0.5 },
    { name: "学生端", type: "H5移动网页", color: colors.secondary, x: 3.5 },
    { name: "家长端", type: "微信小程序", color: colors.dark, x: 6.5 }
];

platforms.forEach(p => {
    slide9.addShape(pres.shapes.RECTANGLE, {
        x: p.x, y: 1.2, w: 3, h: 3.6,
        fill: { color: p.color },
        shadow: makeShadow()
    });
    
    slide9.addText(p.name, {
        x: p.x, y: 2, w: 3, h: 0.6,
        fontSize: 24, bold: true, color: colors.white,
        align: "center"
    });
    
    slide9.addText(p.type, {
        x: p.x, y: 2.7, w: 3, h: 0.5,
        fontSize: 14, color: colors.accent,
        align: "center"
    });
});

// 核心价值
slide9.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 4.5, w: 9, h: 0.6,
    fill: { color: colors.white },
    shadow: makeShadow()
});
slide9.addText("实现家校数据同步，家长随时查看批改结果和学习报告，真正做到家校协同", {
    x: 0.5, y: 4.55, w: 9, h: 0.5,
    fontSize: 14, color: colors.text,
    align: "center"
});

// 底部提示
slide9.addText("【画面建议：三端界面对比展示】", {
    x: 0.5, y: 5.1, w: 9, h: 0.4,
    fontSize: 12, color: colors.gray, italic: true
});

// ========== 第10页：设计初衷 - 标题页 ==========
let slide10 = pres.addSlide();
slide10.background = { color: colors.dark };

slide10.addText("第二部分", {
    x: 0.5, y: 1.8, w: 9, h: 0.6,
    fontSize: 24, color: colors.accent,
    align: "center"
});

slide10.addText("设计初衷", {
    x: 0.5, y: 2.4, w: 9, h: 0.9,
    fontSize: 44, bold: true, color: colors.white,
    align: "center", fontFace: "Arial Black"
});

slide10.addText("我们为什么要做这套系统？", {
    x: 0.5, y: 3.4, w: 9, h: 0.5,
    fontSize: 20, color: colors.accent,
    align: "center"
});

// 装饰圆圈
slide10.addShape(pres.shapes.OVAL, {
    x: 3.5, y: 4.2, w: 0.4, h: 0.4,
    fill: { color: colors.accent }
});
slide10.addShape(pres.shapes.OVAL, {
    x: 4.3, y: 4.2, w: 0.4, h: 0.4,
    fill: { color: colors.accent, transparency: 60 }
});
slide10.addShape(pres.shapes.OVAL, {
    x: 5.1, y: 4.2, w: 0.4, h: 0.4,
    fill: { color: colors.accent, transparency: 30 }
});

// ========== 第11页：来自课堂的真实困惑 ==========
let slide11 = pres.addSlide();
slide11.background = { color: colors.light };

// 顶部装饰条
slide11.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.dark }
});

// 左侧序号
slide11.addShape(pres.shapes.OVAL, {
    x: 0.5, y: 0.4, w: 0.6, h: 0.6,
    fill: { color: colors.dark }
});
slide11.addText("1", {
    x: 0.5, y: 0.45, w: 0.6, h: 0.5,
    fontSize: 24, bold: true, color: colors.white,
    align: "center", valign: "middle"
});

// 标题
slide11.addText("来自课堂的真实困惑", {
    x: 1.3, y: 0.45, w: 8, h: 0.6,
    fontSize: 28, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// 痛点数据卡片
slide11.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 1.2, w: 4.2, h: 2,
    fill: { color: colors.white },
    shadow: makeShadow()
});

slide11.addText("作业批改工作量", {
    x: 0.8, y: 1.4, w: 3.6, h: 0.4,
    fontSize: 16, bold: true, color: colors.dark
});

slide11.addText([
    { text: "单科教师每天批改：", options: { breakLine: true } },
    { text: "少则几十份，多则上百份", options: { bold: true, color: colors.primary, breakLine: true } }
], {
    x: 0.8, y: 1.9, w: 3.6, h: 1,
    fontSize: 14, color: colors.text
});

// 问题卡片
slide11.addShape(pres.shapes.RECTANGLE, {
    x: 5.3, y: 1.2, w: 4.2, h: 2,
    fill: { color: colors.white },
    shadow: makeShadow()
});

slide11.addText("时间消耗", {
    x: 5.6, y: 1.4, w: 3.6, h: 0.4,
    fontSize: 16, bold: true, color: colors.dark
});

slide11.addText([
    { text: "大量精力被消耗在：", options: { breakLine: true } },
    { text: "• 多个班级轮流批改", options: { bullet: true, breakLine: true } },
    { text: "• 错题统计", options: { bullet: true, breakLine: true } },
    { text: "• 反馈发放", options: { bullet: true, breakLine: true } }
], {
    x: 5.6, y: 1.9, w: 3.6, h: 1,
    fontSize: 14, color: colors.text
});

// 核心问题
slide11.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 3.5, w: 9, h: 1.3,
    fill: { color: colors.dark }
});

slide11.addText([
    { text: "结果：", options: { bold: true, color: colors.accent, breakLine: true } },
    { text: "留给教学设计、个别辅导、和学生深度沟通的时间越来越少", options: { color: colors.white, breakLine: true } }
], {
    x: 0.8, y: 3.7, w: 8.4, h: 0.9,
    fontSize: 16, color: colors.white
});

// ========== 第12页：AI技术带来的新可能 ==========
let slide12 = pres.addSlide();
slide12.background = { color: colors.light };

// 顶部装饰条
slide12.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.dark }
});

// 左侧序号
slide12.addShape(pres.shapes.OVAL, {
    x: 0.5, y: 0.4, w: 0.6, h: 0.6,
    fill: { color: colors.dark }
});
slide12.addText("2", {
    x: 0.5, y: 0.45, w: 0.6, h: 0.5,
    fontSize: 24, bold: true, color: colors.white,
    align: "center", valign: "middle"
});

// 标题
slide12.addText("AI技术带来的新可能", {
    x: 1.3, y: 0.45, w: 8, h: 0.6,
    fontSize: 28, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// AI能力展示
slide12.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 1.2, w: 9, h: 3.6,
    fill: { color: colors.white },
    shadow: makeShadow()
});

slide12.addText("近年来，AI技术在以下领域取得长足进步：", {
    x: 0.8, y: 1.5, w: 8.4, h: 0.4,
    fontSize: 16, color: colors.text
});

// 三个AI能力
const aiItems = [
    { title: "图像识别", desc: "识别手写体和印刷体", color: colors.primary },
    { title: "文字理解", desc: "支持多种题型评判", color: colors.secondary },
    { title: "内容生成", desc: "智能批改与反馈", color: colors.dark }
];

aiItems.forEach((item, idx) => {
    const x = 0.8 + idx * 3;
    slide12.addShape(pres.shapes.RECTANGLE, {
        x: x, y: 2.1, w: 2.6, h: 2.2,
        fill: { color: item.color }
    });
    
    slide12.addText(item.title, {
        x: x, y: 2.5, w: 2.6, h: 0.5,
        fontSize: 18, bold: true, color: colors.white,
        align: "center"
    });
    
    slide12.addText(item.desc, {
        x: x, y: 3.1, w: 2.6, h: 0.8,
        fontSize: 14, color: colors.accent,
        align: "center"
    });
});

// 底部说明
slide12.addText("百度AI开放平台推出专门面向教育场景的智能批改接口，这正是解决作业批改痛点的技术时机", {
    x: 0.8, y: 4.5, w: 8.4, h: 0.4,
    fontSize: 14, color: colors.text,
    align: "center"
});

// ========== 第13页：目标 ==========
let slide13 = pres.addSlide();
slide13.background = { color: colors.light };

// 顶部装饰条
slide13.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.dark }
});

// 左侧序号
slide13.addShape(pres.shapes.OVAL, {
    x: 0.5, y: 0.4, w: 0.6, h: 0.6,
    fill: { color: colors.dark }
});
slide13.addText("3", {
    x: 0.5, y: 0.45, w: 0.6, h: 0.5,
    fontSize: 24, bold: true, color: colors.white,
    align: "center", valign: "middle"
});

// 标题
slide13.addText("目标：让技术真正服务于教学", {
    x: 1.3, y: 0.45, w: 8, h: 0.6,
    fontSize: 28, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// 核心目标
slide13.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 1.2, w: 9, h: 3.6,
    fill: { color: colors.white },
    shadow: makeShadow()
});

slide13.addText([
    { text: "我们的目标不是用AI替代教师", options: { bold: true, color: colors.primary, fontSize: 20, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "而是让AI承担：", options: { breakLine: true } },
    { text: "• 重复性高的批改工作", options: { bullet: true, breakLine: true } },
    { text: "• 机械性强的统计任务", options: { bullet: true, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "把时间还给教师，让教师把精力放在更有价值的地方：", options: { breakLine: true } },
    { text: "• 课堂设计", options: { bullet: true, breakLine: true } },
    { text: "• 学生引导", options: { bullet: true, breakLine: true } },
    { text: "• 因材施教", options: { bullet: true, breakLine: true } }
], {
    x: 0.8, y: 1.5, w: 8.4, h: 3,
    fontSize: 16, color: colors.text
});

// ========== 第14页：技术实现 - 标题页 ==========
let slide14 = pres.addSlide();
slide14.background = { color: colors.secondary };

slide14.addText("第三部分", {
    x: 0.5, y: 1.8, w: 9, h: 0.6,
    fontSize: 24, color: colors.accent,
    align: "center"
});

slide14.addText("技术实现简述", {
    x: 0.5, y: 2.4, w: 9, h: 0.9,
    fontSize: 44, bold: true, color: colors.white,
    align: "center", fontFace: "Arial Black"
});

// 装饰圆圈
slide14.addShape(pres.shapes.OVAL, {
    x: 3.5, y: 3.8, w: 0.4, h: 0.4,
    fill: { color: colors.accent }
});
slide14.addShape(pres.shapes.OVAL, {
    x: 4.3, y: 3.8, w: 0.4, h: 0.4,
    fill: { color: colors.accent, transparency: 60 }
});
slide14.addShape(pres.shapes.OVAL, {
    x: 5.1, y: 3.8, w: 0.4, h: 0.4,
    fill: { color: colors.accent, transparency: 30 }
});

// ========== 第15页：技术架构 ==========
let slide15 = pres.addSlide();
slide15.background = { color: colors.light };

// 顶部装饰条
slide15.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.secondary }
});

// 标题
slide15.addText("技术架构", {
    x: 0.5, y: 0.35, w: 9, h: 0.6,
    fontSize: 32, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// 架构图 - 分层展示
const layers = [
    { title: "前端层", items: "教师端(PC) / 学生端(H5) / 家长端(小程序)", color: colors.primary, y: 1.2 },
    { title: "后端框架", items: "Yii2 高级框架 (RageFrame3)", color: colors.secondary, y: 2.0 },
    { title: "AI服务层", items: "百度AI开放平台 5大核心接口", color: colors.dark, y: 2.8 },
    { title: "基础设施", items: "MySQL / Redis / RabbitMQ", color: "64748B", y: 3.6 }
];

layers.forEach(layer => {
    slide15.addShape(pres.shapes.RECTANGLE, {
        x: 0.5, y: layer.y, w: 9, h: 0.7,
        fill: { color: layer.color }
    });
    
    slide15.addText(layer.title, {
        x: 0.8, y: layer.y + 0.15, w: 2, h: 0.4,
        fontSize: 14, bold: true, color: colors.white
    });
    
    slide15.addText(layer.items, {
        x: 3, y: layer.y + 0.15, w: 6, h: 0.4,
        fontSize: 12, color: colors.accent
    });
});

// 核心技术点
slide15.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 4.5, w: 9, h: 0.6,
    fill: { color: colors.white },
    shadow: makeShadow()
});
slide15.addText("数据融合服务 + 异步队列机制，确保高并发场景下的系统稳定性", {
    x: 0.5, y: 4.55, w: 9, h: 0.5,
    fontSize: 14, color: colors.text,
    align: "center"
});

// 底部提示
slide15.addText("【画面建议：系统架构示意图，简洁展示各层关系】", {
    x: 0.5, y: 5.1, w: 9, h: 0.4,
    fontSize: 12, color: colors.gray, italic: true
});

// ========== 第16页：百度AI接口 ==========
let slide16 = pres.addSlide();
slide16.background = { color: colors.light };

// 顶部装饰条
slide16.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.secondary }
});

// 标题
slide16.addText("百度AI开放平台接口", {
    x: 0.5, y: 0.35, w: 9, h: 0.6,
    fontSize: 32, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// 5个API卡片
const apis = [
    { name: "PaddleVL", desc: "文档解析", color: colors.primary },
    { name: "PaperCut", desc: "试卷切题", color: colors.secondary },
    { name: "correct_edu", desc: "智能批改", color: colors.dark },
    { name: "DocAnalysis", desc: "文档识别", color: "0891B2" },
    { name: "千帆大模型", desc: "ERNIE-4.0", color: "7C3AED" }
];

apis.forEach((api, idx) => {
    const row = Math.floor(idx / 3);
    const col = idx % 3;
    const x = 0.5 + col * 3.1;
    const y = 1.2 + row * 2;
    
    slide16.addShape(pres.shapes.RECTANGLE, {
        x: x, y: y, w: 2.9, h: 1.7,
        fill: { color: api.color },
        shadow: makeShadow()
    });
    
    slide16.addText(api.name, {
        x: x, y: y + 0.3, w: 2.9, h: 0.5,
        fontSize: 18, bold: true, color: colors.white,
        align: "center"
    });
    
    slide16.addText(api.desc, {
        x: x, y: y + 0.9, w: 2.9, h: 0.5,
        fontSize: 14, color: colors.accent,
        align: "center"
    });
});

// ========== 第17页：应用效果 - 标题页 ==========
let slide17 = pres.addSlide();
slide17.background = { color: colors.dark };

slide17.addText("第四部分", {
    x: 0.5, y: 1.8, w: 9, h: 0.6,
    fontSize: 24, color: colors.accent,
    align: "center"
});

slide17.addText("应用效果与未来展望", {
    x: 0.5, y: 2.4, w: 9, h: 0.9,
    fontSize: 44, bold: true, color: colors.white,
    align: "center", fontFace: "Arial Black"
});

// 装饰圆圈
slide17.addShape(pres.shapes.OVAL, {
    x: 3.5, y: 3.8, w: 0.4, h: 0.4,
    fill: { color: colors.accent }
});
slide17.addShape(pres.shapes.OVAL, {
    x: 4.3, y: 3.8, w: 0.4, h: 0.4,
    fill: { color: colors.accent, transparency: 60 }
});
slide17.addShape(pres.shapes.OVAL, {
    x: 5.1, y: 3.8, w: 0.4, h: 0.4,
    fill: { color: colors.accent, transparency: 30 }
});

// ========== 第18页：初步应用反馈 ==========
let slide18 = pres.addSlide();
slide18.background = { color: colors.light };

// 顶部装饰条
slide18.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.dark }
});

// 左侧序号
slide18.addShape(pres.shapes.OVAL, {
    x: 0.5, y: 0.4, w: 0.6, h: 0.6,
    fill: { color: colors.dark }
});
slide18.addText("1", {
    x: 0.5, y: 0.45, w: 0.6, h: 0.5,
    fontSize: 24, bold: true, color: colors.white,
    align: "center", valign: "middle"
});

// 标题
slide18.addText("初步应用反馈", {
    x: 1.3, y: 0.45, w: 8, h: 0.6,
    fontSize: 28, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// 教师反馈
slide18.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 1.2, w: 4.2, h: 3.6,
    fill: { color: colors.white },
    shadow: makeShadow()
});

slide18.addText([
    { text: "教师反馈", options: { bold: true, color: colors.primary, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "• 客观题批改时间明显减少", options: { bullet: true, breakLine: true } },
    { text: "• 更多精力用于主观题点评", options: { bullet: true, breakLine: true } },
    { text: "• 课堂教学准备更充分", options: { bullet: true, breakLine: true } }
], {
    x: 0.8, y: 1.5, w: 3.6, h: 3,
    fontSize: 16, color: colors.text
});

// 家长反馈
slide18.addShape(pres.shapes.RECTANGLE, {
    x: 5.3, y: 1.2, w: 4.2, h: 3.6,
    fill: { color: colors.primary }
});

slide18.addText([
    { text: "学生与家长反馈", options: { bold: true, color: colors.white, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "• 即时反馈功能满意度高", options: { bullet: true, color: colors.accent, breakLine: true } },
    { text: "• 学习报告让家长直观了解", options: { bullet: true, color: colors.accent, breakLine: true } },
    { text: "  孩子学习情况", options: { color: colors.accent, breakLine: true } }
], {
    x: 5.6, y: 1.5, w: 3.6, h: 3,
    fontSize: 16, color: colors.white
});

// 底部注释
slide18.addText("注：以上反馈来源于试点阶段的定性访谈，后续将通过更大规模的使用数据进行量化评估", {
    x: 0.5, y: 5.1, w: 9, h: 0.4,
    fontSize: 11, color: colors.gray, italic: true
});

// ========== 第19页：未来改进方向 ==========
let slide19 = pres.addSlide();
slide19.background = { color: colors.light };

// 顶部装饰条
slide19.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 0.12,
    fill: { color: colors.dark }
});

// 左侧序号
slide19.addShape(pres.shapes.OVAL, {
    x: 0.5, y: 0.4, w: 0.6, h: 0.6,
    fill: { color: colors.dark }
});
slide19.addText("2", {
    x: 0.5, y: 0.45, w: 0.6, h: 0.5,
    fontSize: 24, bold: true, color: colors.white,
    align: "center", valign: "middle"
});

// 标题
slide19.addText("未来改进方向", {
    x: 1.3, y: 0.45, w: 8, h: 0.6,
    fontSize: 28, bold: true, color: colors.dark,
    fontFace: "Arial"
});

// 改进方向列表
slide19.addShape(pres.shapes.RECTANGLE, {
    x: 0.5, y: 1.2, w: 9, h: 3.6,
    fill: { color: colors.white },
    shadow: makeShadow()
});

slide19.addText([
    { text: "当前不足", options: { bold: true, color: colors.primary, breakLine: true } },
    { text: "• 手写体潦草时识别准确率有待提升", options: { bullet: true, breakLine: true } },
    { text: "• 作文、开放题等主观题评判能力尚不完善", options: { bullet: true, breakLine: true } },
    { text: "", options: { breakLine: true } },
    { text: "改进计划", options: { bold: true, color: colors.primary, breakLine: true } },
    { text: "• 引入更强的手写体识别模型", options: { bullet: true, breakLine: true } },
    { text: "• 逐步扩展主观题评分能力", options: { bullet: true, breakLine: true } },
    { text: "• 建立本地化题库与知识图谱", options: { bullet: true, breakLine: true } },
    { text: "• 持续优化学习报告的个性化程度，真正做到\u201c千人千报\u201d", options: { bullet: true, breakLine: true } }
], {
    x: 0.8, y: 1.5, w: 8.4, h: 3,
    fontSize: 16, color: colors.text
});

// ========== 第20页：结语 ==========
let slide20 = pres.addSlide();
slide20.background = { color: colors.dark };

// 装饰形状
slide20.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 10, h: 5.625,
    fill: { color: colors.dark }
});

// 左侧装饰条
slide20.addShape(pres.shapes.RECTANGLE, {
    x: 0, y: 0, w: 0.15, h: 5.625,
    fill: { color: colors.accent }
});

// 核心观点
slide20.addText("我们相信", {
    x: 0.5, y: 1.2, w: 9, h: 0.6,
    fontSize: 24, color: colors.accent,
    align: "center"
});

slide20.addText([
    { text: "好的技术应当是无声的", options: { breakLine: true } },
    { text: "它不应该喧宾夺主", options: { breakLine: true } },
    { text: "而是默默做好那些繁琐的事", options: { breakLine: true } },
    { text: "把更多的空间留给", options: { breakLine: true } },
    { text: "人与人之间真实的教育", options: { breakLine: true } }
], {
    x: 0.5, y: 1.9, w: 9, h: 2.2,
    fontSize: 22, color: colors.white,
    align: "center", italic: true
});

// 品牌名
slide20.addText("YiXiaoAi", {
    x: 0.5, y: 4.2, w: 9, h: 0.6,
    fontSize: 28, bold: true, color: colors.accent,
    align: "center"
});

slide20.addText("目前还在成长中，但我们坚定地认为，这个方向是对的", {
    x: 0.5, y: 4.8, w: 9, h: 0.4,
    fontSize: 14, color: "94A3B8",
    align: "center"
});

// ========== 第21页：感谢页 ==========
let slide21 = pres.addSlide();
slide21.background = { color: colors.primary };

// 装饰
slide21.addShape(pres.shapes.OVAL, {
    x: 4.25, y: 1.5, w: 1.5, h: 1.5,
    fill: { color: colors.accent }
});

slide21.addText("谢谢", {
    x: 0.5, y: 3.2, w: 9, h: 0.8,
    fontSize: 48, bold: true, color: colors.white,
    align: "center", fontFace: "Arial Black"
});

slide21.addText("欢迎体验，期待您的宝贵意见", {
    x: 0.5, y: 4.2, w: 9, h: 0.5,
    fontSize: 18, color: colors.accent,
    align: "center"
});

// 保存文件
const outputPath = "/Users/liujiaming/Desktop/YiXiaoAi演讲PPT.pptx";
pres.writeFile({ fileName: outputPath })
    .then(() => {
        console.log("PPT生成成功！");
        console.log("文件路径：" + outputPath);
    })
    .catch(err => {
        console.error("生成失败：", err);
    });
