<?php
use yii\helpers\Html;
use yii\helpers\Url;
use frontend\assets\AppAsset;

// 注册资产包
AppAsset::register($this);

// 禁用site.css引用，避免404错误
$this->assetBundles['frontend\assets\AppAsset']->css = [];

$this->title = 'Weeemake 实时数据监控与控制';
$this->params['breadcrumbs'][] = $this->title;
?>

<!-- 直接引入jQuery，确保在JavaScript代码之前加载 -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<style>
    body {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        font-family: 'Arial', sans-serif;
        color: #333;
    }

    .container {
        max-width: 1200px;
        margin: 0 auto;
        padding: 20px;
    }

    .header {
        text-align: center;
        margin-bottom: 30px;
        color: white;
    }

    .header h1 {
        font-size: 2.5em;
        margin-bottom: 10px;
        text-shadow: 2px 2px 4px rgba(0,0,0,0.3);
    }

    .header p {
        font-size: 1.2em;
        opacity: 0.9;
    }

    .refresh-info {
        background: rgba(255,255,255,0.1);
        color: white;
        padding: 10px 20px;
        border-radius: 25px;
        display: inline-block;
        margin-bottom: 20px;
        font-size: 0.9em;
    }

    .data-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }

    .data-card {
        background: white;
        border-radius: 15px;
        padding: 25px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }

    .data-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 40px rgba(0,0,0,0.15);
    }

    .data-card h3 {
        margin-top: 0;
        margin-bottom: 20px;
        color: #667eea;
        font-size: 1.2em;
        font-weight: 600;
    }

    .data-value {
        font-size: 2.5em;
        font-weight: bold;
        margin-bottom: 10px;
        color: #333;
    }

    .data-unit {
        font-size: 1.2em;
        color: #666;
        margin-left: 5px;
    }

    .data-status {
        font-size: 0.9em;
        color: #888;
        margin-top: 10px;
    }

    .control-section {
        background: white;
        border-radius: 15px;
        padding: 30px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.1);
    }

    .control-section h2 {
        margin-top: 0;
        margin-bottom: 25px;
        color: #667eea;
        font-size: 1.8em;
    }

    .control-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 20px;
    }

    .control-card {
        background: #f8f9fa;
        border-radius: 10px;
        padding: 20px;
        text-align: center;
    }

    .control-card h3 {
        margin-top: 0;
        margin-bottom: 15px;
        color: #333;
        font-size: 1.1em;
    }

    .btn-group {
        display: flex;
        gap: 10px;
        justify-content: center;
    }

    .control-btn {
        padding: 12px 20px;
        border: none;
        border-radius: 25px;
        font-size: 1em;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.3s ease;
        flex: 1;
    }

    .btn-on {
        background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        color: white;
    }

    .btn-on:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(79, 172, 254, 0.4);
    }

    .btn-off {
        background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
        color: white;
    }

    .btn-off:hover {
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(250, 112, 154, 0.4);
    }

    .status-indicator {
        display: inline-block;
        width: 12px;
        height: 12px;
        border-radius: 50%;
        margin-right: 8px;
    }

    .status-online {
        background: #4caf50;
        animation: pulse 2s infinite;
    }

    .status-offline {
        background: #f44336;
    }

    @keyframes pulse {
        0% { opacity: 1; }
        50% { opacity: 0.5; }
        100% { opacity: 1; }
    }

    .loading {
        opacity: 0.7;
        pointer-events: none;
    }

    .message {
        background: rgba(76, 175, 80, 0.1);
        color: #4caf50;
        padding: 15px;
        border-radius: 10px;
        margin-bottom: 20px;
        border-left: 4px solid #4caf50;
    }
</style>

<div class="container">
    <div class="header">
        <h1>Weeemake 实时数据监控与控制</h1>
        <p>通过 TinyWebDB 实时获取和控制 Weeemake 模板数据</p>
        <div class="refresh-info">
            <span class="status-indicator status-online"></span>
            最后更新: <span id="lastUpdate"><?= date('Y-m-d H:i:s') ?></span>
        </div>
    </div>

    <div id="message" style="display: none;"></div>

    <div class="data-grid">
        <!-- 温度 -->
        <div class="data-card">
            <h3>温度</h3>
            <div class="data-value" id="temperature">
                <?= isset($data['temperature']) ? $data['temperature'] : '--' ?>
                <span class="data-unit">°C</span>
            </div>
            <div class="data-status">环境温度实时监测</div>
        </div>

        <!-- 湿度 -->
        <div class="data-card">
            <h3>湿度</h3>
            <div class="data-value" id="humidity">
                <?= isset($data['humidity']) ? $data['humidity'] : '--' ?>
                <span class="data-unit">%</span>
            </div>
            <div class="data-status">相对湿度实时监测</div>
        </div>

        <!-- 光照 -->
        <div class="data-card">
            <h3>光照</h3>
            <div class="data-value" id="light">
                <?= isset($data['light']) ? $data['light'] : '--' ?>
                <span class="data-unit">lux</span>
            </div>
            <div class="data-status">光照强度实时监测</div>
        </div>

        <!-- 运动 -->
        <div class="data-card">
            <h3>运动检测</h3>
            <div class="data-value" id="motion">
                <?= isset($data['motion']) ? ($data['motion'] == 1 ? '有运动' : '无运动') : '--' ?>
            </div>
            <div class="data-status">人体感应状态</div>
        </div>

        <!-- 继电器1状态 -->
        <div class="data-card">
            <h3>继电器1状态</h3>
            <div class="data-value" id="relay1Status">
                <?= isset($data['relay1']) ? ($data['relay1'] == 1 ? '开启' : '关闭') : '--' ?>
            </div>
            <div class="data-status">当前继电器1工作状态</div>
        </div>

        <!-- 继电器2状态 -->
        <div class="data-card">
            <h3>继电器2状态</h3>
            <div class="data-value" id="relay2Status">
                <?= isset($data['relay2']) ? ($data['relay2'] == 1 ? '开启' : '关闭') : '--' ?>
            </div>
            <div class="data-status">当前继电器2工作状态</div>
        </div>

        <!-- 灯状态 -->
        <div class="data-card">
            <h3>灯状态</h3>
            <div class="data-value" id="lightStatus">
                <?= isset($data['lightStatus']) ? ($data['lightStatus'] == 1 ? '开启' : '关闭') : '--' ?>
            </div>
            <div class="data-status">当前灯的工作状态</div>
        </div>

        <!-- 灯带状态 -->
        <div class="data-card">
            <h3>灯带状态</h3>
            <div class="data-value" id="stripStatus">
                <?= isset($data['stripStatus']) ? ($data['stripStatus'] == 1 ? '开启' : '关闭') : '--' ?>
            </div>
            <div class="data-status">当前灯带的工作状态</div>
        </div>

        <!-- 灯带颜色 -->
        <div class="data-card">
            <h3>灯带颜色</h3>
            <div class="data-value" id="stripColor">
                <div style="display: inline-block; width: 30px; height: 30px; border-radius: 50%; background-color: <?= isset($data['stripColor']) ? $data['stripColor'] : '#ffffff' ?>;"></div>
                <span style="margin-left: 10px;"><?= isset($data['stripColor']) ? $data['stripColor'] : '--' ?></span>
            </div>
            <div class="data-status">当前灯带的颜色</div>
        </div>
    </div>

    <div class="control-section">
        <h2>模块控制面板</h2>
        <div class="control-grid">
            <!-- 继电器1控制 -->
            <div class="control-card">
                <h3>继电器1控制</h3>
                <div class="btn-group">
                    <button class="control-btn btn-on" onclick="controlModule('relay1', 1)">开启</button>
                    <button class="control-btn btn-off" onclick="controlModule('relay1', 0)">关闭</button>
                </div>
            </div>

            <!-- 继电器2控制 -->
            <div class="control-card">
                <h3>继电器2控制</h3>
                <div class="btn-group">
                    <button class="control-btn btn-on" onclick="controlModule('relay2', 1)">开启</button>
                    <button class="control-btn btn-off" onclick="controlModule('relay2', 0)">关闭</button>
                </div>
            </div>

            <!-- 灯控制 -->
            <div class="control-card">
                <h3>灯控制</h3>
                <div class="btn-group">
                    <button class="control-btn btn-on" onclick="controlModule('lightStatus', 1)">开启</button>
                    <button class="control-btn btn-off" onclick="controlModule('lightStatus', 0)">关闭</button>
                </div>
            </div>

            <!-- 灯带开关控制 -->
            <div class="control-card">
                <h3>灯带开关控制</h3>
                <div class="btn-group">
                    <button class="control-btn btn-on" onclick="controlModule('stripStatus', 1)">开启</button>
                    <button class="control-btn btn-off" onclick="controlModule('stripStatus', 0)">关闭</button>
                </div>
            </div>

            <!-- 灯带颜色控制 -->
            <div class="control-card">
                <h3>灯带颜色控制</h3>
                <div style="margin-bottom: 15px;">
                    <input type="color" id="colorPicker" value="<?= isset($data['stripColor']) ? $data['stripColor'] : '#ff0000' ?>" style="width: 100%; height: 60px; border: none; border-radius: 10px; cursor: pointer;">
                </div>
                <div class="btn-group">
                    <button class="control-btn btn-on" onclick="setStripColor()">设置颜色</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // 数据缓存，用于比较数据是否变化
    let dataCache = {};
    
    // 自动刷新数据（5秒一次）
    setInterval(refreshAllData, 5000);
    
    // 初始化时立即刷新一次数据
    refreshAllData();
    
    // 并行刷新所有数据
    function refreshAllData() {
        const tags = ['temperature', 'humidity', 'light', 'motion', 'relay1', 'relay2', 'lightStatus', 'stripStatus', 'stripColor'];
        
        // 使用jQuery的Deferred对象实现并行请求
        const promises = tags.map(tag => {
            return $.ajax({
                url: '<?= Url::to(['weeemake/control']) ?>',
                type: 'GET',
                data: { tag: tag, operation: 'get' },
                dataType: 'json',
                timeout: 2000 // 设置2秒超时，避免单个请求阻塞
            });
        });
        
        // 当所有请求完成后更新数据
        $.when.apply($, promises).done(function() {
            // 更新最后更新时间
            $('#lastUpdate').text(new Date().toLocaleString());
            
            // 处理每个请求的结果
            for (let i = 0; i < arguments.length; i++) {
                try {
                    const response = arguments[i][0];
                    const tag = tags[i];
                    
                    if (response.success && response.data !== undefined) {
                        updateDataItem(tag, response.data);
                    }
                } catch (e) {
                    // 忽略单个请求的错误，不影响其他请求
                    console.error('处理数据失败:', e);
                }
            }
        });
    }
    
    // 更新单个数据项
    function updateDataItem(tag, value) {
        // 只有数据变化时才更新UI
        if (dataCache[tag] === value) {
            return;
        }
        
        // 更新缓存
        dataCache[tag] = value;
        
        // 根据不同的标签更新对应的UI
        switch (tag) {
            case 'temperature':
                $('#temperature').html(value + '<span class="data-unit">°C</span>');
                break;
            case 'humidity':
                $('#humidity').html(value + '<span class="data-unit">%</span>');
                break;
            case 'light':
                $('#light').html(value + '<span class="data-unit">lux</span>');
                break;
            case 'motion':
                $('#motion').text(value == 1 ? '有运动' : '无运动');
                break;
            case 'relay1':
                $('#relay1Status').text(value == 1 ? '开启' : '关闭');
                break;
            case 'relay2':
                $('#relay2Status').text(value == 1 ? '开启' : '关闭');
                break;
            case 'lightStatus':
                $('#lightStatus').text(value == 1 ? '开启' : '关闭');
                break;
            case 'stripStatus':
                $('#stripStatus').text(value == 1 ? '开启' : '关闭');
                break;
            case 'stripColor':
                // 确保是有效的十六进制颜色值
                if (value !== false && value !== undefined) {
                    const validColor = /^#[0-9A-Fa-f]{6}$/.test(value) ? value : '#ffffff';
                    $('#stripColor').html(
                        '<div style="display: inline-block; width: 30px; height: 30px; border-radius: 50%; background-color: ' + validColor + ';"></div>' +
                        '<span style="margin-left: 10px;">' + validColor + '</span>'
                    );
                    $('#colorPicker').val(validColor);
                } else {
                    const defaultColor = '#ffffff';
                    $('#stripColor').html(
                        '<div style="display: inline-block; width: 30px; height: 30px; border-radius: 50%; background-color: ' + defaultColor + ';"></div>' +
                        '<span style="margin-left: 10px;">--</span>'
                    );
                    $('#colorPicker').val(defaultColor);
                }
                break;
        }
    }

    // 控制模块函数
    function controlModule(tag, value) {
        // 显示加载状态
        $('button').addClass('loading');
        
        $.ajax({
            url: '<?= Url::to(['weeemake/control']) ?>',
            type: 'GET',
            data: { tag: tag, value: value },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    showMessage('成功控制 ' + tag + ' 为 ' + value, 'success');
                    // 立即更新单个数据项，而不是刷新所有数据
                    updateDataItem(tag, value);
                } else {
                    showMessage('控制失败: ' + response.message, 'error');
                }
            },
            error: function() {
                showMessage('控制请求失败，请稍后重试', 'error');
            },
            complete: function() {
                // 移除加载状态
                $('button').removeClass('loading');
            }
        });
    }

    // 设置灯带颜色
    function setStripColor() {
        const color = $('#colorPicker').val();
        
        // 显示加载状态
        $('button').addClass('loading');
        
        $.ajax({
            url: '<?= Url::to(['weeemake/control']) ?>',
            type: 'GET',
            data: { tag: 'stripColor', value: color },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    showMessage('成功设置灯带颜色为 ' + color, 'success');
                    // 立即更新灯带颜色，而不是刷新所有数据
                    updateDataItem('stripColor', color);
                } else {
                    showMessage('设置颜色失败: ' + response.message, 'error');
                }
            },
            error: function() {
                showMessage('设置颜色请求失败，请稍后重试', 'error');
            },
            complete: function() {
                // 移除加载状态
                $('button').removeClass('loading');
            }
        });
    }

    // 显示消息
    function showMessage(message, type) {
        const messageDiv = $('#message');
        messageDiv.text(message);
        messageDiv.css({
            display: 'block',
            backgroundColor: type == 'success' ? 'rgba(76, 175, 80, 0.1)' : 'rgba(244, 67, 54, 0.1)',
            color: type == 'success' ? '#4caf50' : '#f44336',
            borderLeftColor: type == 'success' ? '#4caf50' : '#f44336'
        });
        
        // 3秒后自动隐藏
        setTimeout(function() {
            messageDiv.fadeOut();
        }, 3000);
    }
</script>