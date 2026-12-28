<?php

use Oathost\WhmcsPaymentAdapter\Config;
use Oathost\WhmcsPaymentAdapter\Exception\PaymentException;
use Oathost\WhmcsPaymentAdapter\Registry\GatewayAdapterRegistry;
use Oathost\WhmcsPaymentAdapter\Runtime\WhmcsPaymentEnvironment;
use Oathost\WhmcsPaymentAdapter\Service\PaymentBridge;
use Oathost\WhmcsPaymentAdapter\Signature;

$whmcsRoot = dirname(__DIR__, 3);
$whmcsInit = $whmcsRoot.'/init.php';

if (! is_file($whmcsInit)) {
    http_response_code(404);
    exit;
}

require_once $whmcsInit;

if (! defined('WHMCS')) {
    http_response_code(403);
    exit;
}

require_once $whmcsRoot.'/includes/gatewayfunctions.php';
require_once __DIR__.'/bootstrap.php';

function oathostPaymentAdapterApiRespond(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    echo is_string($body) ? $body : '{"result":"error","message":"Payment adapter request failed."}';
    exit;
}

if (strtoupper(is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : '') !== 'POST') {
    header('Allow: POST');
    oathostPaymentAdapterApiRespond(405, ['result' => 'error', 'message' => 'Method not allowed.']);
}

$contentType = strtolower(is_string($_SERVER['CONTENT_TYPE'] ?? null) ? $_SERVER['CONTENT_TYPE'] : '');

if (! str_contains($contentType, 'application/json')) {
    oathostPaymentAdapterApiRespond(415, ['result' => 'error', 'message' => 'Expected an application/json payload.']);
}

$body = file_get_contents('php://input');
$body = is_string($body) ? $body : '';

if ($body === '' || strlen($body) > 16384) {
    oathostPaymentAdapterApiRespond(413, ['result' => 'error', 'message' => 'Invalid payment request body.']);
}

$secret = Config::secret();

if ($secret === '') {
    $exception = PaymentException::notConfigured();
    oathostPaymentAdapterApiRespond($exception->status, ['result' => 'error', 'message' => $exception->getMessage()]);
}

$timestamp = is_string($_SERVER['HTTP_X_OATHOST_TIMESTAMP'] ?? null) ? $_SERVER['HTTP_X_OATHOST_TIMESTAMP'] : '';
$signature = is_string($_SERVER['HTTP_X_OATHOST_SIGNATURE'] ?? null) ? $_SERVER['HTTP_X_OATHOST_SIGNATURE'] : '';

if (! Signature::verify($timestamp, $body, $signature, $secret, Config::timeTolerance())) {
    oathostPaymentAdapterApiRespond(401, ['result' => 'error', 'message' => 'Payment adapter authentication failed.']);
}

try {
    $payload = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
} catch (Throwable) {
    oathostPaymentAdapterApiRespond(400, ['result' => 'error', 'message' => 'Invalid JSON payload.']);
}

if (! is_array($payload) || array_is_list($payload)) {
    oathostPaymentAdapterApiRespond(400, ['result' => 'error', 'message' => 'Invalid JSON payload.']);
}

$action = $payload['action'] ?? null;

if (! is_string($action) || ! in_array($action, ['initiate', 'status'], true)) {
    oathostPaymentAdapterApiRespond(422, ['result' => 'error', 'message' => 'Unsupported payment adapter action.']);
}

unset($payload['action']);

$bridge = new PaymentBridge(
    new GatewayAdapterRegistry(__DIR__.'/adapters'),
    new WhmcsPaymentEnvironment,
);

try {
    $result = match ($action) {
        'initiate' => $bridge->initiate($payload),
        'status' => $bridge->status($payload),
    };

    oathostPaymentAdapterApiRespond(200, ['result' => 'success', 'data' => $result->toArray()]);
} catch (PaymentException $exception) {
    if (function_exists('logActivity')) {
        logActivity('[Oathost Payment Adapter] API request failed: '.$exception::class);
    }

    oathostPaymentAdapterApiRespond($exception->status, ['result' => 'error', 'message' => $exception->getMessage()]);
} catch (Throwable $exception) {
    if (function_exists('logActivity')) {
        logActivity('[Oathost Payment Adapter] API request failed: '.$exception::class);
    }

    oathostPaymentAdapterApiRespond(500, ['result' => 'error', 'message' => 'Payment adapter request failed.']);
}
