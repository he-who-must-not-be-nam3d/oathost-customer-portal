<?php

namespace App\Integrations\DNS;

use Illuminate\Support\Facades\Log;
use Throwable;

class DnsProviderRegistry
{
    public function provider(): ?DnsProvider
    {
        $providerClass = config('dns.provider');

        if (! is_string($providerClass) || ! is_a($providerClass, DnsProvider::class, true)) {
            return null;
        }

        try {
            $provider = app($providerClass);
        } catch (Throwable $exception) {
            Log::warning('Configured DNS provider could not be resolved.', [
                'provider' => $providerClass,
                'exception' => $exception::class,
            ]);

            return null;
        }

        return $provider instanceof DnsProvider ? $provider : null;
    }
}
