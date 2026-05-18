<?php

namespace addons\TutorPro\console\controllers;

use Yii;
use addons\TutorPro\common\models\TutorClass;
use addons\TutorPro\common\models\TutorStudent;

/**
 * 添加测试学生数据
 */
class TestController extends \yii\console\Controller
{
    /**
     * 添加测试学生
     */
    public function actionAddStudents()
    {
        echo "开始添加测试学生...\n";
        
        // 获取所有班级
        $classes = TutorClass::find()->all();
        
        if (empty($classes)) {
            echo "没有找到班级，请先创建班级！\n";
            return;
        }
        
        $count = 0;
        
        foreach ($classes as $class) {
            // 每个班级添加 5-10 个学生
            $studentCount = rand(5, 10);
            
            for ($i = 1; $i <= $studentCount; $i++) {
                $student = new TutorStudent();
                $student->class_id = $class->id;
                $student->name = $this->generateName($i);
                $student->student_no = sprintf("%04d%03d", $class->id, $i);
                $student->gender = rand(1, 2);
                $student->phone = '138' . sprintf("%08d", rand(10000000, 99999999));
                $student->status = 1;
                
                if ($student->save()) {
                    $count++;
                } else {
                    echo "添加学生失败: " . $student->name . "\n";
                }
            }
            
            // 更新班级学生数
            $class->updateStudentCount();
            
            echo "班级 {$class->name} 已添加 {$studentCount} 名学生\n";
        }
        
        echo "\n共添加 {$count} 名学生！\n";
    }
    
    /**
     * 生成随机姓名
     */
    private function generateName($index)
    {
        $surnames = ['王', '李', '张', '刘', '陈', '杨', '黄', '赵', '周', '吴', '徐', '孙', '马', '朱', '胡', '郭', '林', '何', '高', '梁'];
        $names = ['伟', '芳', '娜', '敏', '静', '丽', '强', '磊', '军', '洋', '勇', '艳', '杰', '涛', '明', '超', '秀英', '霞', '平', '刚', '桂英', '丹', '萍', '华', '红', '玉兰', '玉珍', '莉', '鹏', '辉'];
        
        $surname = $surnames[array_rand($surnames)];
        $name = $names[array_rand($names)] . $names[array_rand($names)];
        
        return $surname . $name;
    }
}
