# 13. UI system, theme and shared components

## Overview

The UI is server-rendered Blade with class-based Livewire 4 components and Alpine (bundled with Livewire; never install Alpine separately). Styling is Tailwind CSS 4 driven by design tokens in `resources/css/theme.css`; JavaScript assets are built by Vite. There is no SPA/API layer for the portal.

Key locations:

- `resources/css/theme.css` — fonts, light/dark tokens, type scale, radii, shadows, easing.
- `resources/js/app.js`, `oathost-loader.js`, `loading-state.js` — Vite entry point, Oathost loader animation loop and navigation/form loading hooks.
- `resources/views/layouts/base.blade.php` — HTML shell, pre-paint theme script, font preloads, Vite/Livewire assets.
- `resources/views/layouts/portal.blade.php`, `auth.blade.php` — authenticated and centered auth shells.
- `resources/views/components/portal/` — sidebar, topbar, mobile-nav, brand, navigation, theme toggle.
- `resources/views/components/ui/` — alert, avatar, badge, breadcrumbs, button, card, data-section, detail-list/item, dropdown, empty-state, global-loader, icon, icon-button, loading/*, modal, page-header, pagination, skeleton, stat-card, table parts.
- `resources/views/components/form/` — inputs, selects, textareas, checkbox, toggle, file, radio group, error summary, actions.
- `resources/views/components/README.md` — component usage examples.

## Theme system

### Tokens

`theme.css` declares font faces from `/fonts/*.woff2`, Tailwind `@theme` tokens (for example `--color-primary`, `--color-surface`, `--text-body-md`, `--radius-md`, `--shadow-card`) and dark overrides. Light is the token default; dark is applied by:

1. `:root[data-theme="dark"]` explicit overrides;
2. `:root[data-theme="light"]` explicit `color-scheme: light`;
3. `@media (prefers-color-scheme: dark) { :root:not([data-theme="light"]):not([data-theme="dark"]) { ... } }` for System mode.

`:root[data-theme="dark"]` sets `color-scheme: dark` and remaps semantic colors. Palette, fonts, radii and typography should be changed centrally in `theme.css`, then verified across pages. Avoid hard-coded hex colors in Blade/Livewire markup; use semantic Tailwind utilities (`bg-surface`, `text-on-surface-variant`, `border-outline-variant`, `bg-primary`, etc.) so dark mode works.

Fonts are local files in `public/fonts` with preload links in the base layout. Under CSP the app allows fonts from self/data; do not add a remote font CDN without updating CSP and privacy requirements.

### Light/Dark toggle

`resources/views/components/portal/theme-toggle.blade.php` is rendered in the top bar as a single icon button. It switches directly between explicit light and dark preferences; there is no System menu item.

- With no stored preference, the base layout sets `data-theme="system"`; CSS follows `prefers-color-scheme` automatically.
- The button's icon indicates the mode it will switch to. Clicking stores only `light` or `dark` in `localStorage['oathost.theme']`; an existing `system` value from an older version falls back to the automatic default.
- While using the automatic default, the icon tracks OS color-scheme changes. Explicit light/dark choices override the OS setting.
- The base layout's inline pre-paint script runs in `<head>` with the CSP nonce. It accepts stored `light|dark` values and otherwise uses the automatic default before CSS paints.
- Tests asserting this behavior belong in `tests/Feature/DesignSystemComponentsTest.php`; browser verification should cover system-default behavior, persisted overrides, and the icon/action changing between modes.

When changing theme preferences: update the pre-paint script and toggle together, define matching CSS tokens, add icons, and add feature tests. Keep the pre-paint script tiny and nonce-protected.

## Shared components

### Layouts and navigation

Use `<x-layouts::portal title="...">` for authenticated pages and `<x-layouts::auth heading="..." description="...">` for login/register/reset. Portal pages use `x-ui.page-header` with breadcrumbs and action buttons. Navigation comes from `config/portal.php`; icons from `config/icons.php`, rendered via `<x-ui.icon name="..." />`. Do not import personal SVG icon sets directly into pages.

### Data/loading/error/empty states

`x-ui.data-section` expects a `status` (`App\Enums\SectionStatus`: Loading, Ready, Stale, Empty, Error), optional `empty`, `error`, `updatedAt`, `emptyTitle`, `emptyDescription`, `loadingLabel`, `loadingVariant` (`card` or `table`) and `loadingHeadings`.

Current behavior:

- Loading: shows the Oathost loader as an overlay over the content area (`x-ui.loading.overlay`) or, for `loading-variant="table"`, keeps the supplied `loadingHeadings` column names visible and overlays only the table content area (`x-ui.loading.table`).
- Error with empty: shows a danger alert with the supplied/`default` message and a “Try again” button wired to Livewire `retryRefresh`.
- Error with data: shows a warning alert with an inline retry button above the slot content.
- Empty: shows `x-ui.empty-state`.
- Otherwise: renders the slot content.

### Loading states

The orbiting Oathost mark is implemented by `x-ui.loading.oathost` (unique SVG ids per instance; animation in `resources/js/oathost-loader.js`; static first frame for `prefers-reduced-motion`). Loaders are overlays with **no visible text**; labels are screen-reader only. Full-page overlays use a slightly transparent surface so the page remains faintly visible underneath. Reuse the wrappers instead of hand-writing spinners:

- `x-ui.loading.oathost` — raw mark; props `size` (`xs`, `sm`, `md`, `lg`, `xl`), `label` (null for decorative), `hole` (`card`, `surface`, `surface-low`, `primary`, `error`, `transparent`) to match the backdrop.
- `x-ui.loading.overlay` — absolute overlay for a `relative` parent, covering the content area while its header/labels remain visible; props `size`, `hole`, `label`, `top` (for offsetting below a table header). Pass rounding via `class`.
- `x-ui.loading.table` — keeps a real table header with the supplied `headings` (strings or `['label' => ..., 'align' => 'left|right']`) and overlays the body area; optional `columns` fallback when no headings are supplied.
- `x-ui.loading.page` — fixed full-viewport overlay for provisioning/first load; no visible text.
- `x-ui.loading.page-overlay` — Alpine-driven full-viewport navigation overlay included in the base layout; shown by the `oathost:page-loading` window event.
- `x-ui.loading.button` — forwards to `x-ui.button` with `loadingLabel` (accessible text only) and `loadingTarget`; pass `loading-target` for Livewire actions. Plain `x-ui.button[type=submit]` gets the same loader automatically for native submissions.
- `x-ui.data-section` uses `loading-variant="table"` with `loadingHeadings` to keep column names during loading; otherwise it overlays a card content area.

`resources/js/loading-state.js` shows the full-page overlay on same-origin link clicks and native GET/POST form submissions, marks native submit buttons busy, and resets on `pageshow`. A 90-second fallback clears a stalled navigation and restores native submit controls; `pagehide` cancels that fallback without hiding the overlay during a real navigation. Mark download/attachment links with `data-no-page-loading`; Livewire forms use scoped `wire:target` overlays instead.

The former stale-data warning (“Showing saved information…”) was removed; `updatedAt` remains an accepted prop for compatibility but there is no stale banner. Do not reintroduce a stale notice without an explicit design requirement. `updatedAt` and the removed notice are covered by regression assertions in `DesignSystemComponentsTest.php`.

### Tables, forms, modals, dropdowns

- Tables use `x-ui.card` + `x-ui.table` parts, `x-ui.table.empty` for no rows, and `x-ui.pagination` for paginators. Keep responsive wrapping/nowrap sensible and provide explicit column headings.
- Filtered domain/invoice tables use `data-async-table-filter`; search is debounced while typing, select filters refresh on change, and pagination uses async result fragments. Do not add an Apply button. The loading overlay covers table content while preserving the column headings.
- Form components auto-read `old()` and resolve errors from `$errors`; include `x-form.error-summary` at the top of long forms. Validation text and states are server-authoritative.
- Use `x-ui.modal` with `$dispatch('open-modal', { name })` / `$dispatch('close-modal', { name })`; do not use native `wire:confirm` for destructive actions. For destructive Livewire actions, keep the target ID locked in component state, have the row button select it and open the modal, and perform the action only from the modal confirmation button.
- `x-ui.dropdown` handles outside click/Escape and accepts `label`, `align`, `width`; triggers need `aria-expanded`/`aria-haspopup`/`role` states.
- `x-ui.detail-list`/`detail-item` are preferred over repeated `<dl>` markup.

### Icons and accessibility

Icons are Material Symbols names mapped through `config/icons.php`. Use the component with explicit `size` and decorative/aria handling appropriate to context. Buttons and icon buttons need discernible labels, focus-visible rings, and disabled states. Keep keyboard operation for dropdowns/modals/menus and use `x-cloak` where Alpine-controlled elements should not flash before initialization.

## Content Security Policy and assets

`AddSecurityHeaders` sets a per-response nonce for Vite and Livewire when `CONTENT_SECURITY_POLICY_ENABLED=true` (forced outside local/testing). The current HTML CSP allows:

- `script-src 'self' 'nonce-...' 'unsafe-eval'` (Alpine expression runtime needs `unsafe-eval`; inline scripts must carry the nonce);
- `style-src 'self' 'unsafe-inline'`;
- `img-src 'self' data: blob:`, `font-src 'self' data:`, `connect-src 'self'`;
- no frames/objects, base/form restricted to self.

Consequences for UI work:

- No external CDN scripts, fonts, styles or images, and no inline event handlers (`onclick=`) or inline `<script>` without the nonce.
- New inline scripts should be Blade partials using the same nonce pattern or moved into Vite/Alpine. External Livewire/Alpine asset changes should be checked in a browser with CSP enabled.
- Images from user/content sources would require CSP and sanitization review; announcements are converted to plain text by `AnnouncementSanitizer` and must not be rendered as raw HTML.

## Building and checking frontend changes

Use Node 20.19+ or 22.12+. In the current development environment Node is at `/home/wanju/.local/node/bin`:

```sh
PATH=/home/wanju/.local/node/bin:$PATH npm ci --ignore-scripts
PATH=/home/wanju/.local/node/bin:$PATH npm run build
```

Vite generates `public/build/manifest.json` and hashed assets; Blade uses `@vite`. If “Vite manifest not found” appears, run the build. Run feature/design-system tests after component changes; for visual changes check both light and dark modes, desktop and mobile navigation, loading/error/empty states and focus behavior. Update `resources/views/components/README.md` and this guide when adding reusable components or changing shared props.
