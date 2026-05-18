<!DOCTYPE html>
<html>
<head>
    <title>Token Debug</title>
    <style>
        body { font-family: monospace; padding: 20px; }
        .success { color: green; }
        .error { color: red; }
        pre { background: #f4f4f4; padding: 10px; overflow-x: auto; }
    </style>
</head>
<body>
    <h1>Token Debug</h1>
    <h2>Step 1: Login</h2>
    <form method="post" action="/api/v1/tutor/auth/login">
        <button type="submit">Login as 王老师</button>
    </form>
    
    <h2>Step 2: Test Auth Classes</h2>
    <form method="get" action="/api/v1/tutor/auth/classes">
        <label>Token: <input type="text" name="access-token" size="60" /></label>
        <button type="submit">Test Classes API</button>
    </form>
    
    <h2>Step 3: Direct Token Query</h2>
    <?php
    try {
        require __DIR__ . '/../vendor/autoload.php';
        require __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';
        
        $config = require __DIR__ . '/../config/web.php';
        $app = new yii\web\Application($config);
        
        echo '<h3>Database Query</h3>';
        
        // 直接查询
        $token = \common\models\api\AccessToken::find()
            ->where(['status' => 1])
            ->orderBy(['id' => SORT_DESC])
            ->one();
            
        if ($token) {
            echo '<p class="success">Token Found!</p>';
            echo '<pre>';
            echo 'id: ' . $token->id . "\n";
            echo 'member_id: ' . $token->member_id . "\n";
            echo 'access_token: ' . $token->access_token . "\n";
            echo 'getId(): ' . $token->getId() . "\n";
            echo '</pre>';
            
            // 测试 findIdentityByAccessToken
            echo '<h3>findIdentityByAccessToken Test</h3>';
            $identity = \common\models\api\AccessToken::findIdentityByAccessToken($token->access_token);
            if ($identity) {
                echo '<p class="success">Identity Found! getId()=' . $identity->getId() . '</p>';
            } else {
                echo '<p class="error">Identity Not Found!</p>';
            }
        } else {
            echo '<p class="error">No tokens in database</p>';
        }
        
        // 查询王老师的教师信息
        echo '<h3>Teacher Query</h3>';
        $db = Yii::$app->db;
        $teacher = $db->createCommand('
            SELECT id, name, user_id 
            FROM {{%addon_tutor_teacher}} 
            WHERE user_id = :userId
        ', [':userId' => 4])->queryOne();
        
        if ($teacher) {
            echo '<pre>';
            echo 'Teacher ID: ' . $teacher['id'] . "\n";
            echo 'Teacher Name: ' . $teacher['name'] . "\n";
            echo 'User ID: ' . $teacher['user_id'] . "\n";
            echo '</pre>';
        } else {
            echo '<p class="error">Teacher not found</p>';
        }
        
    } catch (Exception $e) {
        echo '<p class="error">Error: ' . $e->getMessage() . '</p>';
        echo '<pre>' . $e->getTraceAsString() . '</pre>';
    }
    ?>
</body>
</html>
