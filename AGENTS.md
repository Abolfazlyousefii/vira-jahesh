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
- `composer dev` starts the local server on 127.0.0.1:8000, a queue worker, and Vite. Login is `/login`, shared management entry is `/workspace`, ERP is `/panel`, and website admin is `/site-admin`.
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

- The user-facing panel name for Catalog is کالاهای انبار (2026-12-11 UI polish). Keep internal module key Catalog, route compatibility and historical references unchanged; do not show «کاتالوگ» in product UI labels.
- Catalog destinations belong under the shared انبار و لجستیک navigation group; do not restore a duplicate Catalog group. Do not add active links for unfinished pages.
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

## Invoice composer V3 and conditional sales (2026-12-11)

- `/panel/sales/create` is now the one-page V3 composer with an isolated bulk-variant draft, atomic group replacement and validated TSV paste. Keep the existing 100 invoice-line cap; 80 variants is a tested scenario, not a product limit. See docs/invoice-workspace.fa.md.
- Direct Sales supports `terms` with a named customer, required terms note, zero initial received_toman and full balance. Cash/card still mean fully received manual payment; POS remains cash/card. Historical null received_toman falls back to the original total. Preserve display/export/print consistency and request idempotency.
- Subsequent collections, cheques, instalments and accounting remain unimplemented. Reject returns of terms invoices server-side until debt-adjustment semantics exist; never record a cash refund for unreceived money. Do not roll back to paid-only code after terms invoices exist.
- Quick customer creation belongs to Customers and requires customers.manage; duplicate mobiles select only a visible existing identity. Variant selection must not mutate stock before final RecordSale.
- The project has provinces, not a complete city dataset: suggest visible registered cities with free text, never promote demo cities to national reference data. Do not commit browser QA databases or credentials.


## Sales reporting dashboard (2026-12-11)

- `/panel/reports` uses SalesDashboardPage and the approved four-tab dashboard inside the existing ERP shell. See `docs/sales-dashboard.fa.md` for current metric and source contracts.
- Every dashboard query/detail/export/print and filter option must use Core SalesReportAccess; owner has installation-wide access, active managers only self plus recursive actual manager_id descendants, other employees only self. Explicit non-employee module grants retain the legacy policy. Do not infer global manager access from job title.
- Reporting is by current assigned_employee_id and current organization structure, explicitly labeled. New invoice issuance snapshots exist from commerce phase three; they do not reconstruct legacy history or change current-scope reporting. Historical-team reporting, branch entitlements and tenancy do not exist. Do not imply historical isolation from current relationships.
- Only initial cash/card receipts at sale creation exist; terms have zero received. Cheque/later collection/allocation ledgers and independent refund dates are unavailable. Keep their unavailable states honest; never fabricate financial events to fill demo charts.
- Quantity units remain separate. Name/SKU/price amounts use invoice snapshots, while current Catalog supplies unit/group/attributes. Reports never change stock or post financial operations.

## Commerce access and customer identity phase one (2026-12-11)

- Core SalesResponsibilityAccess is the shared current employee/user scope; SalesReportAccess delegates to it. Active owners are global; active managers are self plus recursive actual descendants; other active employees are self; inactive employee profiles have an empty scope. Explicit legacy grants without an employee profile retain their prior installation-wide contract. No cross-request/user scope cache.
- Customer identity visibility never grants all of that customer's transactions. Profile totals, history, receipts, yearly charts, favorites, list purchase/follow-up filters and dashboard widgets must scope their own records. Crm uses the independent current assignee plus customer scope, with a narrowly scoped explicit task-access grant for delegated/retained tasks; see phase two below.
- Transfer mutations require customers.manage for customer transfers or sales.manage plus sales.view for invoice transfers, in addition to the existing owner/sales-manager eligibility. Source, destination and selected records are server-scoped. Unassigned sources are global-only; scoped staff can originate records owned by themselves, including managers. Whole-document archive/print/attachment access uses the same destination-or-all-sources boundary. See docs/commerce-phase1.fa.md.
- SaveCustomer owns identity writes for the directory, profile and invoice quick-add. Normalize mobiles with IranianMobile, keep DB uniqueness, map known unique collisions to generic Persian feedback, and never disclose hidden duplicates. New records made by active employees are assigned to that employee so they remain visible; never infer or backfill historical assignments.


## Commerce follow-up and transfer phase two (2026-12-11)

- FollowUp.user_id is the immutable author; assigned_user_id owns the current queue. Use SaveFollowUp/CompleteFollowUp and FollowUp::visible for all task reads/writes. Do not restore author-based queue or reminder filters. See docs/commerce-phase2.fa.md.
- Creation requires a stable UUID; Livewire tokens and edit/completion versions are Locked. Preserve uniqueness, payload-conflict checks, customer-before-task transaction locks, atomic result/next-action creation and unique parent task relation. Never overwrite completed tasks or switch an existing task to another customer.
- Customer transfer with open tasks requires explicit transfer/retain policy, active authorized recipients and CRM management rights. Frozen or outside-team tasks must block transfer with Persian feedback, never be silently orphaned. Completed tasks and past invoices are unchanged.
- Retained/delegated task access grants only that task, its history and basic customer contact in CRM. It never grants CustomerDirectory, customer identity writes or financial records. History is permission-scoped, incremental, and starts at upgrade time; never manufacture historical outcomes/events.
- Transfer UI uses a stable request UUID; preserve repeated-document recovery and private attachment fingerprints/cleanup. Unkeyed legacy internal transfers still reject stale source/destination; new retry-safe callers must send a stable key.
- Phase three is completed below; subsequent milestones are phases four and five. Full collection/cheque/accounting/reservation/tenant/subscription engines remain future scope.

## Commerce invoice integration phase three (2026-12-11)

- Customer profile and modal link to panel.sales.create with the customer query. InvoiceWorkspace must resolve that context through CustomerDirectory on the server; a URL never grants customer access. Gate links and mutations by Sales availability and sales.view/manage. CRM remains optional.
- RecordSale accepts an optional seller employee ID after details. InvoiceSellerDirectory restricts it to the current Core employee scope, an active employee/account and panel.access plus sales.manage (POS uses pos.manage and stays self-only). Preserve default self/no-profile legacy behavior; reject inactive actor profiles.
- Sale.user_id remains the immutable issuer. assigned_employee_id is the current responsibility used by reports. issuance_attribution is a server-created, application-immutable snapshot of seller/unit/manager-chain at issuance for NEW invoices only; do not backfill unknown legacy history from today's chart. Transfers may change current responsibility only.
- Preserve request UUID/hash idempotency including explicit seller selection, exact money, atomic stock effects, V3 grouped variants/TSV/terms and the 100-line cap. No payment ledger, cheque, reservation or financial-approval engine is added here.
- Use Sale::invoiceNumberFor/idForInvoiceNumber for visible invoice numbers and lookups; keep physical IDs in routes, wire keys, relations and internal event identifiers. The archive's existing invoiceSellerId still means issuer user ID; never reinterpret it as an employee ID. See docs/commerce-phase3.fa.md. Phase four is completed below; next is commerce phase five acceptance.

## Commerce shared presentation phase four (2026-12-11)

- Use the shared commerce heading/badge/loading/unavailable Blade components and resources/css/commerce-presentation.css for the five commerce workspaces. Scope presentation under .v4-app .commerce-surface; never restyle Storefront/WebsiteAdmin with this layer. Preserve the approved V3 composer and four report tabs/chart geometry and eight series colors.
- Keep navy primary actions, visible focus, meaningful success/warning/error text plus color, readable labels and touch controls. Do not equate an unavailable finance source with zero recorded activity. Read-only empty states must not direct users to unauthorized writes.
- Native commerce dialogs carry data-commerce-dialog. commerceDialog captures/restores a connected opener; preserveCommerceDialogFocus prefers an invalid field, then a dialog error, then autofocus, then another control when a morph loses focus. Do not steal focus while typing inside the dialog. Keep Tab wrapping, Escape and reduced-motion behavior.
- Customer filters are a native dialog, not the former overlay/popover. Closing report date range also closes its calendar; keep selected calendar-day text white on navy. Calendar data adapters remain separate; this is not a new finance/date domain engine. See docs/commerce-phase4.fa.md. Next milestone: phase five acceptance and handoff.

## ERP mobile shell repair (2026-12-11)

- Use panelNavigation and the shared header search rather than a second mobile navigation data source. Keep all destinations/actions permission and module filtered on the server. Mobile workspace switching lives in the account menu; the desktop shortcut remains.
- Preserve the 920px drawer/header breakpoint, touch controls, focus trapping/restoration, inert background, scroll locking and reduced motion. Scope responsive adaptations in resources/css/vira-mobile.css to ERP only. Do not equate no document overflow with usable mobile UX; inspect density, controls, forms and local table scrolling. See docs/mobile-responsive-repair.fa.md.


## Products workspace handoff (2026-12-11)

- Current contract: `docs/products-workspace-handoff.fa.md`, superseding the historical inline editor and 50-variant limit in Catalog V2. Independent create/edit/copy and operation routes, four editor sections, a compact sticky toolbar and shared server-filtered SKU query are deliberate.
- ProductGroup/Product IDs, historic SKUs/barcodes and invoice snapshots stay immutable. Up to 99 allocated two-digit variant suffixes are supported; 80 are tested. Price null is unknown, not zero. MPN and external checksum-validated GTIN are separate from internal EAN-13.
- Inventory owns blocked quantities and balance versions. Free stock is physical minus blocked; reservations are not implemented. Count/transfer/block operations use ProductStockOperation and StockLedger with atomic multi-line posting and durable request hashes. Never bypass these through Catalog or direct balance writes.
- Sellability is checked again by ProductDirectory at final Sales/POS posting. Parent activation must preserve an independently stopped variant. Status changes require reasons and audit history. Catalog remains usable when Inventory is disabled.

## Warehouse goods UI polish (2026-12-11)

- The current visible Catalog directory name is «کالاهای انبار», including the sidebar, global navigation search, browser title and print heading. Routes/model/module keys remain unchanged. See `docs/products-ui-polish.fa.md`.
- Keep the compact sticky toolbar and mobile cards over the same streamed server query. Search retains the input/focus and previous result geometry while clearly busy; do not hide the whole result region or load further chunks during search.
- Quick view has a stable component key and immutable Reactive parent warehouse/context props (do not combine Locked with Reactive context updates). It opens via `catalog-quick-open`, closes on Escape even inside search, and restores the opener. Forms stay on independent routes.
- Cursor search rank in variant mode must be projected through a derived table before cursor comparison; never compare a parameterized CASE as a quoted column. Preserve exact-identifier priority and the regression in ProductUiPolishTest.

## Product inventory profile (2026-12-12)

- Keep inventory details inside the Catalog product drawer: warehouse breakdown, variants and real ledger history; do not build a parallel stock directory. See docs/products-inventory-profile.fa.md and the next-stage docs/warehouse-documents-plan.fa.md.
- The drawer clearly distinguishes whole family/exact SKU and selected/all warehouses. Never add unlike units together. Inventory owns stock reads; module/permission absence hides inventory, never fabricates zero.
- Preserve guarded family membership, immutable selected IDs, Reactive parent context, twenty-row variant presentation and independently paged fifteen-event ledger. Search covers the entire bounded family, not only visible rows. Warehouse grants remain installation-wide; per-employee warehouse assignment is not implemented.
# Shared ERP printing (2026-12-12)

- Existing ERP print views use `x-layouts.print` and the independent `resources/css/vira-print.css` Vite entry. Do not load panel/mobile styles into print documents. Keep monochrome A4, Tehran/Jalali dates, repeated table headers and exact historical invoice amounts/attribution. See docs/print-presentation.fa.md.
- Sales/POS receipt print links must use `panel.sales.print` and its existing server authorization. Reports/lists retain their own filtered/scoped queries. Label printing retains physical dimensions and barcode quiet zones; do not apply document letterheads to labels. The original-shop sidecar is outside this print layer.

## Warehouse workspace (2026-12-12)

- `/panel/inventory` is now the approved warehouses/types card workspace, and `/panel/inventory/documents` the unified real archive. See docs/warehouse-workspace.fa.md; the prior warehouse plan is historical. Keep stock details inside the Catalog product profile.
- SaveWarehouseDocument persists versioned multi-SKU drafts with no stock effect; final posting calls RecordStockDocument/StockLedger atomically for all lines with stable product locks, token/hash retry protection and rechecked free stock. Showroom is an immediate transfer to a real warehouse. New snapshots include unit/variant; legacy unknown units stay unknown.
- Preserve legacy stock documents without replay or speculative grouping. Linked child documents must not duplicate new headers in the archive. New documents use WH- numbers, old single-SKU records SD-.
- Every route/action/output rechecks Inventory and permissions. Draft edits require creator or owner plus inventory.manage. Warehouse access remains installation-wide. Personnel custody, reservations, staged transit, financial approval and document cancellation are not implemented. Sales returns must never restock twice.
