<?php
/**
 * OxPay Payment Processor Script for CS-Cart / Multi-Vendor 4.x.
 * Handles checkout invoice creation, customer return/cancel, and HMAC-SHA256 webhooks.
 *
 * @copyright Copyright (c) 2026 OxWallet / OxLabs (https://oxwallet.app/oxpay)
 * @license   MIT
 */

use Tygh\Registry;

if (!defined('BOOTSTRAP')) {
    die('Access denied');
}

if (defined('PAYMENT_NOTIFICATION')) {
    if ($mode === 'webhook') {
        header('Content-Type: application/json');

        $raw_body = (string) file_get_contents('php://input');
        $header_event = fn_oxpay_get_header('X-OxPay-Event');
        $timestamp = fn_oxpay_get_header('X-OxPay-Timestamp');
        $signature = fn_oxpay_get_header('X-OxPay-Signature');

        $data = json_decode($raw_body, true);
        if (!is_array($data)) {
            http_response_code(400);
            echo json_encode(array('ok' => false, 'error' => 'Invalid JSON payload'));
            exit;
        }

        $default_params = fn_oxpay_get_default_processor_params();
        $default_secret = isset($default_params['webhook_secret']) ? trim((string) $default_params['webhook_secret']) : '';

        $event = isset($data['event']) ? (string) $data['event'] : $header_event;
        if ($event === 'webhook.test') {
            if (!fn_oxpay_verify_hmac($raw_body, $timestamp, $signature, $default_secret)) {
                http_response_code(401);
                echo json_encode(array('ok' => false, 'error' => 'Invalid HMAC signature'));
                exit;
            }
            http_response_code(200);
            echo json_encode(array(
                'ok' => true,
                'message' => 'OxPay CS-Cart webhook verified',
            ));
            exit;
        }

        $invoice = isset($data['invoice']) && is_array($data['invoice']) ? $data['invoice'] : array();
        $order_id = (int) (isset($invoice['externalOrderId']) ? $invoice['externalOrderId'] : (isset($invoice['orderId']) ? $invoice['orderId'] : 0));
        if ($order_id <= 0) {
            http_response_code(400);
            echo json_encode(array('ok' => false, 'error' => 'Missing orderId in webhook payload'));
            exit;
        }

        $order_info = fn_get_order_info($order_id);
        if (empty($order_info)) {
            http_response_code(404);
            echo json_encode(array('ok' => false, 'error' => 'Order not found'));
            exit;
        }

        $processor_data = fn_get_payment_method_data($order_info['payment_id']);
        $webhook_secret = isset($processor_data['processor_params']['webhook_secret'])
            ? trim((string) $processor_data['processor_params']['webhook_secret'])
            : $default_secret;

        if (!fn_oxpay_verify_hmac($raw_body, $timestamp, $signature, $webhook_secret)) {
            http_response_code(401);
            echo json_encode(array('ok' => false, 'error' => 'Invalid HMAC signature'));
            exit;
        }

        $status = strtoupper((string) (isset($invoice['status']) ? $invoice['status'] : ''));
        $invoice_code = (string) (isset($invoice['invoiceCode']) ? $invoice['invoiceCode'] : '');
        $tx_hash = (string) (isset($invoice['txHash']) ? $invoice['txHash'] : '');
        $received_crypto = (string) (isset($invoice['receivedCrypto']) ? $invoice['receivedCrypto'] : '');
        $symbol = (string) (isset($invoice['symbol']) ? $invoice['symbol'] : '');

        $current_status = isset($order_info['status']) ? (string) $order_info['status'] : '';

        if ($status === 'PAID' || $status === 'OVERPAID') {
            if (!in_array($current_status, array('P', 'C'), true)) {
                $pp_response = array(
                    'order_status' => 'P',
                    'transaction_id' => $tx_hash !== '' ? $tx_hash : $invoice_code,
                    'oxpay_invoice_code' => $invoice_code,
                    'oxpay_tx_hash' => $tx_hash,
                    'reason_text' => sprintf(
                        'OxPay confirmed %s %s (%s). Invoice: %s. TxHash: %s',
                        $received_crypto !== '' ? $received_crypto : 'full',
                        $symbol,
                        $status,
                        $invoice_code,
                        $tx_hash !== '' ? $tx_hash : 'N/A'
                    ),
                );
                fn_finish_payment($order_id, $pp_response);
            }
        } elseif ($status === 'PARTIALLY_PAID') {
            if (!in_array($current_status, array('P', 'C'), true)) {
                $pp_response = array(
                    'order_status' => 'O',
                    'transaction_id' => $tx_hash !== '' ? $tx_hash : $invoice_code,
                    'oxpay_invoice_code' => $invoice_code,
                    'oxpay_tx_hash' => $tx_hash,
                    'reason_text' => sprintf(
                        'OxPay partial payment received (%s %s). Invoice: %s. TxHash: %s. Order held for review.',
                        $received_crypto,
                        $symbol,
                        $invoice_code,
                        $tx_hash !== '' ? $tx_hash : 'N/A'
                    ),
                );
                fn_update_order_payment_info($order_id, $pp_response);
                fn_change_order_status($order_id, 'O');
            }
        } elseif ($status === 'EXPIRED' || $status === 'FAILED') {
            if (in_array($current_status, array('N', 'O'), true)) {
                $pp_response = array(
                    'order_status' => 'I',
                    'oxpay_invoice_code' => $invoice_code,
                    'reason_text' => sprintf('OxPay crypto invoice %s (%s). Order cancelled.', $invoice_code, $status),
                );
                fn_finish_payment($order_id, $pp_response);
            }
        }

        http_response_code(200);
        echo json_encode(array(
            'ok' => true,
            'orderId' => (string) $order_id,
            'status' => $status,
        ));
        exit;
    }

    $order_id = !empty($_REQUEST['order_id']) ? (int) $_REQUEST['order_id'] : 0;

    if ($mode === 'cancel') {
        if ($order_id > 0 && fn_check_payment_script('oxpay.php', $order_id)) {
            $pp_response = array(
                'order_status' => 'I',
                'reason_text' => __('text_transaction_cancelled'),
            );
            fn_finish_payment($order_id, $pp_response);
            fn_order_placement_routines('route', $order_id);
        }
        exit;
    }

    if ($mode === 'return') {
        if ($order_id > 0 && fn_check_payment_script('oxpay.php', $order_id, $processor_data)) {
            $order_info = fn_get_order_info($order_id);
            $invoice_code = !empty($order_info['payment_info']['oxpay_invoice_code'])
                ? (string) $order_info['payment_info']['oxpay_invoice_code']
                : '';

            if ($invoice_code !== '' && !empty($processor_data['processor_params']['api_key'])) {
                $api_url = !empty($processor_data['processor_params']['api_url'])
                    ? (string) $processor_data['processor_params']['api_url']
                    : OXPAY_DEFAULT_API_URL;
                $res = fn_oxpay_get_invoice($api_url, (string) $processor_data['processor_params']['api_key'], $invoice_code);
                if (!empty($res['ok']) && !empty($res['invoice'])) {
                    $inv = $res['invoice'];
                    $status = strtoupper((string) (isset($inv['status']) ? $inv['status'] : ''));
                    $tx_hash = (string) (isset($inv['txHash']) ? $inv['txHash'] : '');
                    if (($status === 'PAID' || $status === 'OVERPAID') && !in_array($order_info['status'], array('P', 'C'), true)) {
                        fn_finish_payment($order_id, array(
                            'order_status' => 'P',
                            'transaction_id' => $tx_hash !== '' ? $tx_hash : $invoice_code,
                            'oxpay_invoice_code' => $invoice_code,
                            'oxpay_tx_hash' => $tx_hash,
                            'reason_text' => 'OxPay crypto payment confirmed on return (' . $status . ').',
                        ));
                    } elseif ($status === 'EXPIRED' || $status === 'FAILED') {
                        fn_finish_payment($order_id, array(
                            'order_status' => 'F',
                            'oxpay_invoice_code' => $invoice_code,
                            'reason_text' => 'OxPay invoice ' . $status . '.',
                        ));
                    }
                }
            }

            fn_order_placement_routines('route', $order_id);
        }
        exit;
    }

    exit;
}

// Checkout initiation flow: create OxPay invoice and redirect customer
$api_url = !empty($processor_data['processor_params']['api_url'])
    ? trim((string) $processor_data['processor_params']['api_url'])
    : OXPAY_DEFAULT_API_URL;
$api_key = !empty($processor_data['processor_params']['api_key'])
    ? trim((string) $processor_data['processor_params']['api_key'])
    : '';
$custody_mode = !empty($processor_data['processor_params']['custody_mode'])
    ? trim((string) $processor_data['processor_params']['custody_mode'])
    : '';

if (!in_array($custody_mode, array('', 'non_custodial', 'custodial'), true)) {
    $custody_mode = '';
}

if ($api_key === '') {
    $pp_response = array(
        'order_status' => 'F',
        'reason_text' => 'OxPay API Key is not configured.',
    );
    return;
}

$currency = !empty($order_info['secondary_currency'])
    ? strtoupper((string) $order_info['secondary_currency'])
    : strtoupper((string) CART_PRIMARY_CURRENCY);
$amount = number_format((float) $order_info['total'], 2, '.', '');
$store_name = (string) Registry::get('settings.Company.company_name');
$customer_name = trim((string) $order_info['b_firstname'] . ' ' . (string) $order_info['b_lastname']);

$return_url = fn_url('payment_notification.return?payment=oxpay&order_id=' . $order_id, AREA, 'current');
$cancel_url = fn_url('payment_notification.cancel?payment=oxpay&order_id=' . $order_id, AREA, 'current');
$webhook_url = fn_url('payment_notification.webhook?payment=oxpay', AREA, 'current');

$payload = array(
    'amount' => $amount,
    'currency' => $currency,
    'orderId' => (string) $order_id,
    'title' => sprintf('%s Order #%d', $store_name !== '' ? $store_name : 'Store', $order_id),
    'custodyMode' => $custody_mode,
    'returnUrl' => $return_url,
    'cancelUrl' => $cancel_url,
    'webhookUrl' => $webhook_url,
    'customer' => array(
        'email' => (string) $order_info['email'],
        'name' => $customer_name,
    ),
    'metadata' => array(
        'platform' => 'cscart',
        'pluginVersion' => OXPAY_CSCART_VERSION,
    ),
);

$response = fn_oxpay_api_request('POST', $api_url, '/v1/pay/invoices', $api_key, $payload);

if (empty($response['ok']) || empty($response['invoice']['checkoutUrl'])) {
    $error_message = !empty($response['error']) ? (string) $response['error'] : 'Could not create OxPay invoice.';
    $pp_response = array(
        'order_status' => 'F',
        'reason_text' => 'OxPay error: ' . $error_message,
    );
    return;
}

$invoice = $response['invoice'];
$invoice_code = isset($invoice['invoiceCode']) ? (string) $invoice['invoiceCode'] : '';
$checkout_url = (string) $invoice['checkoutUrl'];

fn_update_order_payment_info($order_id, array(
    'oxpay_invoice_code' => $invoice_code,
    'oxpay_checkout_url' => $checkout_url,
    'oxpay_status' => isset($invoice['status']) ? (string) $invoice['status'] : 'PENDING',
));

fn_create_payment_form($checkout_url, array(), 'OxPay Crypto Checkout', false, 'get');
exit;
