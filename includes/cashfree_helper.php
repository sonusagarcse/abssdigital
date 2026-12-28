<?php
/**
 * includes/cashfree_helper.php
 * Shared Cashfree PG v3 (2023-08-01) Order & Verification Helper
 */

if (!function_exists('cashfree_api_base')) {
    function cashfree_api_base($env = 'sandbox') {
        return (strtolower(trim($env)) === 'production')
            ? 'https://api.cashfree.com/pg'
            : 'https://sandbox.cashfree.com/pg';
    }
}

if (!function_exists('cashfree_create_order')) {
    function cashfree_create_order($settings, $order_id, $amount, $customer_id, $customer_name, $customer_phone, $customer_email, $return_url) {
        $app_id = trim($settings['cashfree_app_id'] ?? '');
        $secret = trim($settings['cashfree_secret_key'] ?? '');
        $env = trim($settings['cashfree_env'] ?? 'sandbox');

        if (empty($app_id) || empty($secret)) {
            return ['success' => false, 'error' => 'Cashfree App ID or Secret Key is not configured.'];
        }

        $clean_phone = preg_replace('/[^0-9]/', '', (string)$customer_phone);
        if (strlen($clean_phone) > 10) $clean_phone = substr($clean_phone, -10);
        if (strlen($clean_phone) < 10) $clean_phone = '9999999999';

        // Cashfree Production strictly requires https:// in order_meta.return_url
        if (strtolower($env) === 'production' && stripos($return_url, 'http://') === 0) {
            if (stripos($return_url, 'http://localhost/abss') === 0) {
                $live_origin = defined('APP_URL') ? rtrim(APP_URL, '/') : 'https://abssdigital.lkvmbihar.in';
                $return_url = str_ireplace('http://localhost/abss', $live_origin, $return_url);
            } else {
                $return_url = preg_replace('/^http:\/\//i', 'https://', $return_url);
            }
        }

        $payload = [
            'order_id' => $order_id,
            'order_amount' => round((float)$amount, 2),
            'order_currency' => 'INR',
            'customer_details' => [
                'customer_id' => preg_replace('/[^a-zA-Z0-9_-]/', '_', (string)$customer_id),
                'customer_name' => trim($customer_name) ?: 'ABSS User',
                'customer_email' => filter_var($customer_email, FILTER_VALIDATE_EMAIL) ? $customer_email : 'noreply@abss.in',
                'customer_phone' => $clean_phone
            ],
            'order_meta' => [
                'return_url' => $return_url
            ]
        ];

        $ch = curl_init(cashfree_api_base($env) . '/orders');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-api-version: 2023-08-01',
                'x-client-id: ' . $app_id,
                'x-client-secret: ' . $secret
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 20
        ]);

        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err = curl_error($ch);
        curl_close($ch);

        if ($resp === false) {
            return ['success' => false, 'error' => 'Cashfree connection error: ' . $curl_err];
        }

        $data = json_decode($resp, true);
        if ($code >= 400 || empty($data['payment_session_id'])) {
            return ['success' => false, 'error' => $data['message'] ?? 'Failed to create Cashfree order.'];
        }

        return [
            'success' => true,
            'order_id' => $data['order_id'],
            'payment_session_id' => $data['payment_session_id'],
            'mode' => (strtolower($env) === 'production') ? 'production' : 'sandbox'
        ];
    }
}

if (!function_exists('cashfree_fetch_order')) {
    function cashfree_fetch_order($settings, $order_id) {
        $app_id = trim($settings['cashfree_app_id'] ?? '');
        $secret = trim($settings['cashfree_secret_key'] ?? '');
        $env = trim($settings['cashfree_env'] ?? 'sandbox');

        $ch = curl_init(cashfree_api_base($env) . '/orders/' . urlencode($order_id));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'x-api-version: 2023-08-01',
                'x-client-id: ' . $app_id,
                'x-client-secret: ' . $secret
            ],
            CURLOPT_TIMEOUT => 20
        ]);

        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($resp === false || $code >= 400) {
            return null;
        }
        return json_decode($resp, true);
    }
}
