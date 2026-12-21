<?php

namespace App\Integrations\WHMCS;

class WhmcsUrlBuilder
{
    public function serviceDetails(int $serviceId): ?string
    {
        return $this->clientAreaUrl('productdetails', $serviceId);
    }

    public function serviceCancellation(int $serviceId): ?string
    {
        return $this->clientAreaUrl('cancel', $serviceId);
    }

    public function domainDetails(int $domainId): ?string
    {
        return $this->clientAreaUrl('domaindetails', $domainId);
    }

    public function clientArea(): ?string
    {
        $baseUrl = $this->baseUrl();

        return $baseUrl !== null ? $baseUrl.'/clientarea.php' : null;
    }

    public function productCheckout(
        int $productId,
        string $billingCycle,
        ?string $domainOption = null,
        ?string $sld = null,
        ?string $tld = null,
    ): ?string {
        $baseUrl = $this->baseUrl();
        $cycles = ['free', 'onetime', 'monthly', 'quarterly', 'semiannually', 'annually', 'biennially', 'triennially'];

        if ($baseUrl === null || $productId <= 0 || ! in_array($billingCycle, $cycles, true)) {
            return null;
        }

        $parameters = [
            'a' => 'add',
            'pid' => $productId,
            'billingcycle' => $billingCycle,
        ];

        if ($domainOption !== null) {
            if (! in_array($domainOption, ['register', 'transfer', 'owndomain'], true)
                || ! is_string($sld)
                || ! preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i', $sld)
                || ! is_string($tld)
                || ! preg_match('/^\.[a-z0-9-]+(?:\.[a-z0-9-]+)*$/i', $tld)) {
                return null;
            }

            $parameters['domainoption'] = $domainOption;
            $parameters['sld'] = $sld;
            $parameters['tld'] = $tld;
        }

        return $baseUrl.'/cart.php?'.http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    private function clientAreaUrl(string $action, int $id): ?string
    {
        $baseUrl = $this->baseUrl();

        if ($baseUrl === null || $id <= 0) {
            return null;
        }

        return $baseUrl.'/clientarea.php?action='.$action.'&id='.$id;
    }

    public function baseUrl(): ?string
    {
        $url = trim((string) config('whmcs.url'));

        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);

        if (
            ! is_array($parts)
            || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = rtrim((string) ($parts['path'] ?? ''), '/');

        return strtolower((string) $parts['scheme']).'://'.$parts['host'].$port.$path;
    }
}
