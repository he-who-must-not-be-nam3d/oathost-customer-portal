<?php

namespace App\Integrations\WHMCS;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhmcsProductGroupReader
{
    /**
     * @return array<int, string>
     */
    public function names(): array
    {
        $baseUrl = rtrim((string) config('whmcs.url'), '/');

        if ($baseUrl === '') {
            return [];
        }

        $url = $baseUrl.'/api/v2/store/products/groups';
        $timeout = max(1, (int) config('whmcs.timeout', 15));
        $connectTimeout = min($timeout, max(1, (int) config('whmcs.connect_timeout', 5)));
        $names = [];
        $page = 1;

        try {
            do {
                $response = Http::acceptJson()
                    ->connectTimeout($connectTimeout)
                    ->timeout($timeout)
                    ->get($url, [
                        'page' => $page,
                        'page_size' => 100,
                    ]);

                if (! $response->successful()) {
                    Log::notice('WHMCS product groups could not be loaded.', [
                        'status' => $response->status(),
                    ]);

                    break;
                }

                $groups = $response->json('data');

                if (! is_array($groups)) {
                    break;
                }

                foreach ($groups as $group) {
                    if (! is_array($group)) {
                        continue;
                    }

                    $id = (int) ($group['id'] ?? 0);
                    $name = trim((string) ($group['name'] ?? ''));

                    if ($id > 0 && $name !== '') {
                        $names[$id] = $name;
                    }
                }

                $totalPages = $response->json('meta.total_pages');
                $totalPages = is_numeric($totalPages) ? max(1, (int) $totalPages) : 1;
                $page++;
            } while ($page <= $totalPages && $page <= 50);
        } catch (Throwable $exception) {
            Log::notice('WHMCS product groups could not be loaded.', [
                'exception' => $exception::class,
            ]);
        }

        return $names;
    }
}
