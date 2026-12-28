<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountDetailsController;
use App\Http\Controllers\AccountSettingsController;
use App\Http\Controllers\AccountSetupController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DomainController;
use App\Http\Controllers\HostingServiceController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoicePaymentController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderDomainController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentInitiationController;
use App\Http\Controllers\PaymentReturnController;
use App\Http\Controllers\PaymentStatusController;
use App\Http\Controllers\ProvisioningRetryController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\StoreController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\WhmcsPortalInvitationController;
use App\Http\Middleware\EnsureAccountSetup;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login')->name('home');
Route::view('/test-livewire', 'framework-check')->name('system.livewire-check');

Route::middleware('guest')->group(function () {
    Route::get('/portal/invitations/{token}', [WhmcsPortalInvitationController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('throttle:portal-invitation')
        ->name('portal.invitation.show');
    Route::post('/portal/invitations/{token}/code', [WhmcsPortalInvitationController::class, 'sendCode'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('throttle:portal-invitation-code')
        ->name('portal.invitation.send-code');
    Route::post('/portal/invitations/{token}/complete', [WhmcsPortalInvitationController::class, 'complete'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('throttle:portal-invitation-complete')
        ->name('portal.invitation.complete');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:register')
        ->name('register.store');

    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.store');

    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->middleware('throttle:google')
        ->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->middleware('throttle:google')
        ->name('auth.google.callback');

    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'create'])
        ->name('two-factor.challenge');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])
        ->middleware('throttle:two-factor')
        ->name('two-factor.challenge.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', EmailVerificationPromptController::class)->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});

Route::get('/settings/email/verify/{user}/{hash}', [AccountSettingsController::class, 'verifyEmailChange'])
    ->middleware(['signed', 'throttle:6,1'])
    ->whereNumber('user')
    ->name('account.email.verify');

Route::get('/order/domain', [OrderDomainController::class, 'show'])
    ->middleware('throttle:10,1')
    ->name('domain-order.show');
Route::post('/order/domain/check', [OrderDomainController::class, 'check'])
    ->middleware('throttle:10,1')
    ->name('domain-order.check');
Route::post('/order/domain/add', [OrderDomainController::class, 'addToCart'])
    ->middleware('throttle:10,1')
    ->name('domain-order.add');

Route::get('/store/domain-availability', [OrderDomainController::class, 'checkAvailability'])
    ->middleware('throttle:domain-availability')
    ->name('store.domain-availability');

Route::get('/store', [StoreController::class, 'index'])->middleware('throttle:60,1')->name('store.index');
Route::get('/store/{product}', [StoreController::class, 'show'])->middleware('throttle:60,1')
    ->whereNumber('product')
    ->name('store.show');

Route::get('/cart', [CartController::class, 'index'])->middleware('throttle:60,1')->name('cart.index');
Route::post('/cart/{product}', [CartController::class, 'store'])
    ->middleware('throttle:20,1')
    ->whereNumber('product')
    ->name('cart.store');
Route::put('/cart/nameservers', [CartController::class, 'updateNameservers'])
    ->middleware('throttle:10,1')
    ->name('cart.nameservers.update');
Route::delete('/cart/{line}', [CartController::class, 'destroy'])
    ->middleware('throttle:20,1')
    ->where('line', '[A-Za-z0-9-]+')
    ->name('cart.destroy');
Route::get('/checkout', [CheckoutController::class, 'show'])->middleware('throttle:30,1')->name('checkout.show');
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:6,1')->name('checkout.store');

Route::middleware(['auth', 'verified', EnsureAccountSetup::class])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/services', [HostingServiceController::class, 'index'])->name('hosting.index');
    Route::get('/services/{service}', [HostingServiceController::class, 'show'])
        ->whereNumber('service')
        ->name('hosting.show');

    Route::get('/domains', [DomainController::class, 'index'])->name('domains.index');
    Route::get('/domains/transfer-in', [DomainController::class, 'transferIn'])
        ->name('domains.transfer-in');
    Route::get('/domains/{domain}/transfer-out', [DomainController::class, 'transferOut'])
        ->whereNumber('domain')
        ->name('domains.transfer-out');
    Route::get('/domains/{domain}/dns', [DomainController::class, 'dns'])
        ->whereNumber('domain')
        ->name('domains.dns');
    Route::post('/domains/{domain}/nameservers', [DomainController::class, 'updateNameservers'])
        ->whereNumber('domain')
        ->middleware('throttle:10,1')
        ->name('domains.nameservers.update');
    Route::post('/domains/{domain}/renewal', [DomainController::class, 'updateRenewal'])
        ->whereNumber('domain')
        ->middleware('throttle:10,1')
        ->name('domains.renewal.update');
    Route::get('/domains/{domain}', [DomainController::class, 'show'])
        ->whereNumber('domain')
        ->name('domains.show');

    Route::get('/invoices', [InvoiceController::class, 'index'])->middleware('throttle:15,1')->name('billing.invoices.index');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])
        ->middleware('throttle:30,1')
        ->whereNumber('invoice')
        ->name('billing.invoices.show');
    Route::get('/invoices/{invoice}/download', [InvoiceController::class, 'download'])
        ->middleware('throttle:10,1')
        ->whereNumber('invoice')
        ->name('billing.invoices.download');
    Route::get('/invoices/{invoice}/pay', InvoicePaymentController::class)
        ->middleware('throttle:30,1')
        ->whereNumber('invoice')
        ->name('billing.invoices.pay');
    Route::post('/invoices/{invoice}/pay', PaymentInitiationController::class)
        ->middleware('throttle:payment-initiation')
        ->whereNumber('invoice')
        ->name('billing.invoices.pay.initiate');
    Route::get('/invoices/{invoice}/payment-status', PaymentStatusController::class)
        ->middleware('throttle:120,1')
        ->whereNumber('invoice')
        ->name('billing.invoices.payment-status');

    Route::get('/payments', [PaymentController::class, 'index'])
        ->middleware('throttle:30,1')
        ->name('payments.index');
    Route::post('/payments/refresh', [PaymentController::class, 'refresh'])
        ->middleware('throttle:10,1')
        ->name('payments.refresh');

    $returnPath = trim((string) config('payments.return_path', '/payments/return'), '/') ?: 'payments/return';
    $cancelPath = trim((string) config('payments.cancel_path', '/payments/cancel'), '/') ?: 'payments/cancel';

    Route::get('/'.$returnPath.'/{invoice}', [PaymentReturnController::class, 'returned'])
        ->middleware('throttle:30,1')
        ->whereNumber('invoice')
        ->name('payments.return');
    Route::get('/'.$cancelPath.'/{invoice}', [PaymentReturnController::class, 'cancelled'])
        ->middleware('throttle:30,1')
        ->whereNumber('invoice')
        ->name('payments.cancel');
    Route::get('/payments/pending/{invoice}', [PaymentReturnController::class, 'pending'])
        ->middleware('throttle:30,1')
        ->whereNumber('invoice')
        ->name('payments.pending');

    Route::get('/support/tickets', [SupportTicketController::class, 'index'])
        ->middleware('throttle:30,1')
        ->name('support.tickets.index');
    Route::get('/support/tickets/create', [SupportTicketController::class, 'create'])
        ->middleware('throttle:30,1')
        ->name('support.tickets.create');
    Route::post('/support/tickets', [SupportTicketController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('support.tickets.store');
    Route::get('/support/tickets/{ticket}/attachments/{reply}/{index}', [SupportTicketController::class, 'attachment'])
        ->whereNumber(['ticket', 'reply', 'index'])
        ->middleware('throttle:30,1')
        ->name('support.tickets.attachments.show');
    Route::post('/support/tickets/{ticket}/replies', [SupportTicketController::class, 'reply'])
        ->whereNumber('ticket')
        ->middleware('throttle:6,1')
        ->name('support.tickets.replies.store');
    Route::post('/support/tickets/{ticket}/close', [SupportTicketController::class, 'closeTicket'])
        ->whereNumber('ticket')
        ->middleware('throttle:6,1')
        ->name('support.tickets.close');
    Route::get('/support/tickets/{ticket}', [SupportTicketController::class, 'show'])
        ->whereNumber('ticket')
        ->middleware('throttle:30,1')
        ->name('support.tickets.show');

    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])
        ->middleware('throttle:10,1')
        ->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->whereUuid('notification')
        ->middleware('throttle:20,1')
        ->name('notifications.read');
    Route::get('/settings/notifications', [NotificationController::class, 'editPreferences'])
        ->name('notifications.preferences');
    Route::put('/settings/notifications', [NotificationController::class, 'updatePreferences'])
        ->middleware('throttle:10,1')
        ->name('notifications.preferences.update');

    Route::get('/settings/profile', [AccountSettingsController::class, 'show'])->name('account.profile');
    Route::put('/settings/profile', [AccountSettingsController::class, 'updateProfile'])
        ->middleware('throttle:10,1')
        ->name('account.profile.update');
    Route::put('/settings/contact', [AccountSettingsController::class, 'updateContact'])
        ->middleware('throttle:6,1')
        ->name('account.contact.update');
    Route::post('/settings/email', [AccountSettingsController::class, 'requestEmailChange'])
        ->middleware('throttle:5,1')
        ->name('account.email.request');
    Route::delete('/settings/email', [AccountSettingsController::class, 'cancelEmailChange'])
        ->middleware('throttle:6,1')
        ->name('account.email.cancel');

    Route::get('/account', [AccountController::class, 'show'])->name('account.show');
    Route::get('/account/setup', [AccountSetupController::class, 'show'])->name('account.setup');
    Route::get('/account/setup/status', [AccountSetupController::class, 'status'])
        ->middleware('throttle:60,1')
        ->name('account.setup.status');
    Route::get('/account/details', [AccountDetailsController::class, 'edit'])->name('account.details.edit');
    Route::put('/account/details', [AccountDetailsController::class, 'update'])->name('account.details.update');
    Route::post('/account/provisioning/retry', ProvisioningRetryController::class)
        ->middleware('throttle:6,1')
        ->name('account.provisioning.retry');

    Route::get('/settings/security', [SecurityController::class, 'show'])->name('account.security');
    Route::put('/settings/password', [PasswordController::class, 'update'])->name('account.password.update');
    Route::delete('/settings/sessions/others', [SessionController::class, 'destroyOthers'])
        ->name('account.sessions.destroy-others');
    Route::delete('/settings/sessions/{userSession}', [SessionController::class, 'destroy'])
        ->name('account.sessions.destroy');

    Route::post('/settings/two-factor/enable', [TwoFactorController::class, 'enable'])
        ->name('two-factor.enable');
    Route::post('/settings/two-factor/confirm', [TwoFactorController::class, 'confirm'])
        ->name('two-factor.confirm');
    Route::delete('/settings/two-factor', [TwoFactorController::class, 'disable'])
        ->name('two-factor.disable');
    Route::post('/settings/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])
        ->name('two-factor.recovery-codes');
});
