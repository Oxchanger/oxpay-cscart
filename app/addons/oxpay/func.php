<?php
/**
 * OxPay Crypto Payment Gateway Add-on Functions for CS-Cart / Multi-Vendor 4.x.
 *
 * @copyright Copyright (c) 2026 OxWallet / OxLabs (https://oxwallet.app/oxpay)
 * @license   MIT
 */

if (!defined('BOOTSTRAP')) {
    die('Access denied');
}

define('OXPAY_CSCART_VERSION', '1.0.0');
define('OXPAY_DEFAULT_API_URL', 'https://oxwallet.app');

/**
 * Install the OxPay payment processor into cscart_payment_processors.
 *
 * @return void
 */
function fn_oxpay_install()
{
    $processor_id = db_get_field(
        'SELECT processor_id FROM ?:payment_processors WHERE processor_script = ?s',
        'oxpay.php'
    );

    $processor_data = array(
        'processor' => 'OxPay Crypto Payment Gateway (OxWallet)',
        'processor_script' => 'oxpay.php',
        'processor_template' => 'views/orders/components/payments/cc_outside.tpl',
        'admin_template' => 'oxpay.tpl',
        'callback' => 'Y',
        'type' => 'P',
        'addon' => 'oxpay',
    );

    if (empty($processor_id)) {
        db_query('INSERT INTO ?:payment_processors ?e', $processor_data);
    } else {
        db_query(
            'UPDATE ?:payment_processors SET ?u WHERE processor_id = ?i',
            $processor_data,
            $processor_id
        );
    }
}

/**
 * Remove the OxPay payment processor on add-on uninstall.
 *
 * @return void
 */
function fn_oxpay_uninstall()
{
    $processor_id = db_get_field(
        'SELECT processor_id FROM ?:payment_processors WHERE processor_script = ?s',
        'oxpay.php'
    );

    if (!empty($processor_id)) {
        db_query(
            'UPDATE ?:payments SET processor_id = 0, processor_params = ?s, status = ?s WHERE processor_id = ?i',
            '',
            'D',
            $processor_id
        );
        db_query('DELETE FROM ?:payment_processors WHERE processor_id = ?i', $processor_id);
    }
}

/**
 * Fetch the first active OxPay payment processor configuration (used for webhook.test before order lookup).
 *
 * @return array<string, mixed>
 */
function fn_oxpay_get_default_processor_params()
{
    $serialized = db_get_field(
        'SELECT p.processor_params FROM ?:payments AS p '
        . 'INNER JOIN ?:payment_processors AS pp ON pp.processor_id = p.processor_id '
        . 'WHERE pp.processor_script = ?s AND p.status = ?s ORDER BY p.payment_id ASC LIMIT 1',
        'oxpay.php',
        'A'
    );

    if (empty($serialized)) {
        $serialized = db_get_field(
            'SELECT p.processor_params FROM ?:payments AS p '
            . 'INNER JOIN ?:payment_processors AS pp ON pp.processor_id = p.processor_id '
            . 'WHERE pp.processor_script = ?s ORDER BY p.payment_id ASC LIMIT 1',
            'oxpay.php'
        );
    }

    if (empty($serialized)) {
        return array();
    }

    $params = @unserialize($serialized);
    return is_array($params) ? $params : array();
}

/**
 * Perform an HTTP JSON request to the OxPay REST API.
 *
 * @param string $method
 * @param string $api_url
 * @param string $path
 * @param string $api_key
 * @param array<string, mixed>|null $payload
 * @return array<string, mixed>
 */
function fn_oxpay_api_request($method, $api_url, $path, $api_key, $payload = null)
{
    $base_url = rtrim(trim((string) $api_url) !== '' ? trim((string) $api_url) : OXPAY_DEFAULT_API_URL, '/');
    $url = $base_url . $path;

    $ch = curl_init($url);
    if ($ch === false) {
        return array('ok' => false, 'error' => 'Unable to initialize cURL session.');
    }

    $headers = array(
        'Accept: application/json',
        'X-OxPay-Key: ' . trim((string) $api_key),
    );

    $options = array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
    );

    if ($payload !== null) {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            curl_close($ch);
            return array('ok' => false, 'error' => 'Failed to encode JSON payload.');
        }
        $headers[] = 'Content-Type: application/json';
        $options[CURLOPT_POSTFIELDS] = $json;
    }

    $options[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $options);

    $raw = curl_exec($ch);
    $curl_error = curl_error($ch);
    $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        return array('ok' => false, 'error' => 'OxPay connection error: ' . $curl_error);
    }

    $decoded = json_decode((string) $raw, true);
    if (!is_array($decoded)) {
        return array('ok' => false, 'error' => 'OxPay returned invalid JSON (HTTP ' . $http_code . ').');
    }

    if ($http_code < 200 || $http_code >= 300) {
        $msg = !empty($decoded['error']) ? (string) $decoded['error'] : 'OxPay API HTTP error ' . $http_code;
        return array('ok' => false, 'error' => $msg);
    }

    return $decoded;
}

/**
 * Retrieve an OxPay invoice by code via GET {api_url}/v1/pay/invoices/{invoiceCode}.
 *
 * @param string $api_url
 * @param string $api_key
 * @param string $invoice_code
 * @return array<string, mixed>
 */
function fn_oxpay_get_invoice($api_url, $api_key, $invoice_code)
{
    return fn_oxpay_api_request(
        'GET',
        $api_url,
        '/v1/pay/invoices/' . rawurlencode((string) $invoice_code),
        $api_key
    );
}

/**
 * Verify OxPay HMAC-SHA256 webhook signature using constant-time hash_equals.
 *
 * @param string $raw_body
 * @param string $timestamp
 * @param string $signature
 * @param string $webhook_secret
 * @return bool
 */
function fn_oxpay_verify_hmac($raw_body, $timestamp, $signature, $webhook_secret)
{
    $secret = trim((string) $webhook_secret);
    if ($secret === '') {
        return false;
    }
    if ($timestamp === '' || $signature === '') {
        return false;
    }

    $expected = hash_hmac('sha256', $timestamp . '.' . $raw_body, $secret);
    return hash_equals($expected, $signature);
}

/**
 * Retrieve an HTTP request header case-insensitively across Apache/Nginx/FPM.
 *
 * @param string $name
 * @return string
 */
function fn_oxpay_get_header($name)
{
    $server_key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
    if (isset($_SERVER[$server_key])) {
        return trim((string) $_SERVER[$server_key]);
    }

    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            $lower = strtolower($name);
            foreach ($headers as $k => $v) {
                if (strtolower((string) $k) === $lower) {
                    return trim((string) $v);
                }
            }
        }
    }

    return '';
}
