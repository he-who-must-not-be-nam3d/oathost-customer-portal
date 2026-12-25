@props(['failed' => false])
@php
    $pollInterval = max(500, (int) config('portal.setup_loader.poll_interval_ms', 3000));
    $timeoutSeconds = max(1, (int) config('portal.setup_loader.timeout_seconds', 90));
@endphp

<div
    data-portal-setup-loader
    data-poll-interval-ms="{{ $pollInterval }}"
    data-timeout-ms="{{ $timeoutSeconds * 1000 }}"
    x-data="{
        visible: true,
        failed: @js($failed),
        timedOut: false,
        pollTimer: null,
        exitTimer: null,
        pollInterval: @js($pollInterval),
        timeoutMs: @js($timeoutSeconds * 1000),
        statusUrl: @js(route('account.setup.status')),
        dashboardUrl: @js(route('dashboard')),
        start() {
            if (this.failed) {
                this.visible = false;
                return;
            }

            this.exitTimer = window.setTimeout(() => {
                this.stopTimers();
                this.timedOut = true;
                this.visible = false;
            }, this.timeoutMs);

            this.poll();
        },
        poll() {
            if (! this.visible) {
                return;
            }

            fetch(this.statusUrl, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            })
                .then((response) => {
                    if (! response.ok) {
                        throw new Error('Status unavailable');
                    }

                    return response.json();
                })
                .then((data) => {
                    if (data.provisioned) {
                        this.stopTimers();
                        window.location.assign(this.dashboardUrl);
                        return;
                    }

                    if (data.failed) {
                        this.stopTimers();
                        this.failed = true;
                        this.visible = false;
                        return;
                    }

                    this.pollTimer = window.setTimeout(() => this.poll(), this.pollInterval);
                })
                .catch(() => {
                    if (this.visible) {
                        this.pollTimer = window.setTimeout(() => this.poll(), this.pollInterval);
                    }
                });
        },
        stopTimers() {
            if (this.pollTimer) {
                window.clearTimeout(this.pollTimer);
                this.pollTimer = null;
            }

            if (this.exitTimer) {
                window.clearTimeout(this.exitTimer);
                this.exitTimer = null;
            }
        },
    }"
    x-init="start()"
>
    <div
        x-show="visible"
        class="fixed inset-0 z-[90] flex min-h-screen items-center justify-center overflow-y-auto bg-surface p-6"
        role="status"
        aria-live="polite"
        aria-label="Preparing your portal"
    >
        <div class="flex w-full max-w-md flex-col items-center gap-6 rounded-md border border-outline-variant bg-surface-container-lowest p-8 text-center shadow-overlay">
            <x-portal.brand size="lg" />
            <span class="h-10 w-10 animate-spin rounded-full border-4 border-surface-container-high border-t-primary motion-reduce:animate-none" aria-hidden="true"></span>
            <div class="space-y-2">
                <p class="font-headline text-headline-sm text-on-surface">Preparing your portal</p>
                <p class="text-body-md text-on-surface-variant">Please wait a moment while we finish getting everything ready.</p>
            </div>
        </div>
    </div>

    <div
        x-show="! visible"
        x-cloak
        class="fixed inset-0 z-[90] flex min-h-screen items-center justify-center overflow-y-auto bg-surface p-6"
    >
        <div class="flex w-full max-w-lg flex-col items-center gap-5 rounded-md border border-outline-variant bg-surface-container-lowest p-8 text-center shadow-overlay">
            <x-portal.brand size="lg" />

            <div class="space-y-2">
                <p x-show="failed" class="font-headline text-headline-sm text-on-surface">We could not finish preparing your portal.</p>
                <p x-show="! failed && timedOut" class="font-headline text-headline-sm text-on-surface">This is taking longer than expected.</p>
                <p x-show="failed" class="text-body-md text-on-surface-variant">Please try again. If it still does not work, review your details or contact support.</p>
                <p x-show="! failed && timedOut" class="text-body-md text-on-surface-variant">You can try again, review your details, or sign out while we finish.</p>
            </div>

            <div class="flex flex-wrap items-center justify-center gap-3">
                <form method="POST" action="{{ route('account.provisioning.retry') }}">
                    @csrf
                    <x-ui.button type="submit" icon="refresh">Try again</x-ui.button>
                </form>
                <x-ui.button href="{{ route('account.details.edit') }}" variant="secondary" icon="edit">Review details</x-ui.button>
            </div>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="font-label text-label-md text-on-surface-variant underline underline-offset-4 hover:text-on-surface focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">Sign out</button>
            </form>
        </div>
    </div>
</div>
