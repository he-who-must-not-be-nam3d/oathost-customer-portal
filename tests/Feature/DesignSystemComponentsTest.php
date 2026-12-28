<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PortalNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Illuminate\View\ViewException;
use Tests\TestCase;

class DesignSystemComponentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_configured_navigation_routes_and_icons_exist(): void
    {
        $items = collect(config('portal.navigation'))
            ->flatMap(fn (array $group): array => $group['items'])
            ->merge(config('portal.utility_navigation'));

        $this->assertNotEmpty($items);

        foreach ($items as $item) {
            $this->assertNotNull(
                Route::getRoutes()->getByName($item['route']),
                "Navigation route [{$item['route']}] is not registered.",
            );
            $this->assertIsString(
                config('icons.'.$item['icon']),
                "Navigation icon [{$item['icon']}] is missing from config/icons.php.",
            );
        }
    }

    public function test_navigation_resolves_active_items_and_caps_notification_badge(): void
    {
        $route = Route::getRoutes()->getByName('hosting.index');
        $request = Request::create(route('hosting.index'), 'GET');
        $request->setRouteResolver(fn () => $route);

        $items = collect(PortalNavigation::groups(120, $request))
            ->flatMap(fn (array $group): array => $group['items'])
            ->keyBy('label');

        $this->assertTrue($items['My Services']['active']);
        $this->assertFalse($items['My Domains']['active']);
        $this->assertSame(99, $items['Notifications']['badge']);
        $this->assertSame(route('support.tickets.index'), $items['Support']['url']);

        $unreadItems = collect(PortalNavigation::groups(0, $request))
            ->flatMap(fn (array $group): array => $group['items'])
            ->keyBy('label');

        $this->assertNull($unreadItems['Notifications']['badge']);

        $utility = collect(PortalNavigation::utility($request))->keyBy('label');

        $this->assertSame(route('account.profile'), $utility['Account Settings']['url']);
        $this->assertFalse($utility['Account Settings']['active']);
        $this->assertSame('shield', $utility['Security']['icon']);
    }

    public function test_icons_render_accessibly_and_unknown_icons_are_rejected(): void
    {
        $this->blade('<x-ui.icon name="dashboard" :size="18" label="Dashboard" />')
            ->assertSee('viewBox="0 -960 960 960"', false)
            ->assertSee('aria-label="Dashboard"', false)
            ->assertSee('width="18"', false);

        $this->blade('<x-ui.icon name="dashboard" />')
            ->assertSee('aria-hidden="true"', false);

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('Unknown icon [not_a_real_icon]');

        $this->blade('<x-ui.icon name="not_a_real_icon" />');
    }

    public function test_core_ui_components_render(): void
    {
        $this->blade('<x-ui.badge tone="green" dot>Active</x-ui.badge>')
            ->assertSee('Active')
            ->assertSee('bg-success-container', false);

        $this->blade('<x-ui.card title="Overview" description="Summary">Body copy</x-ui.card>')
            ->assertSee('Overview')
            ->assertSee('Body copy');

        $this->blade('<x-ui.button href="/hosting" icon="dns">My Services</x-ui.button>')
            ->assertSee('href="/hosting"', false)
            ->assertSee('My Services');

        $trailingIcon = (string) $this->blade('<x-ui.button href="/services" icon="arrow_forward" icon-position="right">View services</x-ui.button>');
        $this->assertLessThan(strpos($trailingIcon, '<svg'), strpos($trailingIcon, 'View services'));
        $this->assertStringNotContainsString('icon-position="right"', $trailingIcon);

        $this->blade('<x-ui.button variant="primary">Save</x-ui.button>')
            ->assertSee('type="button"', false)
            ->assertSee('Save');

        $this->blade('<x-ui.empty-state title="No invoices" description="Nothing to pay" />')
            ->assertSee('No invoices')
            ->assertSee('Nothing to pay');

        $this->blade('<x-ui.stat-card label="Services" value="3" hint="2 active" icon="dns" />')
            ->assertSee('Services')
            ->assertSee('2 active');

        $this->blade('<x-ui.alert tone="danger" title="Problem">Failed</x-ui.alert>')
            ->assertSee('role="alert"', false)
            ->assertSee('Failed');

        $this->blade('<x-ui.modal name="confirm" title="Confirm">Are you sure?</x-ui.modal>')
            ->assertSee('open-modal.window', false)
            ->assertSee('aria-modal="true"', false);

        $this->blade('<x-ui.data-section :status="\App\Enums\SectionStatus::Stale" :updated-at="now()->subMinutes(5)"><p>Saved body</p></x-ui.data-section>')
            ->assertSee('Saved body')
            ->assertDontSee('Showing saved information');
    }

    public function test_oathost_loading_components_render(): void
    {
        $first = (string) $this->blade('<x-ui.loading.oathost label="Loading dashboard" />');
        $second = (string) $this->blade('<x-ui.loading.oathost />');

        $this->assertStringContainsString('data-oathost-loader', $first);
        $this->assertStringContainsString('role="img"', $first);
        $this->assertStringContainsString('aria-label="Loading dashboard"', $first);
        $this->assertStringContainsString('images/oathost-logo.png', $first);
        $this->assertStringContainsString('aria-hidden="true"', $second);

        preg_match('/id="(oathost-[a-z0-9]+)-streak"/', $first, $firstId);
        preg_match('/id="(oathost-[a-z0-9]+)-streak"/', $second, $secondId);

        $this->assertNotEmpty($firstId[1] ?? null);
        $this->assertNotEmpty($secondId[1] ?? null);
        $this->assertNotSame($firstId[1], $secondId[1]);

        $overlay = (string) $this->blade('<x-ui.loading.overlay label="Saving DNS changes" top="top-[37px]" class="rounded-b-md" />');
        $this->assertStringContainsString('absolute z-20', $overlay);
        $this->assertStringContainsString('inset-x-0 bottom-0 top-[37px]', $overlay);
        $this->assertStringContainsString('bg-surface-container-lowest/90', $overlay);
        $this->assertStringContainsString('rounded-b-md', $overlay);
        $this->assertStringContainsString('data-oathost-loader', $overlay);
        $this->assertStringContainsString('<span class="sr-only">Saving DNS changes</span>', $overlay);
        $this->assertStringNotContainsString('<p ', $overlay);

        $table = (string) $this->blade(<<<'BLADE'
<x-ui.loading.table :headings="['Invoice', 'Status', ['label' => 'Total', 'align' => 'right']]" label="Loading invoices" />
BLADE);
        $this->assertStringContainsString('Invoice', $table);
        $this->assertStringContainsString('Status', $table);
        $this->assertStringContainsString('Total', $table);
        $this->assertStringContainsString('text-right', $table);
        $this->assertStringContainsString('role="status"', $table);
        $this->assertStringContainsString('data-oathost-loader', $table);
        $this->assertStringContainsString('<span class="sr-only">Loading invoices</span>', $table);
        $this->assertStringNotContainsString('animate-pulse', $table);

        $page = (string) $this->blade('<x-ui.loading.page label="Preparing your portal" />');
        $this->assertStringContainsString('fixed inset-0', $page);
        $this->assertStringContainsString('bg-surface/90', $page);
        $this->assertStringContainsString('backdrop-blur-[2px]', $page);
        $this->assertStringContainsString('role="status"', $page);
        $this->assertStringContainsString('data-oathost-loader', $page);
        $this->assertStringContainsString('<span class="sr-only">Preparing your portal</span>', $page);
        $this->assertStringNotContainsString('<p ', $page);

        $pageOverlay = (string) $this->blade('<x-ui.loading.page-overlay />');
        $this->assertStringContainsString('oathost:page-loading.window', $pageOverlay);
        $this->assertStringContainsString('fixed inset-0', $pageOverlay);
        $this->assertStringContainsString('z-[100]', $pageOverlay);
        $this->assertStringContainsString('bg-surface/90', $pageOverlay);
        $this->assertStringContainsString('backdrop-blur-[2px]', $pageOverlay);
        $this->assertStringContainsString('x-cloak', $pageOverlay);
        $this->assertStringContainsString('data-oathost-loader', $pageOverlay);

        $button = (string) $this->blade('<x-ui.loading.button type="submit" wire:click="save" loading-target="save" loading-label="Saving…">Save record</x-ui.loading.button>');
        $this->assertStringContainsString('oathost-button', $button);
        $this->assertStringContainsString('oathost-button__loading', $button);
        $this->assertStringContainsString('wire:target="save"', $button);
        $this->assertStringContainsString('wire:loading.class="is-loading"', $button);
        $this->assertStringContainsString('Save record', $button);
        $this->assertStringContainsString('<span class="sr-only">Saving…</span>', $button);

        $statCard = (string) $this->blade('<x-ui.stat-card label="Services" value="3" loading />');
        $this->assertStringContainsString('Services', $statCard);
        $this->assertStringContainsString('invisible', $statCard);
        $this->assertStringContainsString('data-oathost-loader', $statCard);
        $this->assertStringContainsString('aria-live="polite"', $statCard);

        $loadingTableSection = (string) $this->blade(<<<'BLADE'
<x-ui.data-section :status="\App\Enums\SectionStatus::Loading" loading-variant="table" :loading-headings="['Domain', 'Status']" loading-label="Loading domains"><p>Body</p></x-ui.data-section>
BLADE);
        $this->assertStringContainsString('Domain', $loadingTableSection);
        $this->assertStringContainsString('Status', $loadingTableSection);
        $this->assertStringContainsString('data-oathost-loader', $loadingTableSection);
        $this->assertStringContainsString('<span class="sr-only">Loading domains</span>', $loadingTableSection);
        $this->assertStringNotContainsString('Body', $loadingTableSection);

        $loadingCardSection = (string) $this->blade('<x-ui.data-section :status="\App\Enums\SectionStatus::Loading" loading-label="Loading summary"><p>Body</p></x-ui.data-section>');
        $this->assertStringContainsString('data-oathost-loader', $loadingCardSection);
        $this->assertStringContainsString('<span class="sr-only">Loading summary</span>', $loadingCardSection);
        $this->assertStringNotContainsString('<p ', $loadingCardSection);
    }

    public function test_table_and_pagination_components_render(): void
    {
        $this->blade(<<<'BLADE'
<x-ui.table>
    <x-ui.table.head>
        <x-ui.table.row>
            <x-ui.table.heading>Invoice</x-ui.table.heading>
            <x-ui.table.heading align="right">Total</x-ui.table.heading>
        </x-ui.table.row>
    </x-ui.table.head>
    <x-ui.table.body>
        <x-ui.table.row>
            <x-ui.table.cell>INV-1</x-ui.table.cell>
            <x-ui.table.cell align="right" nowrap>$10.00</x-ui.table.cell>
        </x-ui.table.row>
    </x-ui.table.body>
</x-ui.table>
BLADE)
            ->assertSee('Invoice')
            ->assertSee('INV-1')
            ->assertSee('text-right', false)
            ->assertSee('whitespace-nowrap', false)
            ->assertSee('role="region"', false)
            ->assertSee('aria-label="Scrollable table"', false)
            ->assertSee('tabindex="0"', false)
            ->assertSee('overflow-x-auto', false);

        $paginator = new LengthAwarePaginator(range(11, 20), 25, 10, 2, ['path' => '/invoices']);

        $this->blade('<x-ui.pagination :paginator="$paginator" />', ['paginator' => $paginator])
            ->assertSee('Showing')
            ->assertSee('11')
            ->assertSee('20')
            ->assertSee('aria-current="page"', false)
            ->assertSee('/invoices?page=3', false);
    }

    public function test_form_components_render_controls_labels_and_hints(): void
    {
        $this->blade('<x-form.input name="email" label="Email address" type="email" hint="We never share it" icon="mail" required />')
            ->assertSee('for="field-email"', false)
            ->assertSee('name="email"', false)
            ->assertSee('type="email"', false)
            ->assertSee('We never share it')
            ->assertSee('required', false)
            ->assertSee('aria-describedby="field-email-hint"', false);

        $this->blade('<x-form.input name="password" label="Password" type="password" revealable />')
            ->assertSee('x-data="{ reveal: false }"', false)
            ->assertSee('Show password', false);

        $this->blade('<x-form.textarea name="message" label="Message" value="Draft" />')
            ->assertSee('name="message"', false)
            ->assertSee('Draft');

        $this->blade('<x-form.select name="country" label="Country" placeholder="Choose one" :options="[\'gb\' => \'United Kingdom\', \'us\' => \'United States\']" selected="gb" />')
            ->assertSee('name="country"', false)
            ->assertSee('Choose one')
            ->assertSee('United Kingdom')
            ->assertSee('<option value="gb" selected', false);

        $this->blade('<x-form.checkbox name="terms" label="I agree" checked />')
            ->assertSee('name="terms"', false)
            ->assertSee('I agree')
            ->assertSee('checked', false);

        $this->blade('<x-form.toggle name="two_factor" label="Two-factor" hint="Require a code" />')
            ->assertSee('name="two_factor"', false)
            ->assertSee('Require a code')
            ->assertSee('peer', false);

        $this->blade('<x-form.radio-group name="plan" legend="Plan" :options="[\'monthly\' => \'Monthly\', \'yearly\' => \'Yearly\']" selected="yearly" />')
            ->assertSee('Plan')
            ->assertSee('Monthly')
            ->assertSee('Yearly');

        $this->blade('<x-form.file name="attachment" label="Attachment" accept=".pdf" />')
            ->assertSee('type="file"', false)
            ->assertSee('accept=".pdf"', false);

        $this->blade('<x-form.actions><x-ui.button>Save</x-ui.button></x-form.actions>')
            ->assertSee('border-t', false)
            ->assertSee('Save');
    }

    public function test_phase_four_shared_components_render(): void
    {
        $this->blade(<<<'BLADE'
<x-ui.dropdown label="Account menu">
    <x-slot:trigger>
        <button type="button">Open account</button>
    </x-slot:trigger>
    <a href="/account/profile" role="menuitem">Account settings</a>
</x-ui.dropdown>
BLADE)
            ->assertSee('x-data="{ open: false }"', false)
            ->assertSee('role="menu"', false)
            ->assertSee('aria-label="Account menu"', false)
            ->assertSee('x-cloak', false)
            ->assertSee('Open account')
            ->assertSee('Account settings');

        $this->blade(<<<'BLADE'
<x-ui.detail-list :columns="3" gap="compact">
    <x-ui.detail-item label="Customer" value-class="text-title-md">Acme</x-ui.detail-item>
</x-ui.detail-list>
BLADE)
            ->assertSee('<dl', false)
            ->assertSee('sm:grid-cols-2 lg:grid-cols-3', false)
            ->assertSee('gap-3', false)
            ->assertSee('Customer')
            ->assertSee('Acme');

        $this->blade('<x-ui.table.empty :colspan="6">No DNS records</x-ui.table.empty>')
            ->assertSee('colspan="6"', false)
            ->assertSee('No DNS records');

        $this->blade('<x-form.checkbox name="portal_updates" label="Show updates in portal" label-class="sr-only" checked />')
            ->assertSee('label for="field-portal_updates" class="sr-only"', false)
            ->assertSee('Show updates in portal');
    }

    public function test_form_components_display_validation_errors(): void
    {
        $this->withViewErrors(['email' => 'The email field is required.']);

        $this->blade('<x-form.input name="email" label="Email" />')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('The email field is required.')
            ->assertSee('field-email-error', false);

        $this->blade('<x-form.error-summary />')
            ->assertSee('Please fix the following:')
            ->assertSee('The email field is required.');
    }

    public function test_portal_layout_renders_navigation_for_authenticated_user(): void
    {
        $user = User::factory()->create(['name' => 'Alex Customer', 'companyname' => 'Acme Hosting']);

        $this->withoutVite()
            ->actingAs($user)
            ->blade('<x-layouts::portal title="Dashboard">Page body</x-layouts::portal>')
            ->assertSee('Portal navigation')
            ->assertSee('My Services')
            ->assertSee('Billing')
            ->assertSee('Alex Customer')
            ->assertSee('Acme Hosting')
            ->assertSee('x-bind:aria-label', false)
            ->assertSee('Switch to light mode', false)
            ->assertSee('Switch to dark mode', false)
            ->assertSee('x-show="isDark()"', false)
            ->assertSee('x-show="! isDark()"', false)
            ->assertSee("window.matchMedia('(prefers-color-scheme: dark)')", false)
            ->assertSee("document.documentElement.dataset.theme || 'system'", false)
            ->assertSee("stored === 'light' || stored === 'dark'", false)
            ->assertDontSee('role="menuitemradio"', false)
            ->assertDontSee('computer', false)
            ->assertDontSee('<span class="flex-1 text-left">System</span>', false)
            ->assertSee('oathost.theme', false)
            ->assertSee('id="main-content"', false)
            ->assertSee('Page body');
    }

    public function test_auth_layout_renders_brand_and_heading(): void
    {
        $this->withoutVite()
            ->blade('<x-layouts::auth heading="Sign in" description="Welcome back">Form body</x-layouts::auth>')
            ->assertSee('Oathost')
            ->assertDontSee('my.oathost.com')
            ->assertSee('images/oathost-logo-light.png', false)
            ->assertSee('Sign in')
            ->assertSee('Welcome back')
            ->assertSee('Form body');
    }

    public function test_brand_accepts_rectangular_image_only_logos(): void
    {
        $this->blade('<x-portal.brand logo="images/brand-wordmark.svg" size="lg" logo-alt="Example Portal" />')
            ->assertSee('src="'.asset('images/brand-wordmark.svg').'"', false)
            ->assertSee('aria-label="Example Portal"', false)
            ->assertSee('max-h-16 max-w-72', false)
            ->assertDontSee('my.oathost.com')
            ->assertDontSee('h-10 w-10', false);

        $this->blade('<x-portal.brand />')
            ->assertSee('images/oathost-logo-light.png', false)
            ->assertDontSee('oathost-logo-dark.png', false)
            ->assertDontSee('my.oathost.com');
    }
}
