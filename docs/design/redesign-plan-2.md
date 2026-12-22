# UI redesign 2 — C0 implementation plan

18 December 2026 · source baseline `55a87fd` · branch `codex/ui-redesign-2`

[62-screen audit and acceptance checks](redesign-audit-2.md) · [Capability decisions](redesign-gaps.md#c0-dependencies) · [Build and evidence](../progress/ui-redesign-2.md)

## What to do first

Start with **C1 shared tokens**. The most frequent discrepancy is cumulative spacing from headings, filters and record context. Fixing these separately in dozens of views risks conflicting overrides. Compare Workspace (01), Tickets (08), Work (09), Sign-in (27), Share feedback (31) and Mobile ticket (61) before migrating the rest. These examples exercise the staff shell, a dense list, two record widths and both public layouts.

The audit found 41 alignment tasks, 12 evidence gaps and 9 partial dependencies. Existing screens cover the product areas described as unbuilt in the brief. Preserve working behaviour, especially the compact tablet login, branch switcher, global search, real custom roles and protected administrator. Target one visually dominant action for each permitted state. The available action may differ from the sample.

The roadmap follows the reviewed C0–C19 sequence. The source brief uses different batch numbers. Use the screen IDs in the audit as the stable cross-reference.

## Sequence and completion conditions

| Batch | Depends on | Work and exit criterion |
|---|---|---|
| C1 · Tokens | C0 | Inventory literal colours, duplicate CSS and typography overrides across staff, auth and portal. Consolidate in staff-theme, staff-shell and entry styles. Preserve allowed organisation branding. Check focus, contrast and reduced motion on the six examples. |
| C2 · Components | C1 | Inventory existing controls before adding components. Standardise field labels, tab behaviour, table states, cards, chips, alerts and dialog focus. Demonstrate disabled explanations, validation, loading and denied states in the existing gallery. |
| C3 · Shell and 48 | C2 | Consolidate dates, references, counts, search and notices. Test 1024 and 768 breakpoint boundaries, branch changes and keyboard open, Escape and return. Validate staff permissions independently of hidden links. |
| C4 · 27–30 | C2 | Preserve Fortify flows, recovery codes and compact login. Test generic errors, throttling and keyboard access. No auth policy changes. |
| C5 · 31–38 | C2 | Exercise anonymous and identified routes from submission to response. Require synthetic end-to-end evidence for supported paths beyond intercepted visual states. Check consent, OTP, identical unknown reference responses and customer isolation. |
| C6 · 62 | C5 | Fit long Tamil text and confirm font coverage, translation keys and fallback. Record native reviewer acceptance before enabling new copy at launch. |
| C7 · 01–03, 26 | C3 | Validate scoped counts, denominators and role switching. Provide populated fixtures for individual and grouped notices, including duplicate ticket references. |
| C8 · 04–06 | C3, C7 | Align list and preview layouts. Exercise correction, absent confidence, channel generation, paging and restricted access. |
| C9 · 07–11 | C3 | Establish a single ticket header and action hierarchy. Test pinned workflows, evidence, notes, dependencies, assignment and the deadline rail with more than one role. |
| C10 · 39–41 | C8, C9 | Align both creation forms and assignment drawer. Check the three dialog variants individually, including required reasons and safe cancellation of destructive actions. |
| C11 · 42–44, 56–57 | C9, C10 | Separate closure, response approval and customer validation. Match six board columns to the same scoped ticket IDs as the list. Test due-soon boundaries. Keep unsupported operations unavailable. |
| C12 · 12–18 | C3, C7 | Reconcile totals, report filters, UTC windows, chart table equivalence, builder preview and schedule states. Test export denial. Do not deliver reports during QA. |
| C13 · 19–25 | C2, C3, C10 | Exercise staff Manage, protected roles, assistant scope, published policy versions, health, revocation and template preview. Use synthetic integrations without activation. |
| C14 · 45–47 | C11, C13 | Agree eleven-step setup mapping. Verify each step can resume from saved settings. Test policy targets and improvement review using actual fixture responses. |
| C15 · 49–55 | C13, C14 | Align organisation, taxonomy, operational and recognition views. Test keyboard tree, permitted record links and human review. Keep policy and deletion actions read-only where contracts are missing. |
| C16 · 58–59 | C13 | Validate custom roles across organisation, branch and department scopes, including direct server denial. Check preferences, sessions and MFA for verified and unverified accounts. |
| C17 · 60–61 | C3, C7, C9, C10 | Finish mobile bottom navigation and single-column layouts. Check safe areas, visible focus, 44 px targets and Add note without obscuring workflow actions. |
| C18 · Responsive review | C4–C17 | Produce 186 primary comparisons across 1440, 768 and 390 px plus separate composite and state examples. No horizontal page overflow. Keep wide tables locally scrollable with keyboard access. |
| C19 · Release review | C18 | Resolve or explicitly accept remaining gaps. Check permissions, accessibility, privacy, assets and performance. Verify local Laravel PostgreSQL connection before serving, then compare served bundle hashes and smoke-test login. External release is separate. |

## Constraints and decisions

- Use the current Vue, TypeScript and Vite stack. Reuse the bundled Inter, Tamil fonts and icon component. No new runtime dependency proposed. A dev-only axe-core check is optional pending approval. Manual keyboard and contrast checks remain required.
- Preserve the accessible sidebar label correction documented in [prior evidence](../progress/ui-redesign.md). The raw reference token measured 4.08:1 against ink. The adjusted label measured 4.93:1. Recheck computed contrast after token changes. Require 4.5:1 for normal text and 3:1 for controls.
- Prefer **Branch** for display copy pending terminology approval. Do not rename API fields or permissions. Confirm whether sidebar badges should all count open work before changing today's mixed scoped measures.
- Use real password and timeout settings for help text. Keep errors neutral when settings are unavailable. Use the organisation time zone only when supplied. Label explicit UTC periods.
- Keep Google disabled. Obtain channel publication rules and a contact-attempt policy before adding outbound or closure actions. Do not assume an attempt count. Keep recognition free of rankings.
- Work within existing permissions and contracts. New server operations require a separately scoped decision, authorisation design, isolation tests and OpenAPI changes. Do not substitute local state for persistence.
- No resets, reseeds or schema changes to the existing preview. Use private disposable PostgreSQL with synthetic English and Tamil data for tests. Hosted MySQL remains outside the local work. No push, PR, merge, external message or deployment is scheduled by this plan.

## Evidence required from implementation

For each changed screen record commit, reference ID, route, role, scope, fixture state, viewport, result and follow-up. Capture an administrator, a permitted non-admin and a restricted user where applicable. Include cross-branch, cross-department and cross-customer negative checks. Keep sensitive fields masked and real customer data out of artifacts. For composite artboards compare each overlay independently.

Run `npm run typecheck`, `npm test`, `npm run build` and targeted Playwright checks with isolated fixtures. Check no external page-load requests, lazy route chunks and the main gzip budget. Visually inspect at reference size and at the other widths. When no alternate reference exists, judge reflow and usability without claiming an exact visual match. After two visual passes record residual findings instead of silently accepting them. Use Matched, Minor differences, Needs revision or Backend blocked only after verification.
