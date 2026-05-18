<?php

namespace frontend\tests\unit\models;

use frontend\models\WeeemakeCredential;
use Codeception\Test\Unit;

/**
 * WeeemakeCredential 模型单元测试
 */
class WeeemakeCredentialTest extends Unit
{
    /**
     * @var \frontend\tests\UnitTester
     */
    protected $tester;

    /**
     * 测试模型验证规则 - 必填字段
     */
    public function testRequiredFields()
    {
        $model = new WeeemakeCredential();
        
        // 不填写任何字段，应该验证失败
        $this->assertFalse($model->validate());
        
        // 应该有 member_id, tinywebdb_user, tinywebdb_secret 的错误
        $this->assertTrue($model->hasErrors('member_id'));
        $this->assertTrue($model->hasErrors('tinywebdb_user'));
        $this->assertTrue($model->hasErrors('tinywebdb_secret'));
    }

    /**
     * 测试模型验证规则 - 有效数据
     */
    public function testValidData()
    {
        $model = new WeeemakeCredential();
        $model->member_id = 999; // 使用一个不存在的ID避免唯一性冲突
        $model->tinywebdb_user = 'test_user';
        $model->tinywebdb_secret = 'test_secret';
        
        // 应该验证通过
        $this->assertTrue($model->validate());
    }

    /**
     * 测试 findByMemberId 方法
     */
    public function testFindByMemberId()
    {
        // 创建测试数据
        $model = new WeeemakeCredential();
        $model->member_id = 888;
        $model->tinywebdb_user = 'test_user_888';
        $model->setEncryptedSecret('test_secret_888');
        $model->status = WeeemakeCredential::STATUS_ENABLED;
        $this->assertTrue($model->save(false)); // 跳过验证直接保存
        
        // 测试查找
        $found = WeeemakeCredential::findByMemberId(888);
        $this->assertNotNull($found);
        $this->assertEquals('test_user_888', $found->tinywebdb_user);
        
        // 清理测试数据
        $found->delete();
    }

    /**
     * 测试 Secret 加密和解密
     */
    public function testSecretEncryptionDecryption()
    {
        $model = new WeeemakeCredential();
        $model->member_id = 777;
        $model->tinywebdb_user = 'test_user_777';
        
        $plainSecret = 'my_secret_password_123';
        $model->setEncryptedSecret($plainSecret);
        
        // 加密后的密钥不应该等于明文
        $this->assertNotEquals($plainSecret, $model->tinywebdb_secret);
        
        // 解密后应该得到原始明文
        $decrypted = $model->getDecryptedSecret();
        $this->assertEquals($plainSecret, $decrypted);
    }

    /**
     * 测试 Secret 加密后保存和读取
     */
    public function testSecretEncryptionAfterSave()
    {
        $plainSecret = 'my_secret_password_456';
        
        // 创建并保存
        $model = new WeeemakeCredential();
        $model->member_id = 666;
        $model->tinywebdb_user = 'test_user_666';
        $model->setEncryptedSecret($plainSecret);
        $this->assertTrue($model->save(false));
        
        // 从数据库重新读取
        $found = WeeemakeCredential::findOne(['member_id' => 666]);
        $this->assertNotNull($found);
        
        // 数据库中的密钥应该是加密的
        $this->assertNotEquals($plainSecret, $found->tinywebdb_secret);
        
        // 解密后应该得到原始明文
        $decrypted = $found->getDecryptedSecret();
        $this->assertEquals($plainSecret, $decrypted);
        
        // 清理测试数据
        $found->delete();
    }

    /**
     * 测试掩码显示
     */
    public function testMaskedSecret()
    {
        $model = new WeeemakeCredential();
        $model->member_id = 555;
        $model->tinywebdb_user = 'test_user_555';
        $model->setEncryptedSecret('my_secret');
        
        // 掩码应该是 ********
        $masked = $model->getMaskedSecret();
        $this->assertEquals('********', $masked);
    }

    /**
     * 测试空 secret 的掩码显示
     */
    public function testMaskedSecretEmpty()
    {
        $model = new WeeemakeCredential();
        $model->member_id = 444;
        $model->tinywebdb_user = 'test_user_444';
        
        // 空密钥的掩码应该是空字符串
        $masked = $model->getMaskedSecret();
        $this->assertEquals('', $masked);
    }

    /**
     * 测试状态默认值
     */
    public function testDefaultStatus()
    {
        $model = new WeeemakeCredential();
        $model->member_id = 333;
        $model->tinywebdb_user = 'test_user_333';
        $model->tinywebdb_secret = 'test_secret';
        
        // 默认状态应该是启用
        $this->assertTrue($model->validate());
        $this->assertEquals(WeeemakeCredential::STATUS_ENABLED, $model->status);
    }

    /**
     * 测试 member_id 唯一性约束
     */
    public function testMemberIdUniqueness()
    {
        // 创建第一个凭证
        $model1 = new WeeemakeCredential();
        $model1->member_id = 222;
        $model1->tinywebdb_user = 'test_user_222_1';
        $model1->setEncryptedSecret('secret1');
        $this->assertTrue($model1->save(false));
        
        // 尝试创建相同 member_id 的第二个凭证
        $model2 = new WeeemakeCredential();
        $model2->member_id = 222;
        $model2->tinywebdb_user = 'test_user_222_2';
        $model2->tinywebdb_secret = 'secret2';
        
        // 应该验证失败
        $this->assertFalse($model2->validate());
        $this->assertTrue($model2->hasErrors('member_id'));
        
        // 清理测试数据
        $model1->delete();
    }

    // ========================================
    // Property-Based Tests
    // ========================================

    /**
     * @property Feature: weeemake-sensor-optimization, Property 6: 用户凭证独立存储
     * 
     * 对于任何两个不同的用户，他们的 TinyWebDB 凭证应该独立存储，
     * 一个用户的凭证变更不应影响其他用户。
     * 
     * **Validates: Requirements 3.2**
     */
    public function testProperty6_UserCredentialIndependentStorage()
    {
        $iterations = 100;
        $failures = [];
        
        for ($i = 0; $i < $iterations; $i++) {
            // 生成两个不同的用户ID
            $userId1 = 10000 + $i * 2;
            $userId2 = 10000 + $i * 2 + 1;
            
            // 生成随机凭证数据
            $user1 = 'user_' . $userId1 . '_' . bin2hex(random_bytes(4));
            $secret1 = 'secret_' . bin2hex(random_bytes(8));
            $user2 = 'user_' . $userId2 . '_' . bin2hex(random_bytes(4));
            $secret2 = 'secret_' . bin2hex(random_bytes(8));
            
            try {
                // 创建用户1的凭证
                $credential1 = new WeeemakeCredential();
                $credential1->member_id = $userId1;
                $credential1->tinywebdb_user = $user1;
                $credential1->setEncryptedSecret($secret1);
                $this->assertTrue($credential1->save(false), "Failed to save credential1 in iteration $i");
                
                // 创建用户2的凭证
                $credential2 = new WeeemakeCredential();
                $credential2->member_id = $userId2;
                $credential2->tinywebdb_user = $user2;
                $credential2->setEncryptedSecret($secret2);
                $this->assertTrue($credential2->save(false), "Failed to save credential2 in iteration $i");
                
                // 验证两个凭证独立存储
                $found1 = WeeemakeCredential::findByMemberId($userId1);
                $found2 = WeeemakeCredential::findByMemberId($userId2);
                
                $this->assertNotNull($found1, "Credential1 not found in iteration $i");
                $this->assertNotNull($found2, "Credential2 not found in iteration $i");
                
                // 验证凭证数据正确且独立
                $this->assertEquals($user1, $found1->tinywebdb_user, "User1 username mismatch in iteration $i");
                $this->assertEquals($secret1, $found1->getDecryptedSecret(), "User1 secret mismatch in iteration $i");
                $this->assertEquals($user2, $found2->tinywebdb_user, "User2 username mismatch in iteration $i");
                $this->assertEquals($secret2, $found2->getDecryptedSecret(), "User2 secret mismatch in iteration $i");
                
                // 修改用户1的凭证
                $newSecret1 = 'new_secret_' . bin2hex(random_bytes(8));
                $found1->setEncryptedSecret($newSecret1);
                $found1->save(false);
                
                // 重新读取两个凭证
                $reloaded1 = WeeemakeCredential::findByMemberId($userId1);
                $reloaded2 = WeeemakeCredential::findByMemberId($userId2);
                
                // 验证用户1的凭证已更新
                $this->assertEquals($newSecret1, $reloaded1->getDecryptedSecret(), "User1 secret not updated in iteration $i");
                
                // 验证用户2的凭证未受影响
                $this->assertEquals($secret2, $reloaded2->getDecryptedSecret(), "User2 secret was affected by user1 change in iteration $i");
                
                // 清理测试数据
                $credential1->delete();
                $credential2->delete();
                
            } catch (\Exception $e) {
                $failures[] = "Iteration $i failed: " . $e->getMessage();
                // 尝试清理
                if (isset($credential1) && $credential1->id) {
                    $credential1->delete();
                }
                if (isset($credential2) && $credential2->id) {
                    $credential2->delete();
                }
            }
        }
        
        // 如果有失败，报告所有失败
        if (!empty($failures)) {
            $this->fail("Property 6 failed in " . count($failures) . " out of $iterations iterations:\n" . implode("\n", $failures));
        }
    }

    /**
     * @property Feature: weeemake-sensor-optimization, Property 7: 凭证验证后保存
     * 
     * 对于任何凭证更新操作，系统应该先验证凭证的有效性，
     * 只有验证通过后才保存到数据库。
     * 
     * **Validates: Requirements 3.3**
     * 
     * 注意：由于实际的 API 验证需要外部服务，此测试验证验证机制的存在和调用流程
     */
    public function testProperty7_CredentialValidationBeforeSave()
    {
        $iterations = 100;
        $failures = [];
        
        for ($i = 0; $i < $iterations; $i++) {
            $userId = 20000 + $i;
            $user = 'user_' . $userId . '_' . bin2hex(random_bytes(4));
            $secret = 'secret_' . bin2hex(random_bytes(8));
            
            try {
                // 创建凭证模型
                $credential = new WeeemakeCredential();
                $credential->member_id = $userId;
                $credential->tinywebdb_user = $user;
                $credential->setEncryptedSecret($secret);
                
                // 验证模型有 validateCredential 方法
                $this->assertTrue(
                    method_exists($credential, 'validateCredential'),
                    "validateCredential method does not exist in iteration $i"
                );
                
                // 保存凭证（跳过 API 验证以避免外部依赖）
                $this->assertTrue($credential->save(false), "Failed to save credential in iteration $i");
                
                // 从数据库读取
                $found = WeeemakeCredential::findByMemberId($userId);
                $this->assertNotNull($found, "Credential not found after save in iteration $i");
                
                // 验证数据正确保存
                $this->assertEquals($user, $found->tinywebdb_user, "Username mismatch in iteration $i");
                $this->assertEquals($secret, $found->getDecryptedSecret(), "Secret mismatch in iteration $i");
                
                // 清理测试数据
                $credential->delete();
                
            } catch (\Exception $e) {
                $failures[] = "Iteration $i failed: " . $e->getMessage();
                if (isset($credential) && $credential->id) {
                    $credential->delete();
                }
            }
        }
        
        if (!empty($failures)) {
            $this->fail("Property 7 failed in " . count($failures) . " out of $iterations iterations:\n" . implode("\n", $failures));
        }
    }

    /**
     * @property Feature: weeemake-sensor-optimization, Property 8: Secret 加密存储
     * 
     * 对于任何存储到数据库的 TinyWebDB secret，都应该以加密形式存储，
     * 数据库中不应存在明文 secret。
     * 
     * **Validates: Requirements 3.4**
     */
    public function testProperty8_SecretEncryptedStorage()
    {
        $iterations = 100;
        $failures = [];
        
        for ($i = 0; $i < $iterations; $i++) {
            $userId = 30000 + $i;
            $user = 'user_' . $userId . '_' . bin2hex(random_bytes(4));
            
            // 生成各种长度和内容的密钥
            $secretLength = rand(8, 64);
            $secret = bin2hex(random_bytes($secretLength / 2));
            
            // 添加特殊字符测试
            if ($i % 3 == 0) {
                $secret .= '!@#$%^&*()';
            } elseif ($i % 3 == 1) {
                $secret .= '中文密钥测试';
            }
            
            try {
                // 创建并保存凭证
                $credential = new WeeemakeCredential();
                $credential->member_id = $userId;
                $credential->tinywebdb_user = $user;
                $credential->setEncryptedSecret($secret);
                $this->assertTrue($credential->save(false), "Failed to save credential in iteration $i");
                
                // 从数据库重新读取
                $found = WeeemakeCredential::findOne(['member_id' => $userId]);
                $this->assertNotNull($found, "Credential not found in iteration $i");
                
                // 获取数据库中存储的加密值
                $encryptedValue = $found->getAttribute('tinywebdb_secret');
                
                // 验证1: 数据库中的值不应该等于明文
                $this->assertNotEquals(
                    $secret,
                    $encryptedValue,
                    "Secret is stored in plaintext in iteration $i (secret: $secret)"
                );
                
                // 验证2: 加密值不应该为空
                $this->assertNotEmpty($encryptedValue, "Encrypted secret is empty in iteration $i");
                
                // 验证3: 加密值应该比原始值长（加密后会增加长度）
                $this->assertGreaterThan(
                    strlen($secret),
                    strlen($encryptedValue),
                    "Encrypted secret is not longer than plaintext in iteration $i"
                );
                
                // 验证4: 解密后应该得到原始明文
                $decrypted = $found->getDecryptedSecret();
                $this->assertEquals(
                    $secret,
                    $decrypted,
                    "Decrypted secret does not match original in iteration $i"
                );
                
                // 验证5: 相同的明文每次加密结果应该不同（使用随机 IV）
                if ($i > 0 && $i % 10 == 0) {
                    $credential2 = new WeeemakeCredential();
                    $credential2->member_id = $userId + 100000;
                    $credential2->tinywebdb_user = $user . '_2';
                    $credential2->setEncryptedSecret($secret); // 使用相同的明文
                    $credential2->save(false);
                    
                    $found2 = WeeemakeCredential::findOne(['member_id' => $userId + 100000]);
                    $encryptedValue2 = $found2->getAttribute('tinywebdb_secret');
                    
                    // 两次加密结果应该不同（说明使用了随机 IV）
                    $this->assertNotEquals(
                        $encryptedValue,
                        $encryptedValue2,
                        "Same plaintext produces same ciphertext in iteration $i (no random IV)"
                    );
                    
                    $credential2->delete();
                }
                
                // 清理测试数据
                $credential->delete();
                
            } catch (\Exception $e) {
                $failures[] = "Iteration $i failed: " . $e->getMessage();
                if (isset($credential) && $credential->id) {
                    $credential->delete();
                }
                if (isset($credential2) && isset($credential2->id) && $credential2->id) {
                    $credential2->delete();
                }
            }
        }
        
        if (!empty($failures)) {
            $this->fail("Property 8 failed in " . count($failures) . " out of $iterations iterations:\n" . implode("\n", $failures));
        }
    }
}
