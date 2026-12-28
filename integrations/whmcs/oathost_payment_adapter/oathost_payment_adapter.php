<?php

use Oathost\WhmcsPaymentAdapter\Config;

if (! defined('WHMCS')) {
    exit('This file cannot be accessed directly.');
}

require_once __DIR__.'/bootstrap.php';

function oathost_payment_adapter_config(): array
{
    return [
        'name' => 'Oathost Payment Adapter',
        'description' => 'Server-to-server payment initiation and provider callback bridge for the Oathost customer portal.',
        'author' => 'Oathost',
        'version' => '1.0.0',
        'fields' => [],
    ];
}

function oathost_payment_adapter_activate(): array
{
    return [
        'status' => 'success',
        'description' => 'Oathost Payment Adapter activated. Configure the adapter constants and install gateway adapter files before accepting payments.',
    ];
}

function oathost_payment_adapter_deactivate(): array
{
    return [
        'status' => 'success',
        'description' => 'Oathost Payment Adapter deactivated.',
    ];
}

function oathost_payment_adapter_upgrade(array $vars): void {}

function oathost_payment_adapter_output(array $vars): void
{
    $secretStatus = Config::secretConfigured() ? 'Configured' : 'Not configured';
    $callbackBase = Config::callbackBaseUrl();
    $callbackStatus = $callbackBase !== '' ? 'Configured' : 'Not configured';

    echo '<div class="alert alert-info">';
    echo '<p><strong>Oathost Payment Adapter</strong></p>';
    echo '<p>Adapter signing secret: '.htmlspecialchars($secretStatus, ENT_QUOTES, 'UTF-8').'</p>';
    echo '<p>Callback base URL: '.htmlspecialchars($callbackStatus, ENT_QUOTES, 'UTF-8').'</p>';
    echo '<p>Gateway adapter files are loaded from <code>modules/addons/oathost_payment_adapter/adapters/</code>.</p>';
    echo '<p>Configure constants in WHMCS configuration.php. Do not add provider credentials to adapter source files.</p>';
    echo '</div>';
}
