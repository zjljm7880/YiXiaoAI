<?php

namespace addons\TutorPro\common\models;

use Yii;
use common\models\base\BaseModel;

/**
 * 知识点模型
 *
 * @property int $id
 * @property string $subject
 * @property string $name
 * @property int $parent_id
 * @property int $level
 * @property int $created_at
 */
class KnowledgePoint extends \common\models\base\BaseModel
{
    /**
     * 表名
     */
    public static function tableName()
    {
        return '{{%addon_tutor_knowledge}}';
    }

    /**
     * 验证规则
     */
    public function rules()
    {
        return [
            [['subject', 'name'], 'required'],
            [['parent_id', 'level'], 'integer'],
            [['subject'], 'string', 'max' => 20],
            [['name'], 'string', 'max' => 100],
        ];
    }

    /**
     * 属性标签
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'subject' => '科目',
            'name' => '知识点名称',
            'parent_id' => '父级ID',
            'level' => '层级',
            'created_at' => '创建时间',
        ];
    }

    /**
     * 获取父级知识点
     */
    public function getParent()
    {
        return $this->hasOne(self::class, ['id' => 'parent_id']);
    }

    /**
     * 获取子级知识点
     */
    public function getChildren()
    {
        return $this->hasMany(self::class, ['parent_id' => 'id']);
    }

    /**
     * 按科目获取知识点树
     *
     * @param string $subject 科目
     * @return array
     */
    public static function getTreeBySubject($subject)
    {
        $roots = self::find()
            ->where(['subject' => $subject, 'parent_id' => 0])
            ->orderBy(['id' => SORT_ASC])
            ->all();

        $tree = [];
        foreach ($roots as $root) {
            $node = [
                'id' => $root->id,
                'name' => $root->name,
                'level' => $root->level,
                'children' => []
            ];

            $children = self::find()
                ->where(['parent_id' => $root->id])
                ->orderBy(['id' => SORT_ASC])
                ->all();

            foreach ($children as $child) {
                $node['children'][] = [
                    'id' => $child->id,
                    'name' => $child->name,
                    'level' => $child->level
                ];
            }

            $tree[] = $node;
        }

        return $tree;
    }

    /**
     * 获取科目选项
     */
    public static function getSubjectOptions()
    {
        return Question::$subjectMap;
    }
}
