<?php

namespace frontend\models;

use yii\base\Model;
use linslin\yii2\curl\Curl;

class TinyWebDB extends Model
{
    public $serviceUrl = 'http://tinywebdb.appinventor.space/api';
    public $user = 'dxalljm';
    public $secret = '26c950f9';
    public $tag;
    public $value;

    public function rules()
    {
        return [
            [['tag'], 'required'],
            [['value'], 'safe'],
        ];
    }

    /**
     * 从TinyWebDB获取数据
     * @param string $tag 数据标签
     * @return mixed|false 获取的数据或false
     */
    public function getValue($tag)
    {
        $curl = new Curl();
        // var_dump($curl);exit;
        // var_dump($this->user,$this->secret);exit;
        $curl->setGetParams([
            'user' => $this->user,
            'secret' => $this->secret,
            'action' => 'get',
            'tag' => $tag
        ]);
        $response = $curl->get($this->serviceUrl);
        // var_dump($curl);exit;
        // var_dump($response);
        // var_dump($curl->getUrl());
        if ($curl->responseCode == 200) {
            $result = json_decode($response, true);
            // var_dump($result);exit;
            return $result[$tag];
        }
        return false;
    }

    public function getValueTest()
    {
        var_dump($this->getValue('temperature'));
        exit;
    }

    /**
     * 向TinyWebDB存储数据
     * @param string $tag 数据标签
     * @param mixed $value 要存储的数据
     * @return bool 是否成功
     */
    public function storeValue($tag, $value)
    {
        $curl = new Curl();
        $curl->setGetParams([
            'user' => $this->user,
            'secret' => $this->secret,
            'action' => 'get',
            'tag' => $tag,
            'value' => $value
        ]);
        $response = $curl->get($this->serviceUrl);

        if ($curl->responseCode == 200) {
            return true;
        }
        return false;
    }

    /**
     * 获取所有weeemake模板数据
     * @return array 模板数据数组
     */
    public function getAllWeeemakeData()
    {
        $tags = [
            'temperature', // 温度
            'humidity', // 湿度
            'light', // 光照
            'motion', // 运动
            'relay1', // 继电器1状态
            'relay2', // 继电器2状态
            'lightStatus', // 灯状态
            'stripStatus', // 灯带状态
            'stripColor', // 灯带颜色
        ];

        $data = [];
        foreach ($tags as $tag) {
            $data[$tag] = $this->getValue($tag);
        }

        return $data;
    }
}