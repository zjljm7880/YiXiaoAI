/**
 * 良田高拍仪集成模块
 * 基于官方跨浏览器控件 SDK V1.2.23
 * 
 * 通信方式: WebSocket (端口 9000) + JSON 消息
 * 不使用 QWebChannel，直接发送 JSON 命令
 */

// 全局变量
window._eloamSocket = null;
window._eloamCamera = null;
window._eloamCallbacks = {};

/**
 * 连接高拍仪服务
 * @param {string} wsUrl WebSocket地址，默认 ws://127.0.0.1:9000
 * @param {Function} callback 回调(error, camera)
 */
window.initEloamCamera = function(wsUrl, callback) {
    if (typeof wsUrl === 'function') {
        callback = wsUrl;
        wsUrl = 'ws://127.0.0.1:9000';
    }

    wsUrl = wsUrl || 'ws://127.0.0.1:9000';
    
    // 如果已经连接，先关闭
    if (window._eloamSocket) {
        window._eloamSocket.close();
    }
    
    var socket = new WebSocket(wsUrl);
    window._eloamSocket = socket;
    
    socket.onopen = function() {
        console.log('[Eloam] WebSocket连接成功，端口: ' + wsUrl);
        
        // 连接成功后，发送初始化命令
        window._sendMsg({ 'function': 'InitDevs' });
    };
    
    socket.onmessage = function(event) {
        if (typeof event.data === 'string') {
            try {
                var data = JSON.parse(event.data);
                window._handleMessage(data);
            } catch (e) {
                console.error('[Eloam] 消息解析失败:', e);
            }
        }
    };
    
    socket.onclose = function(event) {
        console.log('[Eloam] WebSocket连接关闭', event);
        window._eloamCamera = null;
        
        if (window._eloamCallbacks.onClose) {
            window._eloamCallbacks.onClose(event);
        }
    };
    
    socket.onerror = function(error) {
        console.error('[Eloam] WebSocket错误:', error);
        if (callback) callback(error);
    };
    
    // 保存回调
    window._eloamCallbacks.connect = callback;
    
    return socket;
};

/**
 * 发送消息到服务端
 */
window._sendMsg = function(msg) {
    if (window._eloamSocket && window._eloamSocket.readyState === WebSocket.OPEN) {
        window._eloamSocket.send(JSON.stringify(msg));
    }
};

/**
 * 处理接收到的消息
 */
window._handleMessage = function(data) {
    var funcName = data.function;
    var ret = data.ret;
    
    // 只对关键消息打印完整日志
    if (funcName !== 'ImageCallback') {
        console.log('[Eloam] 收到消息:', JSON.stringify(data));
    }
    
    // ImageCallback 特殊处理 - 直接在这里处理，不依赖后面的 if 分支
    if (funcName === 'ImageCallback') {
        console.log('[Eloam] >>> ImageCallback 到达!');
        console.log('[Eloam]     data.value 存在:', !!data.value);
        console.log('[Eloam]     data.mine:', data.mine);
        console.log('[Eloam]     _eloamCallbacks.onImage:', !!window._eloamCallbacks?.onImage);
        
        if (data.value && window._eloamCallbacks?.onImage) {
            var rawBase64 = String(data.value).replace(/[\r\n\s]/g, '');

            // 【关键修复】检查是否已包含 data: 前缀（SDK 可能自带）
            var imageData;
            if (rawBase64.indexOf('data:') === 0) {
                imageData = rawBase64;
            } else {
                var mimeType = data.mine || 'image/jpeg';
                imageData = 'data:' + mimeType + ';base64,' + rawBase64;
            }
            console.log('[Eloam] 调用 onImage, 数据长度:', rawBase64.length);
            window._eloamCallbacks.onImage(imageData);
        }
        return;  // 处理完直接返回
    }
    
    // 初始化设备
    if (funcName === 'InitDevs') {
        if (ret >= 0) {
            console.log('[Eloam] 设备初始化成功');
            
            // 初始化成功后，获取设备数量
            window._sendMsg({ 'function': 'GetDeviceCount' });
        } else {
            console.error('[Eloam] 设备初始化失败');
            if (window._eloamCallbacks.connect) {
                window._eloamCallbacks.connect(new Error('设备初始化失败'));
            }
        }
        return;
    }
    
    // 获取设备数量
    if (funcName === 'GetDeviceCount') {
        var deviceCount = data.value;
        console.log('[Eloam] 检测到设备数量:', deviceCount);
        
        if (deviceCount > 0) {
            // 创建设备对象
            window._eloamCamera = {
                deviceCount: deviceCount,
                deviceIndex: 0
            };
            
            // 获取分辨率
            window._sendMsg({ 'function': 'GetResolution', 'device': 0 });
            
            // 连接成功回调
            if (window._eloamCallbacks.connect) {
                window._eloamCallbacks.connect(null, window._eloamCamera);
            }
        } else {
            console.error('[Eloam] 未检测到设备');
            if (window._eloamCallbacks.connect) {
                window._eloamCallbacks.connect(new Error('未检测到设备'));
            }
        }
        return;
    }
    
    // 获取分辨率
    if (funcName === 'GetResolution') {
        var resolutions = data.value ? data.value.split('|') : [];
        console.log('[Eloam] 分辨率列表:', resolutions);
        
        if (window._eloamCamera) {
            window._eloamCamera.resolutions = resolutions;
        }
        return;
    }
    
    // 打开摄像头
    if (funcName === 'OpenCamera') {
        console.log('[Eloam] OpenCamera 返回: ret=' + ret + ', hasValue=' + (!!data.value) + ', datacallback=' + data.datacallback);
        if (ret >= 0) {
            console.log('[Eloam] 摄像头已打开，等待视频流...');
            if (window._eloamCallbacks.onCameraOpen) {
                window._eloamCallbacks.onCameraOpen();
            }
        } else {
            console.error('[Eloam] 打开摄像头失败');
            if (window._eloamCallbacks.onError) {
                window._eloamCallbacks.onError(new Error('打开摄像头失败'));
            }
        }
        return;
    }
    
    // 关闭摄像头
    if (funcName === 'CloseCamera') {
        console.log('[Eloam] 摄像头已关闭');
        if (window._eloamCallbacks.onCameraClose) {
            window._eloamCallbacks.onCameraClose();
        }
        return;
    }
    
    // 自动拍照检测回调
    if (funcName === 'AutoDetectScan') {
        console.log('[Eloam] >>> AutoDetectScan 返回: ret=' + ret);
        if (ret >= 0 && data.value) {
            var rawBase64 = String(data.value).replace(/[\r\n\s]/g, '');
            var imageData;
            if (rawBase64.indexOf('data:') === 0) {
                imageData = rawBase64;
            } else {
                imageData = 'data:image/jpeg;base64,' + rawBase64;
            }
            console.log('[Eloam] 自动检测拍照成功, base64长度:', rawBase64.length);
            
            if (window._eloamCallbacks.onAutoDetect) {
                window._eloamCallbacks.onAutoDetect(imageData);
            }
        } else if (ret < 0) {
            console.error('[Eloam] 自动检测失败: ret=' + ret);
            if (window._eloamCallbacks.onAutoDetectError) {
                window._eloamCallbacks.onAutoDetectError(new Error('自动检测失败, ret=' + ret));
            }
        }
        return;
    }
    
    // 拍照完成
    if (funcName === 'ScanImage') {
        console.log('[Eloam] ScanImage: ret=' + ret + ', hasValue=' + (!!data.value) + ', value长度=' + (data.value ? data.value.length : 0));
        if (ret >= 0 && data.value) {
            var rawBase64 = String(data.value).replace(/[\r\n\s]/g, '');
            var imageData;
            if (rawBase64.indexOf('data:') === 0) {
                imageData = rawBase64;
            } else {
                imageData = 'data:image/jpeg;base64,' + rawBase64;
            }
            console.log('[Eloam] 拍照成功, base64长度:', rawBase64.length);
            
            if (window._eloamCallbacks.onCapture) {
                window._eloamCallbacks.onCapture(null, imageData);
            }
        } else {
            console.error('[Eloam] 拍照失败: ret=' + ret);
            if (window._eloamCallbacks.onCapture) {
                window._eloamCallbacks.onCapture(new Error('拍照失败, ret=' + ret));
            }
        }
        return;
    }
};

/**
 * 打开摄像头
 * @param {number} deviceIndex 设备索引，默认0
 * @param {number} resolutionIndex 分辨率索引，默认0
 */
window.openEloamCamera = function(deviceIndex, resolutionIndex) {
    deviceIndex = deviceIndex || 0;
    resolutionIndex = resolutionIndex || 0;
    
    console.log('[Eloam] 正在打开摄像头, device=' + deviceIndex + ', resolution=' + resolutionIndex);
    
    window._sendMsg({
        'function': 'OpenCamera',
        'device': deviceIndex,
        'resolution': resolutionIndex,
        'datacallback': true,  // 开启数据回调（实时预览）
        'type': 0  // 主摄像头
    });
};

/**
 * 关闭摄像头
 */
window.closeEloamCameraDevice = function(deviceIndex) {
    deviceIndex = deviceIndex || 0;
    window._sendMsg({
        'function': 'CloseCamera',
        'device': deviceIndex
    });
};

/**
 * 拍照
 * @param {Function} callback 回调(error, base64Image)
 */
window.captureEloamImage = function(callback) {
    window._eloamCallbacks.onCapture = callback;
    
    window._sendMsg({
        'function': 'ScanImage',
        'imagepath': '',  // 空字符串返回base64
        'colorize': 0,
        'type': true,     // 保存到图片列表
        'quality': 80     // JPEG质量 0-100
    });
};

/**
 * 设置回调函数
 */
window.setEloamCallbacks = function(callbacks) {
    if (callbacks.onImage) window._eloamCallbacks.onImage = callbacks.onImage;
    if (callbacks.onCapture) window._eloamCallbacks.onCapture = callbacks.onCapture;
    if (callbacks.onCameraOpen) window._eloamCallbacks.onCameraOpen = callbacks.onCameraOpen;
    if (callbacks.onCameraClose) window._eloamCallbacks.onCameraClose = callbacks.onCameraClose;
    if (callbacks.onError) window._eloamCallbacks.onError = callbacks.onError;
    if (callbacks.onClose) window._eloamCallbacks.onClose = callbacks.onClose;
    if (callbacks.onAutoDetect) window._eloamCallbacks.onAutoDetect = callbacks.onAutoDetect;
    if (callbacks.onAutoDetectError) window._eloamCallbacks.onAutoDetectError = callbacks.onAutoDetectError;
};

/**
 * 断开连接
 */
window.closeEloamCamera = function() {
    if (window._eloamSocket) {
        window._eloamSocket.close();
        window._eloamSocket = null;
    }
    window._eloamCamera = null;
    window._eloamCallbacks = {};
};

/**
 * 设置自动纠偏
 * @param {boolean} enable true=开启, false=关闭
 */
window.setEloamDeskew = function(enable) {
    window._sendMsg({
        'function': 'SetDeskew',
        'isdeskew': enable ? 1 : 0
    });
    console.log('[Eloam] 发送 SetDeskew:', enable ? 1 : 0);
};

/**
 * 开始自动拍照检测（检测到纸张边缘自动拍照）
 */
window.startEloamAutoDetect = function() {
    window._sendMsg({
        'function': 'StartAutoDetectScan'
    });
    console.log('[Eloam] 发送 StartAutoDetectScan');
};

/**
 * 停止自动拍照检测
 */
window.stopEloamAutoDetect = function() {
    window._sendMsg({
        'function': 'StopAutoDetectScan'
    });
    console.log('[Eloam] 发送 StopAutoDetectScan');
};

/**
 * 设置图像处理方式（用于拍照时）
 * @param {number} mode 0:不处理, 1:色彩增强, 2:去底色, 3:二值化, 4:灰度, 5:反色, 6:文档
 */
window.setEloamImageMode = function(mode) {
    window._eloamImageMode = mode || 0;
};

/**
 * 获取当前图像处理模式
 * @returns {number}
 */
window.getEloamImageMode = function() {
    return window._eloamImageMode || 0;
};

console.log('[Eloam] qwebchannel.js 已加载 (JSON消息模式)');
