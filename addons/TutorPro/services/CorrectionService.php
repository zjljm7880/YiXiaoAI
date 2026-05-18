<?php

namespace addons\TutorPro\services;

use Yii;
use yii\data\Pagination;
use addons\TutorPro\common\models\StudentAnswer;

/**
 * Class CorrectionService
 * @package addons\TutorPro\services
 */
class CorrectionService
{
    /**
     * 获取待批改列表
     *
     * @param array $params
     * @return array
     */
    public function getPendingList($params = [])
    {
        $query = StudentAnswer::find()
            ->where(['status' => 0])
            ->orderBy('created_at DESC');

        $count = $query->count();
        $pagination = new Pagination(['totalCount' => $count, 'pageSize' => 20]);
        $list = $query->offset($pagination->offset)
            ->limit($pagination->limit)
            ->asArray()
            ->all();

        return [
            'list' => $list,
            'pagination' => $pagination,
        ];
    }

    /**
     * 获取已批改列表
     *
     * @param array $params
     * @return array
     */
    public function getCompletedList($params = [])
    {
        $query = StudentAnswer::find()
            ->where(['status' => 1])
            ->orderBy('created_at DESC');

        $count = $query->count();
        $pagination = new Pagination(['totalCount' => $count, 'pageSize' => 20]);
        $list = $query->offset($pagination->offset)
            ->limit($pagination->limit)
            ->asArray()
            ->all();

        return [
            'list' => $list,
            'pagination' => $pagination,
        ];
    }
}
