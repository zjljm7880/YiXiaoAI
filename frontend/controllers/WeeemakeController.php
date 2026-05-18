<?php

namespace frontend\controllers;

use yii\web\Controller;
use frontend\models\TinyWebDB;
use yii\helpers\Json;

class WeeemakeController extends Controller
{
    /**
     * 显示weeemake模板实时数据和控制面板
     * @return string
     */
    public function actionIndex()
    {
        $this->layout='@app/views/layouts/notop.php';
        $tinyWebDB = new TinyWebDB();
        // $tinyWebDB->getValueTest();
        $data = $tinyWebDB->getAllWeeemakeData();
        // var_dump($data);exit;
        
        return $this->render('index', [
            'data' => $data,
        ]);
    }

    /**
     * 获取最新数据（用于AJAX刷新）
     * @return string JSON格式的数据
     */
    public function actionGetData()
    {
        $tinyWebDB = new TinyWebDB();
        $data = $tinyWebDB->getAllWeeemakeData();
        // var_dump($data);exit;
        
        return Json::encode([
            'success' => true,
            'data' => $data,
            'timestamp' => date('Y-m-d H:i:s'),
        ]);
    }

    public function actionGetTag($tag)
    {
        $db = new TinyWebDB();
        echo json_encode($db->getValue($tag));
    }

    /**
     * 控制模块（如继电器）或获取单个数据
     * @return string JSON格式的响应
     */
    public function actionControl()
    {
        $tag = $this->request->get('tag');
        $value = $this->request->get('value');
        $operation = $this->request->get('operation', 'store');
        
        if (empty($tag)) {
            return Json::encode([
                'success' => false,
                'message' => '缺少必要参数tag',
            ]);
        }
        
        $tinyWebDB = new TinyWebDB();
        
        // 获取单个数据
        if ($operation === 'get') {
            $result = $tinyWebDB->getValue($tag);
            return Json::encode([
                'success' => true,
                'data' => $result,
                'tag' => $tag,
            ]);
        }
        
        // 存储数据
        if ($value === null) {
            return Json::encode([
                'success' => false,
                'message' => '缺少必要参数value',
            ]);
        }
        
        $result = $tinyWebDB->storeValue($tag, $value);
        
        return Json::encode([
            'success' => $result,
            'message' => $result ? '控制成功' : '控制失败',
            'tag' => $tag,
            'value' => $value,
        ]);
    }
}