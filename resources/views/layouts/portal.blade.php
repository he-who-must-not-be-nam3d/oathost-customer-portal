@props(['title' => null])
<x-layouts::base :title="$title">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-[60] focus:rounded focus:bg-primary focus:px-4 focus:py-2 focus:font-label focus:text-label-lg focus:text-on-primary">Skip to content</a>

    <div
        x-data="{
            mobileNavOpen: false,
            openMobileNav() {
                this.mobileNavOpen = true;
                this.$nextTick(() => this.$refs.mobileNavClose?.focus());
            },
            closeMobileNav(restoreFocus = true) {
                if (! this.mobileNavOpen) {
                    return;
                }
                this.mobileNavOpen = false;
                if (restoreFocus) {
                    this.$nextTick(() => this.$refs.mobileNavTrigger?.focus());
                }
            },
            trapMobileNavFocus(event) {
                const focusable = Array.from(this.$refs.mobileNavPanel?.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]') ?? []).filter((element) => element.getAttribute('tabindex') !== '-1' && element.offsetParent !== null);
                if (focusable.length === 0) {
                    return;
                }
                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (! event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            },
        }"
        x-effect="document.documentElement.classList.toggle('overflow-hidden', mobileNavOpen)"
        x-on:resize.window="if (window.innerWidth >= 1024) { mobileNavOpen = false }"
        class="flex min-h-screen bg-surface"
    >
        @auth
            <x-portal.sidebar />
            <x-portal.mobile-nav />
        @endauth

        <div class="flex min-w-0 flex-1 flex-col">
            <x-portal.topbar :title="$title" />

            <main id="main-content" class="relative mx-auto flex w-full max-w-[1440px] flex-1 flex-col gap-6 p-4 sm:p-6 print:max-w-none print:gap-0 print:p-0">
                {{ $slot }}
            </main>
        </div>
    </div>

    @php
        $globalLoaderUser = auth()->user();
        $showGlobalLoader = $globalLoaderUser instanceof \App\Models\User
            && $globalLoaderUser->hasVerifiedEmail()
            && ! $globalLoaderUser->isProvisioned()
            && $globalLoaderUser->hasCompletedAccountDetails();
        $globalLoaderRedirectUrl = route('dashboard');

        if ($showGlobalLoader && session('portal.checkout.continue', false)) {
            $globalLoaderRedirectUrl = route('cart.index');
        }
    @endphp

    @if ($showGlobalLoader)
        <x-portal.global-loader
            :failed="$globalLoaderUser->whmcs_provisioning_status === \App\Enums\ProvisioningStatus::Failed"
            :redirect-url="$globalLoaderRedirectUrl"
        />
    @endif
</x-layouts::base>
