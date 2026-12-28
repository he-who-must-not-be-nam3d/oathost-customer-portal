@props([
    'statusUrl',
    'remainingSeconds' => 90,
    'initialMessage' => null,
])

@php
    $remaining = is_numeric($remainingSeconds) ? max(1, min(90, (int) $remainingSeconds)) : 90;
    $message = is_string($initialMessage) && trim($initialMessage) !== ''
        ? trim($initialMessage)
        : 'Check your phone and enter your M-PESA PIN to complete payment.';
@endphp

<div
    x-data="{
        visible: true,
        state: 'pending',
        message: @js($message),
        remaining: @js($remaining),
        statusUrl: @js($statusUrl),
        fallbackUrl: @js(route('payments.index')),
        pollTimer: null,
        countdownTimer: null,
        pollIntervalMs: 5000,
        start() {
            if (this.remaining <= 0) {
                this.finishTimeout();
                return;
            }

            this.countdownTimer = window.setInterval(() => {
                this.remaining = Math.max(0, this.remaining - 1);

                if (this.remaining <= 0) {
                    this.finishTimeout();
                }
            }, 1000);

            this.pollTimer = window.setTimeout(() => this.poll(), this.pollIntervalMs);
        },
        formatCountdown() {
            const seconds = Math.max(0, this.remaining);
            return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
        },
        poll() {
            if (! this.visible || this.state !== 'pending') {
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
                    if (this.state !== 'pending') {
                        return;
                    }

                    if (data.message) {
                        this.message = data.message;
                    }

                    if (data.state === 'completed') {
                        this.stopTimers();
                        this.state = 'completed';
                        window.location.assign(data.redirect_url || this.fallbackUrl);
                        return;
                    }

                    if (data.state === 'failed' || data.state === 'cancelled') {
                        this.stopTimers();
                        this.state = 'failed';
                        return;
                    }

                    if (this.remaining <= 0) {
                        this.finishTimeout();
                        return;
                    }

                    const seconds = Number(data.poll_after_seconds);
                    const delay = Number.isFinite(seconds) && seconds >= 2 ? Math.min(30, seconds) * 1000 : this.pollIntervalMs;
                    this.pollTimer = window.setTimeout(() => this.poll(), delay);
                })
                .catch(() => {
                    if (this.visible && this.state === 'pending' && this.remaining > 0) {
                        this.pollTimer = window.setTimeout(() => this.poll(), this.pollIntervalMs);
                    }
                });
        },
        finishTimeout() {
            this.stopTimers();
            this.remaining = 0;
            this.state = 'timeout';
            this.message = 'We could not confirm the payment within 90 seconds. If you completed the prompt, check Payment history. Otherwise you can try again.';
        },
        retry() {
            this.visible = false;
            this.stopTimers();

            const form = document.getElementById('mpesa-payment-form');

            if (form instanceof HTMLFormElement) {
                form.requestSubmit();
            } else {
                window.location.reload();
            }
        },
        close() {
            this.visible = false;
            this.stopTimers();
        },
        stopTimers() {
            if (this.pollTimer) {
                window.clearTimeout(this.pollTimer);
                this.pollTimer = null;
            }

            if (this.countdownTimer) {
                window.clearInterval(this.countdownTimer);
                this.countdownTimer = null;
            }
        },
    }"
    x-init="start()"
    x-show="visible"
    x-cloak
    class="fixed inset-x-0 top-4 z-[80] px-4 print:hidden"
    role="status"
    aria-live="polite"
    aria-atomic="true"
>
    <div class="mx-auto w-full max-w-xl rounded-lg border border-outline-variant bg-surface-container-lowest p-4 shadow-overlay sm:p-5">
        <div class="flex items-start gap-3">
            <span class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-surface-container-low text-primary">
                <span x-show="state === 'pending'" class="h-5 w-5 animate-spin rounded-full border-2 border-primary/25 border-t-primary motion-reduce:animate-none" aria-hidden="true"></span>
                <span x-show="state === 'completed'" class="text-success" aria-hidden="true">
                    <x-ui.icon name="check_circle" :size="22" />
                </span>
                <span x-show="state === 'failed' || state === 'timeout'" class="text-error" aria-hidden="true">
                    <x-ui.icon name="error" :size="22" />
                </span>
            </span>

            <div class="min-w-0 flex-1">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-headline text-title-md text-on-surface" x-text="state === 'pending' ? 'Check your phone for the M-PESA prompt' : (state === 'completed' ? 'Payment confirmed' : (state === 'timeout' ? 'Payment not confirmed yet' : 'Payment was not completed'))"></p>
                        <p class="mt-1 text-body-sm text-on-surface-variant" x-text="message"></p>
                    </div>

                    <button type="button" x-on:click="close()" class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary" aria-label="Dismiss payment status">
                        <x-ui.icon name="close" :size="18" />
                    </button>
                </div>

                <p x-show="state === 'pending'" class="mt-2 font-label text-label-md text-primary">
                    Checking automatically · time remaining <span x-text="formatCountdown()"></span>
                </p>

                <div x-show="state === 'failed' || state === 'timeout'" class="mt-3 flex flex-wrap items-center gap-2">
                    <x-ui.button type="button" x-on:click="retry()" icon="refresh">Try M-Pesa again</x-ui.button>
                    <x-ui.button href="{{ route('payments.index') }}" variant="secondary">View payments</x-ui.button>
                </div>
            </div>
        </div>
    </div>
</div>
