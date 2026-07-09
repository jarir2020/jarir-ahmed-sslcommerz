<?php

namespace JarirAhmed\SSLCommerz\Tests;

use JarirAhmed\SSLCommerz\SSLCommerz;
use PHPUnit\Framework\TestCase;

class SSLCommerzTest extends TestCase
{
    // ---- Constructor ----

    public function test_construct_sandbox_by_default(): void
    {
        $ssl = new SSLCommerz('test_id', 'test_pass');
        $this->assertTrue($ssl->isSandbox());
    }

    public function test_construct_live(): void
    {
        $ssl = new SSLCommerz('test_id', 'test_pass', true);
        $this->assertFalse($ssl->isSandbox());
    }

    // ---- generateTransactionId ----

    public function test_generate_transaction_id_has_prefix(): void
    {
        $ssl = new SSLCommerz('test', 'test');
        $tid = $ssl->generateTransactionId('TEST');
        $this->assertStringStartsWith('TEST_', $tid);
    }

    public function test_generate_transaction_id_default_prefix(): void
    {
        $ssl = new SSLCommerz('test', 'test');
        $tid = $ssl->generateTransactionId();
        $this->assertStringStartsWith('SSLCZ_', $tid);
    }

    public function test_generate_transaction_id_is_unique(): void
    {
        $ssl = new SSLCommerz('test', 'test');
        $t1 = $ssl->generateTransactionId();
        $t2 = $ssl->generateTransactionId();
        $this->assertNotEquals($t1, $t2);
    }

    // ---- initiate validation ----

    public function test_initiate_throws_on_missing_tran_id(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $ssl = new SSLCommerz('test', 'test');
        $ssl->initiate([
            'amount' => 100,
            'product_name' => 'Test',
            'cus_name' => 'John',
            'cus_email' => 'j@t.com',
            'cus_phone' => '123',
            'success_url' => 'https://example.com/success',
            'fail_url' => 'https://example.com/fail',
            'cancel_url' => 'https://example.com/cancel',
            // missing tran_id
        ]);
    }

    public function test_initiate_throws_on_missing_success_url(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $ssl = new SSLCommerz('test', 'test');
        $ssl->initiate([
            'amount' => 100,
            'tran_id' => 'TXN_1',
            'product_name' => 'Test',
            'cus_name' => 'John',
            'cus_email' => 'j@t.com',
            'cus_phone' => '123',
            // missing success_url, fail_url, cancel_url
        ]);
    }

    // ---- validate ----

    public function test_validate_throws_on_empty_val_id(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $ssl = new SSLCommerz('test', 'test');
        $ssl->validate('');
    }

    // ---- verifyIpn ----

    public function test_verify_ipn_empty_data(): void
    {
        $ssl = new SSLCommerz('test', 'test');
        $result = $ssl->verifyIpn([]);
        $this->assertFalse($result['verified']);
        $this->assertEquals('Empty IPN data', $result['error']);
    }

    public function test_verify_ipn_valid_status(): void
    {
        $ssl = new SSLCommerz('test', 'test');
        $result = $ssl->verifyIpn(['status' => 'VALID']);
        $this->assertTrue($result['verified']);
    }

    public function test_verify_ipn_invalid_status(): void
    {
        $ssl = new SSLCommerz('test', 'test');
        $result = $ssl->verifyIpn(['status' => 'FAILED']);
        $this->assertFalse($result['verified']);
        $this->assertStringContainsString('FAILED', $result['error']);
    }

    public function test_verify_ipn_with_hash(): void
    {
        // Simulate a valid hash
        $storePass = 'test_store_pass';
        $postData = [
            'status'          => 'VALID',
            'tran_id'         => 'TXN_001',
            'currency'        => 'BDT',
            'amount'          => '100.00',
            'verify_key'      => 'status,tran_id,currency,amount',
            // These are the actual POST keys that come from SSLCommerz,
            // but for the hash test we just need to verify our logic works
        ];

        // Build expected hash
        $keys = explode(',', $postData['verify_key']);
        $expected = '';
        foreach ($keys as $key) {
            $expected .= ($postData[$key] ?? '') . '~';
        }
        $expected .= $storePass;
        $postData['verify_sign'] = strtoupper(hash('md5', $expected));

        $ssl = new SSLCommerz('test_id', $storePass);
        $result = $ssl->verifyIpn($postData);
        $this->assertTrue($result['verified']);
    }

    public function test_verify_ipn_bad_hash(): void
    {
        $ssl = new SSLCommerz('test_id', 'different_pass');
        $result = $ssl->verifyIpn([
            'status'      => 'VALID',
            'verify_key'  => 'status',
            'verify_sign' => 'WRONGHASH',
        ]);
        $this->assertFalse($result['verified']);
        $this->assertStringContainsString('Hash', $result['error']);
    }

    // ---- generateTranId after construct ----

    public function test_generate_tran_id_format(): void
    {
        $ssl = new SSLCommerz('test', 'test');
        $tid = $ssl->generateTransactionId('MYSHOP');
        // Format: PREFIX_timestamp_hexstring
        $parts = explode('_', $tid);
        $this->assertCount(3, $parts);
        $this->assertEquals('MYSHOP', $parts[0]);
        $this->assertIsNumeric($parts[1]);
    }
}
