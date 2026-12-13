---
name: vira-ui-quality
description: Design, implement, polish, or review Vira ERP frontend screens and faithfully transfer approved HTML demos, screenshots, or Figma targets into the existing Persian RTL Laravel Blade/Livewire application. Use for layout, forms, data tables, dashboards, drawers, visual regressions, responsive UI, and UX acceptance. Not for backend-only changes or redesigning the public storefront.
---

# Vira UI quality workflow

## Outcome
Deliver a working screen that looks and behaves like the owner's approved visual reference, not merely a working backend with a generic table. The owner-approved target takes precedence over generic design advice. Keep the existing app shell and business behavior unless the task explicitly changes them. Never claim visual acceptance without rendering and comparing the implementation.

## 1. Ground the task
- Read the applicable `AGENTS.md`, the current local working tree and relevant product/design docs, especially `docs/panel-v4.md` if present. Inspect current Blade/Livewire views, scoped CSS, shared components, and actual routes. Do not discard unrelated local changes.
- Identify whether this is a NEW design or a FAITHFUL IMPLEMENTATION / POLISH of an approved design. For the latter, do not propose alternative designs or silently simplify the reference.
- Open the actual approved HTML/CSS/JS demo or supplied Figma frame and inspect its screenshots and key interactions. Use its source as a structural and stylistic reference. Use the actual named version, not an earlier or similarly named demo. If inaccessible, report the missing reference and do the safe, verifiable part only.
- Where available, use Product Design for design exploration or reference-to-UI work, `ui-ux-pro-max` for relevant UX guidance, and browser QA / Playwright for verification. Check availability first. Do not pretend a skill or tool ran. These are complementary, not reasons to replace the approved design.
- Read `references/visual-contract.md` for the shared visual conventions. Read `references/acceptance.md` for the release gate.

## 2. Capture the target
Before editing, record the reference file/version, destination route, viewport, important visible sections, and acceptance states. When browser access is available capture the reference and the current application at matching viewport dimensions. Compare the content region inside the app shell; do not compare browser chrome or unrelated fixtures. Identify differences in actual geometry, color, typography, table density, alignment, icons, controls, and empty/loading/error states. If the owner has approved an HTML demo, it is the design contract; do not create a replacement concept.

## 3. Implement the whole experience
- Preserve Laravel, Blade, Livewire, Alpine and Vite. Do not replace with React or introduce a new UI framework just to copy a prototype. Reuse shared components only when they can reproduce the target; otherwise improve/create a scoped reusable presentation variant without regressing other pages.
- Extract or reuse design tokens and components (type, spacing, surface, border, accent, status, focus); migrate visual CSS selectively. Do not copy demo localStorage, fixture data, fake actions, synthetic permissions or fake stock/financial values into production.
- Reproduce the reference hierarchy and layout first, then connect it to existing server queries/actions and authorized data. Preserve identity, historical documents, stock/payment invariants, module visibility and validation. A hidden button is not authorization.
- Use targeted loading feedback, not full-page reloads for live controls. Search, filters, incremental loading and selected state must be coherent. Preserve scroll/focus when returning from details or edit. All visible controls must be usable; do not invent inactive feature links.
- Treat a complete approved screen as one coherent deliverable. Do not split it into cosmetic micro-phases or call minor color changes a finished redesign.

## 4. Render, compare, fix
Use an actual browser connected to an isolated local/test environment. At minimum inspect desktop and mobile, and use the viewport/state matrix in `references/acceptance.md`. Capture screenshots of reference and implementation at matching scale, shell and content state. Look at them side by side, inspect computed styles if needed, list concrete visual differences, fix them and capture again. Check sticky boundaries, RTL alignment, truncation, long names, numeric formatting, scrolling, focus, contrast and click/keyboard behavior. Check console errors. If available, use Playwright tests and approved screenshot baselines with deterministic test data; never update a baseline just to hide a regression. The first generated screenshot is not an approved baseline.

## 5. Verify behavior and report
Run the applicable repository checks (normally `composer check`, `npm run test:ui`, `npm run build`), relevant feature tests and browser user journeys. Tests and fixtures must use an isolated database, never real customer data or destructive migrations. Follow repository guidance for backup/authorization if a migration is explicitly in scope. For visual-only work avoid unnecessary migrations or domain changes.

Return the actual route, reference version, files changed, before/after screenshots, comparison findings and fixes, test commands and results, remaining differences, and blockers. Use separate statuses for functionality and visual fidelity. If the browser or reference is unavailable, state **Visual QA: blocked**; do not call the visual work complete merely because tests/build passed. Do not infer user approval or production readiness from a passing comparison.
