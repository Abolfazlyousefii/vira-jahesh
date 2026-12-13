# Visual & interaction acceptance gate

## Evidence matrix
Use matching browser/OS/font/viewport/scale and deterministic fixtures where feasible. Note differences due to shell, data, or font rendering. Capture at least a desktop (1440px) and mobile (390px) comparison; additionally inspect 320px, 768px and 1024px when the layout changes. For approved references without mobile design, verify the responsive behavior rather than claiming exact mobile visual parity.

| State | Evidence |
|---|---|
| Default populated screen | Reference and implemented screenshot, matching content state |
| Search / filtered results | Working live search, clear filters, count consistency |
| Long content / large set | Long Persian name, 80 variants if relevant, scroll/sticky behavior |
| Form or drawer | Open, keyboard navigation, validation, cancel, save, focus restore |
| Empty / loading / error | Real state feedback; no false zero or false success |
| Mobile / tablet | No unintended document-level horizontal overflow, no overlapped controls |
| Authorized / restricted | Server rejects unauthorized actions and data; interface reflects access |
| Export if in scope | All authorized filtered results, not just loaded rows; actual output verified |

## Suggested review checklist
1. Compare layout geometry, page/header height, column allocation, typography weights, row spacing, colors and action hierarchy. Identify and resolve meaningful differences from the approved demo.
2. Compare interactions and state behavior. A working-looking control is not proof of functionality.
3. Inspect keyboard navigation, focus visibility, target sizes, contrast, long labels and RTL direction. Automated accessibility tools help but do not replace manual review.
4. Check actual responsive rendering and browser console. Capture evidence after fixes; do not treat starting a server as verification.
5. Run relevant project tests/build. Use deterministic fixture data and an isolated test database. Do not commit credentials, real customer screenshots or private data.
6. In Playwright, maintain approved implementation baselines separately from mockup comparison. `toHaveScreenshot()` can detect later regressions but cannot independently judge design quality or determine user approval. Document and review intentional baseline changes.

## Report template
- Page/route:
- Approved reference/version:
- Before screenshot(s):
- After screenshot(s):
- Viewport(s), browser, data fixture:
- Significant differences found and corrected:
- Remaining differences and rationale:
- Interaction and authorization checks:
- Test/build commands actually executed and results:
- Visual QA: passed against reference / differences remaining / blocked
- Functional QA: passed in tested scope / failed / blocked
- Limitations and owner review needed:

Visual QA passing means the comparison was performed and material deviations in the tested scope were resolved. It is not a guarantee of pixel identity on all machines, security certification or owner approval.
