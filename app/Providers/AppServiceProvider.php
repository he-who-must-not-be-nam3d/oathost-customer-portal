<?php

namespace App\Providers;

use App\Integrations\WHMCS\CustomerProvisioner;
use App\Integrations\WHMCS\FakeWhmcsApi;
use App\Integrations\WHMCS\WhmcsApi;
use App\Integrations\WHMCS\WhmcsApiContract;
use App\Integrations\WHMCS\WhmcsCustomerProvisioner;
use App\Models\User;
use App\Services\Notifications\NotificationCenter;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CustomerProvisioner::class, WhmcsCustomerProvisioner::class);
        $this->app->bind(WhmcsApiContract::class, function (Application $app): WhmcsApiContract {
            $driver = strtolower(trim((string) config('whmcs.driver', 'live')));

            if ($driver === 'fake') {
                if ($app->isProduction()) {
                    throw new RuntimeException('The fake WHMCS driver cannot be used in production.');
                }

                return $app->make(FakeWhmcsApi::class);
            }

            if ($driver === 'live') {
                return $app->make(WhmcsApi::class);
            }

            throw new InvalidArgumentException(sprintf(
                'Unsupported WHMCS driver [%s]. Use "fake" or "live".',
                $driver,
            ));
        });
    }

    public function boot(): void
    {
        $production = $this->app->isProduction();

        if ($production && strtolower(trim((string) config('whmcs.driver', 'live'))) === 'fake') {
            throw new RuntimeException('The fake WHMCS driver cannot be used in production.');
        }

        // Surface lazy loading and silently discarded attributes during development.
        Model::shouldBeStrict(! $production);
        DB::prohibitDestructiveCommands($production);
        Date::use(CarbonImmutable::class);
        TrustProxies::at(config('app.trusted_proxies'));

        if ($production) {
            config([
                'session.secure' => true,
                'security.content_security_policy_enabled' => true,
            ]);
            URL::forceScheme('https');
        }

        Password::defaults(fn () => $production
            ? Password::min(12)->mixedCase()->numbers()->uncompromised()
            : Password::min(8));

        RedirectIfAuthenticated::redirectUsing(function (Request $request): string {
            $user = $request->user();

            if ($user instanceof User && ! $user->isProvisioned()) {
                return route($user->setupDestinationRouteName());
            }

            return route('dashboard');
        });

        View::composer([
            'components.portal.sidebar',
            'components.portal.topbar',
            'components.portal.mobile-nav',
        ], function (ViewContract $view): void {
            $user = auth()->user();
            $view->with(
                'notificationUnreadCount',
                $user instanceof User ? app(NotificationCenter::class)->unreadCount($user) : 0,
            );
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(
                Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip())
            );
        });

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('password-reset', function (Request $request) {
            return Limit::perMinute(5)->by(
                Str::lower((string) $request->input('email')).'|'.$request->ip()
            );
        });

        RateLimiter::for('two-factor', function (Request $request) {
            $identifier = $request->session()->get('auth.two_factor_user_id', $request->ip());

            return Limit::perMinute(5)->by($identifier.'|'.$request->ip());
        });

        RateLimiter::for('google', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        RateLimiter::for('whmcs-hook', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
    }
}
