<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\DTOs\HostingService;
use App\Integrations\WHMCS\WhmcsApiException;
use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class HostingServiceController extends Controller
{
    public function __construct(
        private WhmcsDashboardReader $reader,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $allServices = $this->reader->hostingServices($user->whmcs_customer_id, 100);
            $loadError = false;
        } catch (Throwable $exception) {
            Log::warning('Customer hosting services could not be loaded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $allServices = [];
            $loadError = true;
        }

        $categories = collect($allServices)
            ->map(fn (HostingService $service): string => $service->category())
            ->unique()
            ->sort(fn (string $a, string $b): int => strnatcasecmp($a, $b))
            ->values()
            ->all();

        $requestedCategory = $request->query('category');
        $selectedCategory = is_string($requestedCategory) && in_array($requestedCategory, $categories, true)
            ? $requestedCategory
            : null;

        $services = $selectedCategory === null
            ? $allServices
            : array_values(array_filter(
                $allServices,
                fn (HostingService $service): bool => $service->category() === $selectedCategory,
            ));

        return view('hosting.index', compact('services', 'categories', 'selectedCategory', 'loadError'));
    }

    public function show(int $service): View|RedirectResponse|Response
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $hostingService = $this->reader->hostingService($user->whmcs_customer_id, $service);
        } catch (Throwable $exception) {
            $context = [
                'user_id' => $user->getKey(),
                'whmcs_customer_id' => $user->whmcs_customer_id,
                'service_id' => $service,
                'whmcs_action' => 'GetClientsProducts',
                'exception' => $exception::class,
            ];

            if ($exception instanceof WhmcsApiException) {
                $context['whmcs_api_error'] = $this->safeApiError($exception->getMessage());
            }

            Log::warning('Customer hosting service details could not be loaded.', $context);

            return response()->view('hosting.unavailable', status: 503);
        }

        abort_if($hostingService === null, 404);

        return view('hosting.show', [
            'service' => $hostingService,
        ]);
    }

    private function provisionedUser(): User|RedirectResponse
    {
        $user = request()->user();

        if (! $user instanceof User || ! $user->isProvisioned() || $user->whmcs_customer_id === null || $user->whmcs_customer_id <= 0) {
            return redirect()->route('dashboard');
        }

        return $user;
    }

    private function safeApiError(string $message): string
    {
        $message = strip_tags($message);
        $message = preg_replace('/[\r\n\t]+/', ' ', $message) ?? '';
        $message = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[redacted-email]', $message) ?? $message;
        $message = preg_replace('/\b(password|secret|token|identifier)\b\s*[:=]\s*\S+/i', '$1=[redacted]', $message) ?? $message;

        return Str::limit(trim($message), 300);
    }
}
