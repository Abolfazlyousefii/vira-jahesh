# Vira — یکپارچه با جهش

## Product and scope
- Current local website-management decision (2026-11-27): run the original Laravel Shop application privately as a PHP 8.3 sidecar; do not rewrite its settings. `/site-admin/settings` enters its real backend when `VIRA_ORIGINAL_SHOP_ENABLED=true`. See `docs/original-shop-runtime.fa.md`. ERP remains Laravel 13. Data synchronization is not implemented; never point either app at the other's DB.
- Read `VIRA-PROJECT-CONTEXT.fa.md` for the full Persian product context; editable source documents are indexed in `docs/product/README.md`.
- Keep implemented behavior distinct from planned requirements. After changing product scope or completing a milestone, update the relevant source documents and regenerate the consolidated context file.
- One Laravel modular monolith: retail ERP, optional CRM, POS, public Storefront and WebsiteAdmin. WebsiteAdmin uses a separate adapted original-script admin theme at /site-admin; ERP uses V4 at /panel. Fortify is shared; /workspace selects authorized areas. See docs/site-and-software-separation.md.
- This repository has a retail base plus catalog/staff, stock-document and reporting upgrades: product images/variants, owner-managed staff access, stock ledger, single-SKU purchase receipts/suppliers, atomic warehouse transfers, manual paid sales/POS and partial returns with manually confirmed refunds, filtered gross/refund/net reports with event CSV and permission-filtered low-stock alerts, CRM, widgets and a public catalog. Online checkout, supplier payments, profit/cost accounting and full accounting are not implemented. See docs/retail-reports.md and previous milestone reports.
- One business per installation for now. Tenant isolation and subscription billing are not implemented.
- Persian RTL UI, local Vazir font, Blade + Livewire + Alpine. The approved V4 panel uses a fixed navy/teal identity, one light theme, and a right-hand sidebar. Do not restore palette swatches or dark-mode toggles.
- Keep a calm, accessible, low-density V4 dashboard with three primary metrics, a true sales chart, due follow-ups, and recent invoices. More information belongs behind progressive disclosure, never fabricated demo data. See docs/panel-v4.md.

## Module ownership
- `Core`: identity, authorization, workspace, staff phone login and pluggable SMS OTP gateway.
- `Customers`: shared customer identity plus profile UI composed through optional Sales/Crm actions; identity and installation availability must not depend on CRM. See docs/customer-profiles.md.
- `Crm`: optional relationship follow-ups, notes and calls.
- `Catalog`: product identity, variants and pricing.
- `Inventory`: stock movement, physical purchase receipts/supplier identity, warehouse transfers and future reservations; purchase orders/accounting are not implemented.
- `Sales`: orders, invoices, returns and payment state.
- `Pos` and `Storefront`: sales channels; both call Sales actions. `WebsiteAdmin` owns the separate website-management shell/routes, while `Storefront` owns public rendering and homepage-section data. Never duplicate Catalog, Customers, Inventory or Sales data in WebsiteAdmin.
- Keep code in its owning module. Use named actions/contracts across module boundaries, not other modules' controllers or ad hoc stock updates.
- Nwidart manages installation-level module loading. `ModuleAccess` checks configured availability and dependencies. Entitlements per customer organization are future scope.
- Disabling a module must not delete its data. Never introduce public management routes.

## Separate website and software management areas
- Fortify login and the web session are shared. `/workspace` shows a picker when both destinations are authorized, otherwise redirects to the single authorized dashboard. /site-admin and /panel do not share a shell; see docs/site-and-software-separation.md.
- `operator` grants ERP entry, `website_operator` grants website entry, and `staff` grants neither; employees may hold both operator roles. `owner` can access both.
- The existing homepage editor lives at `/site-admin/homepage`; `/panel/storefront` is a compatibility redirect only. Website management stays in its separate shell; only permission-filtered cross-links belong in the ERP header. Never grant ERP access to website-only staff.
- The public store is at / using the privately staged DefaultTheme; /shop-preview remains a compatibility preview. The admin head/CSS are privately adapted; full legacy backend has not been imported. See docs/imports/laravel-shop-1.19.8/REVIEW-2026-11-26.fa.md. Review each capability before porting migrations/UI; keep catalog, customer, stock and sales data in their existing modules.

## Security and correctness
- ERP routes require authentication, `panel.access`, Core/module availability and the relevant permission. Website-admin routes require authentication, `website.access`, WebsiteAdmin availability and the relevant management permission. The shared /workspace entry and navigation must expose only authorized destinations.
- Livewire mutation actions must also authorize; hiding a button does not enforce permission.
- No default passwords, public staff registration, production secrets or customer data in commits.
- Staff authentication supports canonical unique mobile + password and optional SMS OTP. Preserve legacy email login; when a synthetic 09...@vira.local alias changes, update it with the phone so the former number cannot keep authenticating.
- SMS provider credentials must remain encrypted at rest and never enter logs, HTML, Livewire state after save, or commits. OTP values are stored only as hashes, expire, are single-use, have an attempt ceiling and per-phone/IP rate limits. Add providers through SmsGateway adapters and config/sms.php; do not couple authentication to one vendor. See docs/staff-authentication-and-sms.fa.md.
- Monetary amounts must use explicit units and exact arithmetic. No float storage for money.
- Slow optional side effects belong in queued, retry-safe jobs dispatched after database commit.
- Dates are stored in UTC; display in Asia/Tehran with Jalali formatting.
- Do not suppress critical stock or payment errors to make a page appear successful.

## Verification
- `composer check` runs Pint and the PHPUnit suite. `npm run test:ui` tests chart presentation logic. SMS/auth tests must use HTTP fakes; never send a real SMS in automated tests.
- `npm run build` must pass after asset changes.
- Feature tests use an isolated in-memory SQLite database, never the local working database.
- Test a new behavior before implementing it; include authorization and disabled-module coverage.
- Browser-check responsive layouts and interactions; honor reduced-motion preferences.

## Running
- `composer dev` starts the local server on 127.0.0.1:8017, a queue worker, and Vite. Login is `/login`, shared management entry is `/workspace`, ERP is `/panel`, and website admin is `/site-admin`.
- For XAMPP/Laragon Apache, document root must be this repository's `public/` folder. See `docs/local-development.md`.


## Current customer UI & five-accent design (2026-11-10)

Use `docs/customers-360.md` for the reviewed customer directory, profile, demo-only seeding guard and semantic five-accent palette. Preserve customer IDs, historical Sales/Crm relationships, and module/permission gates. Never run `DemoRetailSeeder` against the main database. The V4 panel remains light-only; Storefront is independently styled.

## Catalog V2 (2026-11-11)

The approved Catalog V2 visual contract and module behavior are documented in `docs/catalog-v2.md`. Numeric-only *new* SKUs, backward-compatible historic SKU edits, grouped catalog rows, server-filtered incremental no-pagination list and a single document scroll are deliberate. Catalog never directly changes Inventory stock. Keep related tests green.

## Persian validation and error feedback (2026-11-11)

All public-facing validation messages use local `lang/fa/validation.php`, field labels, and Persian HTTP fallback views. For new forms map array keys to Persian names; no technical or English exception text in UI. See `docs/persian-feedback.md`. Production stays `APP_DEBUG=false` and must keep original exceptions logged.

## Catalog auto SKU convention (2026-11-11)

All NEW product/group codes are allocated server-side on SAVE by category: 3-digit stable category prefix + 6-digit sequence; variant SKUs append 2 digits. No random, user-entered, or client-controlled new codes. Allocation and insert must share a DB transaction and lock the category counter. Historical codes stay unchanged on edit. See docs/catalog-v2.md and tests/Feature/CatalogAutomaticSkuTest.php.

## Legacy demo SKU & barcode repair (2026-11-11)

Historical product IDs and invoice SKU snapshots are immutable. Only identifiable, unpublished fixture demo products can be renumbered through the guarded local-only `vira:catalog:repair-codes --apply`; keep their former code in `catalog_code_aliases` and update demo import alias resolution. Existing real/unknown SKUs and non-empty barcodes remain unchanged. New/missing barcodes use a private-use EAN-13 prefix `20`, not a global GS1 GTIN. Preview by default; require consistent SQLite backup before apply. See docs/catalog-v2.md.

## Catalog images and uploads (2026-11-11)

Catalog product/group media on public local disk must use same-origin /storage/ URLs (not APP_URL-generated absolute URLs) so local port changes cannot break product images. Allow validated JPEG/PNG/WebP/GIF up to 5120 KiB; never accept SVG. Temporary browser previews use object URLs, released when discarded. Missing local files must not produce broken image elements. Keep tests/Feature/CatalogImageDeliveryTest.php green and document storage:link plus PHP upload_max_filesize/post_max_size setup in docs/local-development.md.


## Product workspace naming and staged delivery (2026-11-11)

- The user-facing panel name for Catalog is کالاهای نرم‌افزار. Keep internal module key Catalog, route compatibility and historical references unchanged; do not show «کاتالوگ» in product UI labels.
- The Catalog sidebar entry is an accordion with real child destinations. Do not add active links for unfinished pages.
- The product directory supports table/grid presentation over the same server-filtered query, incremental loading and whole-document vertical scrolling. CSV export is a management-only action and exports every sellable SKU, including each variant as its own row.
- Subsequent phases: hierarchical categories with safe legacy backfill; price history and previewed bulk adjustments; spreadsheet import/export with row validation; cross-module read-only stock and transaction tabs. Catalog must never mutate Inventory balances.


## Public storefront and preserved Vira landing (2026-11-27)

- The root route / is now the customer-facing storefront. The product/marketing landing page and owner copy are preserved at /vira (vira.landing), per the latest user decision.
- Keep storefront.home for the public store root. Published products remain under /shop and /shop/{id}; use the original theme when installed, with a real catalog fallback.
- The preserved /vira landing must link «ورود به پنل مدیریت» to the real Fortify login route. Do not create a public management route or a fake login flow.
- Preserve the existing owner-managed Hero, Features and CTA section settings. Update only the previous built-in default copy; never overwrite custom owner copy.
- The landing uses the locally bundled Vazir font and its own scoped stylesheet. Keep responsive behavior, keyboard focus and reduced-motion support.
- Do not show fabricated sales/customer/product metrics in the dashboard preview. Online checkout is not implemented and must not be advertised as active.
- Optional Jahesh sales contact is configured with `VIRA_SALES_PHONE` / `config('vira.sales_phone')`. Do not expose a business customer's phone or Laravel's placeholder mail address as Jahesh contact information.


## UI/UX Pro Max design workflow (owner request, 2026-11-27)

- Use the installed `ui-ux-pro-max` skill for UI/UX design and implementation work. Read its SKILL.md and query the relevant local guidance before making design decisions; use the detected Laravel/Blade/Livewire stack and RTL guidance.
- Source: https://github.com/nextlevelbuilder/ui-ux-pro-max-skill . Installation is environment-local; do not vendor the skill or its data into application assets.
- Skill output is advisory. User decisions, repository access boundaries and approved Vira design take precedence: local Vazir, Persian RTL, one light theme, navy primary actions, fixed blue-gray frame and existing section accents. Never add dark-mode/palette selectors or replace the brand automatically.
- For each requested screen, complete the coherent design and working interactions together, then verify desktop/mobile, keyboard focus, empty/loading/error states and permission/module visibility. Avoid fragmenting a single approved screen into cosmetic micro-phases.
- Demo-only work must stay explicitly labeled and isolated from production customer data; do not turn an approved mockup into live functionality without implementing the real authorization and data contracts.
