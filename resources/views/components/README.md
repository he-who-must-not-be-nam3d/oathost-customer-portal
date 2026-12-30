# Shared Blade components

Shared anonymous Blade components live here (used as `<x-name />`).

- Design tokens (palette, fonts, type scale, radii, elevation, dark mode): `resources/css/theme.css`.
- Portal navigation: `config/portal.php`; routes must exist before adding an item. Icons: `config/icons.php` (`<x-ui.icon name="..." />`).
- Layouts: `x-layouts::portal` (authenticated shell), `x-layouts::auth` (centred form shell).

## Layouts

```blade
<x-layouts::portal title="My Services">
    <x-ui.page-header title="My Services" description="Your active products and services." :breadcrumbs="[
        ['label' => 'Portal', 'url' => route('dashboard')],
        ['label' => 'My Services'],
    ]">
        <x-slot:actions>
            <x-ui.button href="{{ route('store.index') }}" icon="add_shopping_cart">Order services</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    {{-- page content --}}
</x-layouts::portal>
```

```blade
<x-layouts::auth heading="Sign in" description="Access your Oathost portal.">
    <form method="POST" action="{{ route('login') }}" class="flex flex-col gap-4">
        @csrf
        <x-form.input name="email" label="Email" type="email" required />
        <x-form.input name="password" label="Password" type="password" revealable required />
        <x-form.actions>
            <x-ui.button type="submit">Sign in</x-ui.button>
        </x-form.actions>
    </form>
</x-layouts::auth>
```

`x-portal.brand` uses the same rectangular transparent wordmark in both themes and adds no host caption. For a custom rectangular wordmark, pass `logo` and an accessible `logo-alt`:

```blade
<x-portal.brand logo="images/wordmark.svg" size="lg" logo-alt="Oathost" />
```

## Tables

Compose tables inside an unframed card, with the table itself framed, or omit the card for a standalone table. Use `x-ui.pagination` whenever a paginator is available.

```blade
<x-ui.card padding="none">
    <x-ui.table.toolbar>
        <div>
            <h2 class="font-headline text-title-lg">Invoices</h2>
            <p class="text-body-sm text-on-surface-variant">Invoices returned by WHMCS.</p>
        </div>
    </x-ui.table.toolbar>

    <x-ui.table :framed="false">
        <x-ui.table.head>
            <x-ui.table.row>
                <x-ui.table.heading>Invoice</x-ui.table.heading>
                <x-ui.table.heading>Status</x-ui.table.heading>
                <x-ui.table.heading align="right">Total</x-ui.table.heading>
            </x-ui.table.row>
        </x-ui.table.head>
        <x-ui.table.body>
            @forelse ($invoices as $invoice)
                <x-ui.table.row>
                    <x-ui.table.cell nowrap>{{ $invoice['number'] }}</x-ui.table.cell>
                    <x-ui.table.cell><x-ui.badge tone="green" dot>Paid</x-ui.badge></x-ui.table.cell>
                    <x-ui.table.cell align="right" nowrap>{{ $invoice['total'] }}</x-ui.table.cell>
                </x-ui.table.row>
            @empty
                <x-ui.table.empty :colspan="3">No invoices were returned for this account.</x-ui.table.empty>
            @endforelse
        </x-ui.table.body>
    </x-ui.table>

    <x-ui.pagination :paginator="$invoices" />
</x-ui.card>
```

Filtered domain and invoice tables use `data-async-table-filter`: search refreshes after a short typing debounce, select filters refresh on change, and pagination stays asynchronous. The result area shows an in-table loader with headings retained; there is no Apply button. Clear resets all filters asynchronously.

Use `x-ui.data-section` for loading, error/retry and empty states around section content; it accepts `status`, `empty`, `error`, `updatedAt`, `emptyTitle`, `emptyDescription`, `loadingLabel`, `loadingVariant` (`card` or `table`) and `loadingHeadings`. The stale-data notice has been removed; `updatedAt` is retained for compatibility and does not render a banner.

## Loading states

Loaders are overlays with no visible text (labels are screen-reader only). Full-page overlays use a slightly transparent, blurred surface. The animation is driven by `resources/js/oathost-loader.js` (Vite entry), pauses offscreen, draws a static frame under `prefers-reduced-motion` and generates unique SVG ids per instance.

```blade
{{-- Full-page load/provisioning --}}
<x-ui.loading.page label="Preparing your portal" />

{{-- Overlay over a card/section content area while its title stays visible --}}
<div class="relative min-h-40">
    <x-ui.loading.overlay class="rounded-md" size="md" label="Loading account summary" />
</div>

{{-- Table: column names remain, body rows use skeleton placeholders --}}
<x-ui.loading.table :headings="['Domain', 'Status', 'Registrar']" label="Loading domains" />

{{-- Overlay a populated table body (offset below the 37px header) --}}
<div class="relative">
    <x-ui.table>...</x-ui.table>
    <x-ui.loading.overlay top="top-[37px]" class="rounded-b-md" wire:loading wire:target="deletePendingRecord" label="Saving DNS changes" />
</div>

<x-ui.loading.button type="submit" loading-target="saveRecord" loading-label="Saving…">Add record</x-ui.loading.button>
```

- Raw mark: `x-ui.loading.oathost` with `size` (`xs`–`xl`), `label` (null for decorative), `hole` (`card`, `surface`, `surface-low`, `primary`, `error`, `transparent`).
- `x-ui.loading.page-overlay` is included in the base layout and shows a full-viewport overlay on `oathost:page-loading` events from `resources/js/loading-state.js` (internal links and native form submissions). It clears on `pageshow` or after a 90-second stalled-navigation fallback; `pagehide` cancels the fallback without hiding the overlay.
- `x-ui.loading.button` forwards to `x-ui.button`; `loading-target` maps to scoped Livewire loading classes. Native submit buttons show the loader automatically.
- `x-ui.data-section` uses `loading-variant="table"` with `loading-headings` to keep column names and render skeleton rows; the card variant renders skeleton lines. `x-ui.stat-card` renders a skeleton value while loading and accepts an optional `href` to make the whole card a link.
- Add `data-no-page-loading` to download/attachment links so the page overlay does not wait on a file response.

## Forms

Input components read `old()` automatically, resolve validation messages from `$errors`, and forward extra attributes such as `wire:model`, `placeholder`, `autocomplete`, `maxlength` and `disabled` to the control. A `class` passed to a field component styles the outer wrapper.

```blade
<form wire:submit="save" class="flex flex-col gap-5">
    <x-form.error-summary />

    <div class="grid gap-4 sm:grid-cols-2">
        <x-form.input name="name" label="Full name" required />
        <x-form.input name="email" label="Email" type="email" icon="mail" hint="Used for sign-in." required />
        <x-form.select name="country" label="Country" placeholder="Choose one" :options="$countries" required />
        <x-form.input name="phone" label="Phone" type="tel" />
    </div>

    <x-form.textarea name="notes" label="Notes" hint="Optional details for our team." :rows="4" />

    <x-form.checkbox name="terms" label="I agree to the terms" />
    <x-form.toggle name="marketing" label="Product announcements" hint="You can change this in notification preferences." />

    <x-form.file name="attachment" label="Attachment" accept=".pdf,.png,.jpg" hint="PDF, PNG or JPG up to 2 MB." />

    <x-form.actions>
        <x-ui.button href="{{ route('support.tickets.index') }}" variant="secondary">Cancel</x-ui.button>
        <x-ui.button type="submit">Submit ticket</x-ui.button>
    </x-form.actions>
</form>
```

Use `x-form.field` for custom composite controls. Use `x-form.radio-group` for mutually exclusive options and `x-form.actions` for form footers. For an authenticated form, add `x-data`/`x-on` only for client-side interaction; authoritative state stays in Livewire. For compact table controls or screen-reader-only labels, pass `label-class="sr-only"` to `x-form.checkbox`; input names and hidden fallback fields remain unchanged.

## Detail lists and dropdowns

Use `x-ui.detail-list` and `x-ui.detail-item` for label/value summaries instead of repeated `<dl>` markup. `detail-list` accepts `columns` (`1`–`4`) and `gap` (`compact` or `normal`). `detail-item` accepts `label`, `label-class`, `value-class` and `value-margin`; any content in its slot becomes the value, including badges or multi-line text.

```blade
<x-ui.detail-list :columns="3" gap="compact">
    <x-ui.detail-item label="Customer">Acme Hosting</x-ui.detail-item>
    <x-ui.detail-item label="Status">
        <x-ui.badge tone="green" dot>Active</x-ui.badge>
    </x-ui.detail-item>
    <x-ui.detail-item label="Billing currency">GBP</x-ui.detail-item>
</x-ui.detail-list>
```

Use `x-ui.dropdown` for account/action menus with a trigger slot and menu content. It handles outside clicks and Escape, and accepts `align` (`left` or `right`), `width` and an accessible `label`.

```blade
<x-ui.dropdown label="Account menu">
    <x-slot:trigger>
        <x-ui.button variant="secondary">Account</x-ui.button>
    </x-slot:trigger>
    <a href="{{ route('account.profile') }}" role="menuitem">Account settings</a>
</x-ui.dropdown>
```

## Modal

```blade
<x-ui.modal name="confirm-cancel" title="Cancel service" max-width="max-w-md">
    <p>Cancel this service? WHMCS remains the system of record.</p>
    <x-slot:footer>
        <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'confirm-cancel' })">Keep service</x-ui.button>
        <x-ui.button variant="danger" wire:click="confirmCancellation">Confirm cancellation</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
```

Open with `$dispatch('open-modal', { name: 'confirm-cancel' })` and close with `$dispatch('close-modal', { name: 'confirm-cancel' })`. When a modal confirms a destructive Livewire action, keep the pending record ID in locked component state (see the DNS record manager): the row button only selects the pending record and opens the modal, and the modal button performs the deletion. Do not use native `wire:confirm` dialogs.
