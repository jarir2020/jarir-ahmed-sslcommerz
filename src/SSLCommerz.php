<?php

namespace JarirAhmed\SSLCommerz;

/**
 * SSLCommerz Payment Gateway PHP SDK.
 *
 * Initiate payments, validate transactions, and handle IPN callbacks
 * for Bangladesh's leading payment gateway.
 *
 * Usage:
 *   $ssl = new SSLCommerz('store_id', 'store_password', $isLive);
 *
 *   // Initiate a payment
 *   $result = $ssl->initiate([...]);
 *   // redirect to $result['GatewayPageURL']
 *
 *   // Validate after callback
 *   $ssl->validate($valId);
 *
 *   // Verify IPN data
 *   $ssl->verifyIpn($_POST);
 */
class SSLCommerz
{
    private string $storeId;
    private string $storePassword;
    private string $apiUrl;
    private string $validatorUrl;

    private const SANDBOX_API       = 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php';
    private const SANDBOX_VALIDATOR = 'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php';
    private const LIVE_API          = 'https://securepay.sslcommerz.com/gwprocess/v4/api.php';
    private const LIVE_VALIDATOR    = 'https://securepay.sslcommerz.com/validator/api/validationserverAPI.php';

    /**
     * @param string $storeId      SSLCommerz store ID.
     * @param string $storePassword SSLCommerz store password.
     * @param bool   $isLive       Use live (true) or sandbox (false) environment.
     */
    public function __construct(
        string $storeId,
        string $storePassword,
        bool   $isLive = false
    ) {
        $this->storeId      = $storeId;
        $this->storePassword = $storePassword;
        $this->apiUrl       = $isLive ? self::LIVE_API : self::SANDBOX_API;
        $this->validatorUrl = $isLive ? self::LIVE_VALIDATOR : self::SANDBOX_VALIDATOR;
    }

    /**
     * Initiate a payment session with SSLCommerz.
     *
     * @param array $data {
     *     @var float|string $amount          Required. Payment amount.
     *     @var string       $currency        Currency code (default: 'BDT').
     *     @var string       $tran_id         Required. Unique transaction ID.
     *     @var string       $product_name    Required. Product name.
     *     @var string       $product_category Product category.
     *     @var string       $product_profile Product profile (default: 'general').
     *     @var string       $cus_name        Required. Customer name.
     *     @var string       $cus_email       Required. Customer email.
     *     @var string       $cus_phone       Required. Customer phone.
     *     @var string       $cus_add1        Customer address.
     *     @var string       $cus_city        Customer city.
     *     @var string       $cus_country     Customer country (default: 'Bangladesh').
     *     @var string       $success_url     Required. Success redirect URL.
     *     @var string       $fail_url        Required. Failure redirect URL.
     *     @var string       $cancel_url      Required. Cancel redirect URL.
     *     @var string       $ipn_url         IPN notification URL.
     *     @var string       $shipping_method  Shipping method (default: 'NO').
     *     @var string       $multi_card_name  Accepted card types.
     *     @var string       $value_a..$value_d  Optional merchant data fields.
     * }
     * @return array{
     *   status: string,
     *   GatewayPageURL?: string,
     *   failedreason?: string,
     *   sessionkey?: string,
     *   ...
     * }
     * @throws \RuntimeException
     */
    public function initiate(array $data): array
    {
        $required = ['amount', 'tran_id', 'product_name', 'cus_name', 'cus_email', 'cus_phone'];
        foreach ($required as $field) {
            if (!isset($data[$field]) || $data[$field] === '') {
                throw new \InvalidArgumentException("Missing required field: {$field}");
            }
        }
        if (!isset($data['success_url'], $data['fail_url'], $data['cancel_url'])) {
            throw new \InvalidArgumentException('success_url, fail_url, and cancel_url are required.');
        }

        $payload = [
            'store_id'        => $this->storeId,
            'store_passwd'    => $this->storePassword,
            'total_amount'    => (string) $data['amount'],
            'currency'        => $data['currency'] ?? 'BDT',
            'tran_id'         => $data['tran_id'],
            'product_name'    => $data['product_name'],
            'product_category' => $data['product_category'] ?? '',
            'product_profile'  => $data['product_profile'] ?? 'general',
            'cus_name'        => $data['cus_name'],
            'cus_email'       => $data['cus_email'],
            'cus_phone'       => $data['cus_phone'],
            'cus_add1'        => $data['cus_add1'] ?? '',
            'cus_city'        => $data['cus_city'] ?? '',
            'cus_country'     => $data['cus_country'] ?? 'Bangladesh',
            'success_url'     => $data['success_url'],
            'fail_url'        => $data['fail_url'],
            'cancel_url'      => $data['cancel_url'],
            'ipn_url'         => $data['ipn_url'] ?? '',
            'shipping_method' => $data['shipping_method'] ?? 'NO',
            'multi_card_name' => $data['multi_card_name'] ?? '',
            'value_a'         => $data['value_a'] ?? '',
            'value_b'         => $data['value_b'] ?? '',
            'value_c'         => $data['value_c'] ?? '',
            'value_d'         => $data['value_d'] ?? '',
        ];

        return $this->post($this->apiUrl, $payload);
    }

    /**
     * Validate a completed transaction using its val_id.
     *
     * @param string $valId The val_id returned from SSLCommerz after payment.
     * @return array Transaction validation details.
     * @throws \RuntimeException
     */
    public function validate(string $valId): array
    {
        if ($valId === '') {
            throw new \InvalidArgumentException('val_id is required.');
        }

        $params = http_build_query([
            'val_id'       => $valId,
            'store_id'     => $this->storeId,
            'store_passwd' => $this->storePassword,
            'format'       => 'json',
        ]);

        $url = $this->validatorUrl . '?' . $params;

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($response === false || $response === '') {
            throw new \RuntimeException("Validation request failed: {$error}");
        }

        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException("Invalid validation response: " . json_last_error_msg());
        }

        return $data;
    }

    /**
     * Verify IPN (Instant Payment Notification) data from SSLCommerz.
     *
     * Call this in your IPN handler with $_POST data. The method
     * validates the hash to confirm the notification is genuine.
     *
     * @param array $postData POST data from SSLCommerz IPN.
     * @return array{
     *   verified: bool,
     *   data: array,
     *   error?: string
     * }
     */
    public function verifyIpn(array $postData): array
    {
        if (empty($postData)) {
            return ['verified' => false, 'data' => [], 'error' => 'Empty IPN data'];
        }

        // Validate the hash if provided
        if (isset($postData['verify_sign']) && isset($postData['verify_key'])) {
            $keys = explode(',', $postData['verify_key']);
            $expected = '';
            foreach ($keys as $key) {
                $expected .= (isset($postData[$key]) ? $postData[$key] : '') . '~';
            }
            $expected .= $this->storePassword;
            $expectedHash = strtoupper(hash('md5', $expected));

            if ($expectedHash !== $postData['verify_sign']) {
                return ['verified' => false, 'data' => $postData, 'error' => 'Hash mismatch'];
            }
        }

        // Verify transaction status
        if (isset($postData['status']) && $postData['status'] !== 'VALID') {
            return ['verified' => false, 'data' => $postData, 'error' => "Status: {$postData['status']}"];
        }

        return ['verified' => true, 'data' => $postData];
    }

    /**
     * Generate a unique transaction ID.
     *
     * @param string $prefix Prefix for the transaction ID (default: 'SSLCZ').
     * @return string Unique transaction ID.
     */
    public function generateTransactionId(string $prefix = 'SSLCZ'): string
    {
        return $prefix . '_' . time() . '_' . bin2hex(random_bytes(4));
    }

    /**
     * Check if the current environment is sandbox.
     */
    public function isSandbox(): bool
    {
        return $this->apiUrl === self::SANDBOX_API;
    }

    // -----------------------------------------------------------------------
    //  Internal
    // -----------------------------------------------------------------------

    private function post(string $url, array $data): array
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($response === false || $response === '') {
            throw new \RuntimeException("API request failed: {$error}");
        }

        $decoded = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException("Invalid API response: " . json_last_error_msg());
        }

        return $decoded;
    }
}
