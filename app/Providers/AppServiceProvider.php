<?php

namespace App\Providers;

use App\Integrations\WHMCS\CustomerProvisioner;
use App\Integrations\WHMCS\Payments\HttpPaymentAdapter;
use App\Integrations\WHMCS\Payments\PaymentAdapterContract;
use App\Integrations\WHMCS\WhmcsApi;
use App\Integrations\WHMCS\WhmcsApiContract;
use App\Integrations\WHMCS\WhmcsCustomerProvisioner;
use App\Models\User;
use App\Services\Notifications\NotificationCenter;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cache\RateLimiting\Limit;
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

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CustomerProvisioner::class, WhmcsCustomerProvisioner::class);
        $this->app->bind(WhmcsApiContract::class, WhmcsApi::class);
        $this->app->bind(PaymentAdapterContract::class, HttpPaymentAdapter::class);
    }

    public function boot(): void
    {
        $production = $this->app->isProduction();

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

        RateLimiter::for('portal-invitation', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        RateLimiter::for('portal-invitation-code', function (Request $request) {
            return Limit::perMinute(3)->by(hash('sha256', (string) $request->route('token')).'|'.$request->ip());
        });

        RateLimiter::for('portal-invitation-complete', function (Request $request) {
            return Limit::perMinute(10)->by(hash('sha256', (string) $request->route('token')).'|'.$request->ip());
        });

        RateLimiter::for('two-factor', function (Request $request) {
            $identifier = $request->session()->get('auth.two_factor_user_id', $request->ip());

            return Limit::perMinute(5)->by($identifier.'|'.$request->ip());
        });

        RateLimiter::for('google', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        RateLimiter::for('domain-availability', function (Request $request) {
            $userId = $request->user()?->getAuthIdentifier() ?? 'guest';

            return Limit::perMinute(20)->by($userId.'|'.$request->ip());
        });

        RateLimiter::for('payment-initiation', function (Request $request) {
            $actor = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(30)->by($actor.'|'.$request->route('invoice'));
        });

        RateLimiter::for('whmcs-hook', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
    }
}
