<?php

namespace Oathost\WhmcsPaymentAdapter\Registry;

use Oathost\WhmcsPaymentAdapter\Contracts\GatewayAdapter;
use Oathost\WhmcsPaymentAdapter\UrlPolicy;
use RuntimeException;

final class GatewayAdapterRegistry
{
    /** @var array<string, GatewayAdapter|null> */
    private array $resolved = [];

    public function __construct(
        private string $adapterDirectory,
    ) {}

    public function find(string $gateway): ?GatewayAdapter
    {
        if (! UrlPolicy::isGatewaySlug($gateway)) {
            return null;
        }

        if (array_key_exists($gateway, $this->resolved)) {
            return $this->resolved[$gateway];
        }

        $file = rtrim($this->adapterDirectory, '/\\').DIRECTORY_SEPARATOR.$gateway.'.php';

        if (! is_file($file)) {
            return $this->resolved[$gateway] = null;
        }

        $adapter = (static fn (string $path): mixed => require $path)($file);

        if (! $adapter instanceof GatewayAdapter) {
            throw new RuntimeException(sprintf('Payment adapter %s must return an instance of %s.', $gateway, GatewayAdapter::class));
        }

        return $this->resolved[$gateway] = $adapter;
    }
}
