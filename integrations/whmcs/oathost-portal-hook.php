<?php

/**
 * Copy this file to WHMCS /includes/hooks/oathost_portal.php.
 * Define OATHOST_PORTAL_HOOK_URL and OATHOST_PORTAL_HOOK_SECRET in the WHMCS
 * configuration.php file. Do not put the shared secret in this file.
 * HTTPS is required unless OATHOST_PORTAL_HOOK_ALLOW_HTTP is explicitly set to
 * true for local development.
 */
if (! defined('WHMCS')) {
    exit('This file cannot be accessed directly.');
}

/**
 * Submit a minimal, signed event envelope to the Oathost portal.
 * No names, emails, ticket bodies, invoice amounts, or credentials are sent.
 */
function oathostPortalSendEvent(string $event, ?int $clientId, string $resourceType, string $resourceId, string $idempotencyData = '', ?string $eventReference = null): void
{
    if (! defined('OATHOST_PORTAL_HOOK_URL') || ! defined('OATHOST_PORTAL_HOOK_SECRET')) {
        return;
    }

    $url = (string) OATHOST_PORTAL_HOOK_URL;
    $secret = (string) OATHOST_PORTAL_HOOK_SECRET;
    $parts = parse_url($url);
    $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
    $allowHttp = defined('OATHOST_PORTAL_HOOK_ALLOW_HTTP')
        && OATHOST_PORTAL_HOOK_ALLOW_HTTP === true;

    if (
        $secret === ''
        || ! is_array($parts)
        || ! ($scheme === 'https' || ($scheme === 'http' && $allowHttp))
        || empty($parts['host'])
        || isset($parts['user'])
        || isset($parts['pass'])
        || isset($parts['query'])
        || isset($parts['fragment'])
    ) {
        return;
    }

    if (! function_exists('curl_init')) {
        logActivity('[Oathost Portal Hook] Delivery is not configured for event '.$event.'.');

        return;
    }

    $eventId = hash_hmac(
        'sha256',
        implode("\n", [
            $event,
            (string) ($clientId ?? ''),
            $resourceType,
            $resourceId,
            hash('sha256', $idempotencyData),
            (string) floor(time() / 60),
        ]),
        $secret,
    );
    $body = json_encode([
        'event_id' => $eventId,
        'event' => $event,
        'client_id' => $clientId,
        'resource_type' => $resourceType,
        'resource_id' => $resourceId,
        'event_ref' => $eventReference,
        'occurred_at' => gmdate(DATE_ATOM),
    ], JSON_UNESCAPED_SLASHES);

    if (! is_string($body)) {
        logActivity('[Oathost Portal Hook] Could not encode event '.$event.'.');

        return;
    }

    $timestamp = (string) time();
    $signature = hash_hmac('sha256', $timestamp."\n".$body, $secret);
    $failed = true;
    $status = 0;

    for ($attempt = 0; $attempt < 2; $attempt++) {
        $curl = curl_init($url);

        if ($curl === false) {
            $failed = true;

            break;
        }

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-Oathost-Timestamp: '.$timestamp,
                'X-Oathost-Signature: '.$signature,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $failed = $response === false || $status < 200 || $status >= 300;
        curl_close($curl);

        if (! $failed) {
            break;
        }

        if ($attempt === 0) {
            usleep(250000);
        }
    }

    if ($failed) {
        logActivity('[Oathost Portal Hook] Delivery failed for event '.$event.' (HTTP '.$status.').');
    }
}

function oathostPortalInvoiceClientId(int $invoiceId): ?int
{
    if (! function_exists('localAPI')) {
        return null;
    }

    try {
        $response = localAPI('GetInvoice', ['invoiceid' => $invoiceId]);
    } catch (Throwable $exception) {
        return null;
    }

    $clientId = is_array($response) && ($response['result'] ?? null) === 'success'
        ? ($response['userid'] ?? null)
        : null;

    return is_numeric($clientId) ? (int) $clientId : null;
}

function oathostPortalTicketClientId(int $ticketId): ?int
{
    if (! function_exists('localAPI')) {
        return null;
    }

    try {
        $response = localAPI('GetTicket', ['ticketid' => $ticketId]);
    } catch (Throwable $exception) {
        return null;
    }

    $clientId = is_array($response) && ($response['result'] ?? null) === 'success'
        ? ($response['userid'] ?? null)
        : null;

    return is_numeric($clientId) ? (int) $clientId : null;
}

function oathostPortalOrderClientId(int $orderId): ?int
{
    if (! function_exists('localAPI')) {
        return null;
    }

    try {
        $response = localAPI('GetOrders', ['id' => $orderId, 'limitnum' => 1]);
    } catch (Throwable $exception) {
        return null;
    }

    if (! is_array($response) || ($response['result'] ?? null) !== 'success') {
        return null;
    }

    $orders = $response['orders']['order'] ?? null;

    if (is_array($orders) && array_is_list($orders)) {
        $orders = $orders[0] ?? null;
    }

    $clientId = is_array($orders) ? ($orders['userid'] ?? null) : null;

    return is_numeric($clientId) ? (int) $clientId : null;
}

function oathostPortalDomainClientId(int $domainId): ?int
{
    if (! function_exists('localAPI')) {
        return null;
    }

    try {
        $response = localAPI('GetClientsDomains', ['domainid' => $domainId, 'limitnum' => 1]);
    } catch (Throwable $exception) {
        return null;
    }

    if (! is_array($response) || ($response['result'] ?? null) !== 'success') {
        return null;
    }

    $domains = $response['domains']['domain'] ?? null;

    if (is_array($domains) && array_is_list($domains)) {
        $domains = $domains[0] ?? null;
    }

    $clientId = is_array($domains) ? ($domains['userid'] ?? null) : null;

    return is_numeric($clientId) ? (int) $clientId : null;
}

add_hook('ClientEdit', 1, function (array $vars): void {
    $clientId = (int) ($vars['userid'] ?? 0);

    if ($clientId > 0) {
        oathostPortalSendEvent('client.updated', $clientId, 'client', (string) $clientId, json_encode($vars, JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '');
    }
});

foreach ([
    'AfterModuleCreate' => 'service.created',
    'AfterModuleSuspend' => 'service.suspended',
    'AfterModuleUnsuspend' => 'service.unsuspended',
    'AfterModuleTerminate' => 'service.terminated',
] as $hookName => $eventName) {
    add_hook($hookName, 1, function (array $vars) use ($eventName): void {
        $parameters = is_array($vars['params'] ?? null) ? $vars['params'] : [];
        $clientId = (int) ($parameters['userid'] ?? $parameters['clientid'] ?? 0);
        $serviceId = (int) ($parameters['serviceid'] ?? 0);

        if ($clientId > 0 && $serviceId > 0) {
            oathostPortalSendEvent($eventName, $clientId, 'service', (string) $serviceId, json_encode($parameters, JSON_PARTIAL_OUTPUT_ON_ERROR) ?: $eventName.':'.$serviceId);
        }
    });
}

foreach ([
    'InvoiceCreated' => 'invoice.created',
    'InvoicePaid' => 'invoice.paid',
    'InvoiceUnpaid' => 'invoice.unpaid',
    'InvoiceCancelled' => 'invoice.cancelled',
    'InvoiceRefunded' => 'invoice.refunded',
] as $hookName => $eventName) {
    add_hook($hookName, 1, function (array $vars) use ($eventName): void {
        $invoiceId = (int) ($vars['invoiceid'] ?? 0);
        $clientId = $invoiceId > 0 ? oathostPortalInvoiceClientId($invoiceId) : null;

        if ($clientId !== null && $clientId > 0) {
            oathostPortalSendEvent($eventName, $clientId, 'invoice', (string) $invoiceId, $eventName.':'.$invoiceId);
        }
    });
}

add_hook('AddTransaction', 1, function (array $vars): void {
    $clientId = (int) ($vars['userid'] ?? 0);
    $transactionId = (int) ($vars['id'] ?? 0);

    if ($clientId > 0 && $transactionId > 0) {
        oathostPortalSendEvent('transaction.created', $clientId, 'transaction', (string) $transactionId, 'transaction:'.$transactionId);
    }
});

add_hook('AfterShoppingCartCheckout', 1, function (array $vars): void {
    $orderId = (int) ($vars['OrderID'] ?? 0);
    $clientId = $orderId > 0 ? oathostPortalOrderClientId($orderId) : null;

    if ($clientId !== null && $clientId > 0) {
        oathostPortalSendEvent('order.created', $clientId, 'order', (string) $orderId, 'order.created:'.$orderId);
    }
});

add_hook('OrderPaid', 1, function (array $vars): void {
    $orderId = (int) ($vars['orderId'] ?? 0);
    $clientId = (int) ($vars['userId'] ?? 0);

    if ($clientId <= 0 && $orderId > 0) {
        $clientId = oathostPortalOrderClientId($orderId) ?? 0;
    }

    if ($clientId > 0 && $orderId > 0) {
        oathostPortalSendEvent('order.paid', $clientId, 'order', (string) $orderId, 'order.paid:'.$orderId);
    }
});

add_hook('TicketOpen', 1, function (array $vars): void {
    $ticketId = (int) ($vars['ticketid'] ?? 0);
    $clientId = (int) ($vars['userid'] ?? 0);

    if ($clientId > 0 && $ticketId > 0) {
        oathostPortalSendEvent('ticket.opened', $clientId, 'ticket', (string) $ticketId, 'ticket.opened:'.$ticketId);
    }
});

add_hook('TicketAdminReply', 1, function (array $vars): void {
    $ticketId = (int) ($vars['ticketid'] ?? 0);
    $replyId = (int) ($vars['replyid'] ?? 0);
    $clientId = $ticketId > 0 ? oathostPortalTicketClientId($ticketId) : null;

    if ($clientId !== null && $clientId > 0 && $ticketId > 0) {
        oathostPortalSendEvent('ticket.staff_replied', $clientId, 'ticket', (string) $ticketId, 'ticket.reply:'.$replyId, (string) $replyId);
    }
});

add_hook('TicketUserReply', 1, function (array $vars): void {
    $ticketId = (int) ($vars['ticketid'] ?? 0);
    $replyId = (int) ($vars['replyid'] ?? 0);
    $clientId = (int) ($vars['userid'] ?? 0);

    if ($clientId > 0 && $ticketId > 0) {
        oathostPortalSendEvent('ticket.customer_replied', $clientId, 'ticket', (string) $ticketId, 'ticket.reply:'.$replyId, (string) $replyId);
    }
});

add_hook('DomainTransferCompleted', 1, function (array $vars): void {
    $domainId = (int) ($vars['domainId'] ?? 0);
    $clientId = $domainId > 0 ? oathostPortalDomainClientId($domainId) : null;

    if ($clientId !== null && $clientId > 0) {
        oathostPortalSendEvent('domain.transfer_completed', $clientId, 'domain', (string) $domainId, 'domain.transfer_completed:'.$domainId);
    }
});

add_hook('AfterRegistrarRenewal', 1, function (array $vars): void {
    $parameters = is_array($vars['params'] ?? null) ? $vars['params'] : [];
    $domainId = (int) ($parameters['domainid'] ?? 0);
    $clientId = (int) ($parameters['userid'] ?? $parameters['clientid'] ?? 0);

    if ($clientId > 0 && $domainId > 0) {
        oathostPortalSendEvent('domain.renewed', $clientId, 'domain', (string) $domainId, json_encode($parameters, JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '');
    }
});

add_hook('ProductEdit', 1, function (array $vars): void {
    $productId = (int) ($vars['pid'] ?? 0);

    if ($productId > 0) {
        oathostPortalSendEvent('catalog.product_updated', null, 'product', (string) $productId, 'product.edit:'.$productId.':'.(json_encode($vars, JSON_PARTIAL_OUTPUT_ON_ERROR) ?: ''));
    }
});

foreach (['AnnouncementAdd', 'AnnouncementEdit'] as $hookName) {
    add_hook($hookName, 1, function (array $vars): void {
        $announcementId = (int) ($vars['announcementid'] ?? 0);

        if ($announcementId > 0) {
            oathostPortalSendEvent(
                'catalog.announcement_updated',
                null,
                'announcement',
                (string) $announcementId,
                json_encode($vars, JSON_PARTIAL_OUTPUT_ON_ERROR) ?: 'announcement:'.$announcementId,
            );
        }
    });
}

add_hook('TopLevelDomainPricingUpdate', 1, function (array $vars): void {
    $tld = strtolower(ltrim((string) ($vars['tld'] ?? ''), '.'));

    if (preg_match('/^[a-z0-9-]+(?:\.[a-z0-9-]+)*$/', $tld)) {
        oathostPortalSendEvent('catalog.tld_pricing_updated', null, 'tld', $tld, 'tld.pricing:'.$tld);
    }
});
