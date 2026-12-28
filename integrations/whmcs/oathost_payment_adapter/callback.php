<?php

use Oathost\WhmcsPaymentAdapter\DTO\CallbackRequest;
use Oathost\WhmcsPaymentAdapter\DTO\CallbackResponse;
use Oathost\WhmcsPaymentAdapter\Exception\PaymentException;
use Oathost\WhmcsPaymentAdapter\Registry\GatewayAdapterRegistry;
use Oathost\WhmcsPaymentAdapter\Runtime\WhmcsPaymentEnvironment;
use Oathost\WhmcsPaymentAdapter\Service\PaymentBridge;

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

function oathostPaymentAdapterCallbackRespond(int $status, string $body): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $body;
    exit;
}

function oathostPaymentAdapterCallbackSend(CallbackResponse $response): never
{
    http_response_code($response->status);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    foreach ($response->headers as $name => $value) {
        header($name.': '.$value, true);
    }

    echo $response->body;
    exit;
}

$method = strtoupper(is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : '');

if (! in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    oathostPaymentAdapterCallbackRespond(405, 'Method not allowed.');
}

$rawBody = file_get_contents('php://input');
$rawBody = is_string($rawBody) ? $rawBody : '';

try {
    $request = CallbackRequest::fromServer($_SERVER, $_GET, $_POST, $rawBody);

    $bridge = new PaymentBridge(
        new GatewayAdapterRegistry(__DIR__.'/adapters'),
        new WhmcsPaymentEnvironment,
    );

    oathostPaymentAdapterCallbackSend($bridge->handleCallback($request));
} catch (PaymentException $exception) {
    if (function_exists('logActivity')) {
        logActivity('[Oathost Payment Adapter] Callback failed: '.$exception::class);
    }

    oathostPaymentAdapterCallbackRespond($exception->status, $exception->getMessage());
} catch (Throwable $exception) {
    if (function_exists('logActivity')) {
        logActivity('[Oathost Payment Adapter] Callback failed: '.$exception::class);
    }

    oathostPaymentAdapterCallbackRespond(500, 'Payment callback failed.');
}
