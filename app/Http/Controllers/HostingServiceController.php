<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\WhmcsDashboardReader;
use App\Integrations\WHMCS\WhmcsUrlBuilder;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class HostingServiceController extends Controller
{
    public function __construct(
        private WhmcsDashboardReader $reader,
        private WhmcsUrlBuilder $urls,
    ) {}

    public function index(): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $services = $this->reader->hostingServices($user->whmcs_customer_id, 100);
            $loadError = false;
        } catch (Throwable $exception) {
            Log::warning('Customer hosting services could not be loaded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $services = [];
            $loadError = true;
        }

        return view('hosting.index', compact('services', 'loadError'));
    }

    public function show(int $service): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $hostingService = $this->reader->hostingService($user->whmcs_customer_id, $service);
        } catch (Throwable $exception) {
            Log::warning('Customer hosting service details could not be loaded.', [
                'user_id' => $user->getKey(),
                'service_id' => $service,
                'exception' => $exception::class,
            ]);

            return response()->view('hosting.unavailable', status: 503);
        }

        abort_if($hostingService === null, 404);

        return view('hosting.show', [
            'service' => $hostingService,
            'detailsUrl' => $this->urls->serviceDetails($hostingService->id),
            'cancellationUrl' => $this->urls->serviceCancellation($hostingService->id),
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
}
