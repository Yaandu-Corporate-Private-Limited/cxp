# UI redesign 2 — verification log

## C0 · 18 December 2026

Source `55a87fd` on the isolated console checkout. Documentation branch `codex/ui-redesign-2`. [Plan](../design/redesign-plan-2.md) · [Screen inventory](../design/redesign-audit-2.md) · [Dependencies](../design/redesign-gaps.md#c0-dependencies)

- Inspected repository instructions, Git status, Vue router, screen owners, API callers, Laravel routes, the consolidated brief and [previous capture notes](../qa/console-reference-review.md). The primary checkout contained unrelated edits and was left alone.
- Used Python zipfile and SHA-256 to reconcile the supplied PNG ZIP with the previous reference cache. 62 unique archive members mapped once. 58 cache files were byte-identical. PNG decoding confirmed small pixel differences on 10, 11, 17 and 43 at unchanged dimensions. Used the original archive versions for those comparisons. The earlier viewer retains its cached copies.
- Compared the 62 originals and existing masked synthetic app captures in paired contact sheets. The review covers visual hierarchy and source contracts. It does not imply a fresh browser run or pixel sign-off. The earlier portal and improvement detail used intercepted responses. Some staff lists were empty. Composite examples on 40, 41 and 48 need separate interaction checks.
- Checked the generated inventory for consecutive screen IDs, linked Vue owners, registered route bases, primary classification and batch assignment. 41 Align, 12 Verify and 9 Dependency. All 62 have an existing equivalent or partial implementation.

### Production bundle baseline

Ran `npm run build -- --outDir /tmp/yaandu-c0/build` outside the served build directory. Vite reported that it would not empty the external output directory. Build succeeded.

| Output | Size | Vite gzip |
|---|---:|---:|
| main-DXfGykKh.js | 112.57 kB | 43.28 kB |
| main-j-gqpPmh.css | 102.92 kB | 20.76 kB |
| Workspace-BocwC4uh.js | 56.59 kB | 17.29 kB |
| Casework-GS_pemBN.js | 71.35 kB | 18.89 kB |

The [existing ceiling](ui-redesign.md) is 158.286 kB gzip for main JavaScript. The entry chunk is below that ceiling. Routes use dynamic imports. This comparison excludes lazy chunks, fonts and other initial network costs. No dependency was added.

C0 made documentation changes only. No fresh Playwright, Vitest, typecheck, API mutation, database test, deployment or hosted CI run. C1 starts with computed style measurements on screens 01, 08, 09, 27, 31 and 61.

## C1 · 18 December 2026

Centralised palette, typography, shared spacing, layout dimensions, focus, shadows, radii and transition durations in [staff-theme.css](../../resources/css/staff-theme.css). Removed competing root palettes and unused decorative login styles. Retained scoped brand preferences. No backend, API, dependency or database schema changes.

### Representative comparisons

Used the seven matching original ZIP images and masked synthetic captures. The first six are the C1 set. Captured before, candidate and final states at 1440, 768 and 390 px. The supplied design width is the visual reference. Other widths check reflow. Grey masks and fixture differences prevent pixel equality claims.

| ID | Observed in final Chromium check | Remaining work |
|---|---|---|
| 01 | Desktop header 60 px, heading 24 px at 650, KPI 32 px, card inset 18 px. | Empty deadline queue and role-specific rows differ. Revisit with populated data in C7. |
| 08 | Shared heading, control borders, card corners and responsive table padding. | Queue filters and selected-row toolbar differ. Keep bulk assignment subject to the C0 dependency. |
| 09 | Workflow, action card and deadline rail use shared surfaces. | Extra context and workflow actions differ from the reference state. C9 owns hierarchy. |
| 27 | Inter split layout at 1440, compact card at 768 and 390. Email receives the first Tab with an indigo 2 px outline and 2 px offset. | Continue MFA, error and password-state review in C4. |
| 31 | Portal base increased from 15 to 16 px. Rating uses outlined and filled stars. Tighter spacing brings Continue inside the 390 × 900 reference frame. | Configured fields and attachment guidance differ. Form definition intercepted for visual QA. C5 covers submission. |
| 61 | Dark header, 44 px Add note and readable next step. | Test ticket awaits acceptance. Multiple prominent actions, extra tabs and bottom navigation remain for C9 and C17. |
| 60 | Additional mobile workspace check. Cards fit at phone width. | Extra actions and lower sections reflect existing features. C17 owns the mobile layout. |

### Checks run

- `npm run typecheck` passed. `npm test` passed 18 tests across four files including contrast pairs and palette checks on CSS and Vue styles. An initial raw CSS test import returned empty under Vitest. The test now reads source files directly.
- `npm run build -- --outDir /tmp/yaandu-c1/verified` passed. Vite reported main JavaScript 43.28 kB gzip and main CSS 20.39 kB gzip. Copied hashed assets first and switched the manifest last on the existing read-only preview mounts.
- Local temporary Chromium script compared computed styles with reduced motion enabled. All 21 final combinations had zero horizontal page overflow and no active animations at sampling time. This is a targeted check, not a full accessibility audit.
- `npm run test:e2e -- tests/browser/department-scope.spec.ts tests/browser/staff.spec.ts --grep 'department workspace|staff sign-in and recovery' --reporter=line` passed six tests at three widths on a separate disposable PostgreSQL cluster. Stopped the test server and cluster after verification.
- Local preview at http://localhost:8080/login passed the three-width login, first Tab, reduced motion and external request checks. Laravel PostgreSQL and sessions checks passed before deployment and again after QA shutdown. All 62 served JS and CSS assets matched the local manifest files byte for byte. No authenticated tests used the existing preview database.

## C2 · 18 December 2026

Reused the existing staff-ui controls, cards, chips, alerts and native dialog. Added a shared destructive confirmation for role and connection actions. Updated field errors, disabled explanations, tab variants, table selection, loading and access states. No API or schema changes.

- `npm run typecheck`, `npm test` (19 passed) and `npm run build -- --outDir /tmp/yaandu-c2/verified` passed.
- `YAANDU_BROWSER_OUTPUT=/tmp/yaandu-c2/gallery ./node_modules/.bin/playwright test --config tests/dev/playwright.config.ts --reporter=line` passed six checks.
- `npm run test:e2e -- tests/browser/department-scope.spec.ts tests/browser/staff.spec.ts --grep 'department workspace|staff sign-in and recovery' --reporter=line` passed six checks against the isolated synthetic PostgreSQL preview.
- Local capture script `node /tmp/yaandu-c2/check.cjs` covered ten views at 1440×900, 768×1024 and 390×844. Reviewed references 1, 8, 3, 18, 9, 39, 40 and 41 plus gallery states against 48. No page or dialog horizontal overflow observed. Escape restored assignment and revoke focus. Cancel received initial revoke focus. Revoke used simulated connection metadata with writes blocked.
- Corrected wrapping required markers, drawer footer styles and tablet card layout. Empty notice and schedule fixtures limit populated comparisons. Assignment retains eligible selects and required reason. Product forms include additional fields. Bulk assignment remains unavailable.
- Published verified assets then replaced the local manifest. After stopping synthetic services, `bash /tmp/cxvalidate` and `bash -e /tmp/cxassets` confirmed existing PostgreSQL connectivity and 63 matching scripts and styles. `node /tmp/yaandu-c1/live.cjs` verified localhost login layout and keyboard focus at all three widths.

## C3 · 18 December 2026

Shell and screen 48 share staff dates and short references, formatted navigation counts and notice updates. Branch selection scopes search. Role dashboard counts retain the existing all-permitted-branches scope. No API or database changes.

- Passed npm run typecheck, npm test (20 tests) and npm run build -- --outDir /tmp/c3/build --emptyOutDir.
- Ran node /tmp/c3/check.cjs in Chromium against synthetic PostgreSQL fixtures. Reviewed 33 captures against references 1 and 48 at 1440×900, 768×1024 and 390×844. Shell captures mask account and content. Overlay captures use intercepted results, empty, denied, failure and loading responses. Mark-all updates were simulated on the final pass. Search retains a visible scope, field label and submit button. The two overlays open separately and use inline state messages.
- Verified the 248px rail at 1025 and 1024, 64px rail at 1023, 769 and 768, hidden rail at 767, branch request parameter and reset, Ctrl/Cmd K and focus return. Corrected Escape clearing populated search before closing.
- Ran npm run test:e2e -- tests/browser/department-scope.spec.ts --reporter=line with YAANDU_SCOPE_FIXTURE=1. A rerun on 8099 failed authentication with the previous origin. Fresh isolated fixtures with matching origin on 8100 passed all three projects, including a direct staff API 403, scoped search, ticket and notice isolation and keyboard dismissal.
- Published assets and swapped the manifest locally. Ran bash /tmp/cxvalidate separately from test environment overrides, bash -e /tmp/cxassets and node /tmp/yaandu-c1/live.cjs. Confirmed existing PostgreSQL configuration, 63 matching scripts and styles, and login focus and layout at all widths. Stopped disposable services and confirmed HTTP 200 on localhost:8080/login.

## C4 · 18 December 2026

Screens 27–30 retain Fortify, conditional enterprise SSO and the existing password policy. Password confirmation has its own visibility control. Verification focuses the active input after a method change or rejected code. Password reset distinguishes a local mismatch from an invalid or expired link.

- Ran npm run typecheck, npm test (20 passed) and npm run build -- --outDir /tmp/c4/build --emptyOutDir. Published assets and swapped the local manifest.
- Ran npm run test:e2e -- tests/browser/staff.spec.ts --grep 'staff verification switches|staff sign-in and recovery' --reporter=line against the isolated preview. Six passed across desktop, tablet and mobile. The keyboard verification regression intercepts login and a rejected challenge.
- Local scripts node /tmp/c4/check.cjs and node /tmp/c4/throttle.cjs exercised synthetic Fortify sign-in, generic errors, rejected code, recovery sign-in, matching passwords, expired and valid tokens, redirect and no-referrer behaviour. Known and unknown recovery requests returned identical responses with in-memory mail. Request 11 returned 429 and retry passed after the wait.
- Reviewed 15 captures against PNG references 27–30 at 1440×900, 768×1024 and 390×844 including recovery mode. Checked Inter and compact layout through 820px, split from 821px. Kept codes and passwords out of captures. Screen 30 displays the actual minimum of 12 characters and confirmation match. The reference also suggests composition and reuse checks that the reset service does not enforce.
- Ran node /tmp/c4/live.cjs on the isolated preview. Leading-zero paste and simulated SSO visibility passed at all widths. SSO remained disabled locally. No external authentication or email delivery was attempted.
- Ran bash /tmp/cxvalidate, bash -e /tmp/cxassets and node /tmp/yaandu-c1/live.cjs. Existing PostgreSQL connection verified, 63 scripts and styles matched and deployed login passed at all three widths. Stopped disposable services and confirmed localhost:8080/login returned 200.

## C5 · 18 December 2026

For screens 31–38, retain configured intake questions, consent, private tracking and the existing customer decision values. Use email for identified access. Reopening accepts a reason and no attachment. To remove the distinction between missing and unknown references, return the same generic responses for both within the existing timebox. Keep the reference required in the client and OpenAPI request schema. No change to valid sign-in, access scope or session policy.

- Reviewed 27 masked captures against references 31–38 at 1440×900, 768×1024 and 390×844, including both receipts. The local script node /tmp/c5/check.cjs used intercepted synthetic responses. Verified consent blocking, oversized attachment rejection, long choices, star selection, OTP paste and correction, changed email, copy fallback, message retry with the same key, reason retention and sign-out. No horizontal overflow detected. Used a reduced 450px viewport to simulate keyboard space. Physical keyboards on mobile devices were not tested.
- Ran vendor/bin/phpunit tests/Feature/CustomerPortalTest.php tests/Feature/FeedbackIntakeTest.php tests/Feature/ResolutionTest.php against the disposable c5_features PostgreSQL database. All 21 tests passed with 394 assertions. Covered identified intake and tracking with separate in-memory email codes, expiry, throttling, confirmation without rating, anonymous access, generic rejection, cross-customer isolation, private projections and sign-out. Case creation and response release used fixtures.
- Ran bash /tmp/c5/runreal with QA_WIDTH set to each width. Real anonymous browser submissions, receipt tracking before and after a synthetic staff release, replies, confirmation at desktop, partial resolution at tablet, reopening at mobile and sign-out passed. Fixed a mismatched fixture encryption key and isolated the test cache per viewport after repeated runs triggered HTTP 429. Deployment limits remain unchanged.
- Passed npm run typecheck, npm test (20 tests), npm run build -- --outDir /tmp/c5/build --emptyOutDir and npm run test:e2e -- tests/browser/customer-decision.spec.ts --reporter=line (three passed). Updated the administrator workflow selectors and masking. The full administrator suite was not run.
- Published assets and replaced the local manifest. Verified the previous controller matched HEAD before docker cp into yaandu-cx-app-1. Checked PHP syntax and the deployed hash. This container-only controller change requires an image rebuild when recreating the app. Ran bash /tmp/cxvalidate and bash -e /tmp/cxassets. Existing PostgreSQL connectivity and 63 assets verified. Ran node /tmp/c5/live.cjs for read-only feedback and tracking checks across all widths. Both returned HTTP 200 after synthetic services stopped.

## C6 · 19 December 2026

Screen 62, public customer, /feedback → தமிழ். The existing Tamil wording is retained. The draft notice is limited to local loopback hosts. Native reviewer acceptance remains pending. Before launch, record reviewer, date, reviewed revision and approved changes here. No API, schema or authorisation changes.

- Two Chromium passes compared the mobile draft at 390×844 (780×1688 pixels) and checked reflow at 768×1024 and 1440×900. The final 15 captures cover configured feedback, attachment error, long text with English fallback, consent and masked receipt. No page overflow. The consent legend is intentionally screen-reader only. Chromium reported Noto Sans Tamil for the heading at each width. The bundled font checksum matches docs/design/font-provenance.md.
- **Needs revision before launch.** The form uses configured organisation branding, questions, rating, branch, attachment and consent steps. The reference shows a shorter form with a name field. No unsupported field was added. Browser file controls and native validation follow browser language. Missing strings and general server errors can appear in English. The tracking destination remains English.
- Passed npm run typecheck, npm test (22 tests) and npm run build -- --outDir /tmp/c6/build --emptyOutDir. Main JS gzip 43.29 kB. Ran npm run test:e2e -- tests/browser/tamil-feedback.spec.ts --reporter=line (3 passed) and local node /tmp/c6/check.cjs. Synthetic browser checks covered keyboard selection, switching languages, fallback, consent blocking, receipt focus and the tracking link.
- Ran node /tmp/c6/live.cjs. Anonymous Tamil submissions and private tracking succeeded through the disposable PostgreSQL app at all widths. The first mobile receipt check timed out and passed on a separate retry. No external page-load requests observed. Read-only checks on localhost:8080 passed at all widths. bash /tmp/cxvalidate and bash -e /tmp/cxassets verified the existing PostgreSQL connection and all 63 published scripts and styles. Stopped the temporary services and confirmed HTTP 200 on /feedback.

## C7 · 19 December 2026

Scope for 01–03 and 26 includes branch-scoped workspace data and dashboard presets. Use the existing reporting filters and permissions. Add optional branch_id to role dashboards and return a decision count for presets showing confirmations so both values share a period and access scope. Personal workflow notices cover the latest 50 accessible notices across branches. No expansion of reporting or ticket permissions.

- Compared 12 masked Chromium captures at 1440×900, 768×1024 and 390×844 against the four desktop references using node /tmp/c7/check.cjs. No horizontal page overflow or external requests observed in the final pass. Account details and feedback previews masked. Tablet and mobile assessed for reflow.
- 01 / · Minor differences. Selected synthetic branch had four open tickets, two overdue with two breached milestones each. The ring showed 50%. Unavailable priority splits are omitted. The workspace previews up to four unique reachable tickets from the first report page or recent notice candidates. Mobile retains assigned work shortcuts.
- 02 /dashboards · Minor differences. Verified the open selector, selected preset and switching from Executive management to Branch management. Metric descriptions use server definitions. Confirmation share is omitted for zero or absent decision totals. Confirmed and decided counts use identical access and period filters.
- 03 and 26 /workflow-notices · Minor differences. The supplied 03 image shows grouping. The audit calls for a separate List view, which shows one row per notice. By ticket groups the same feed and initially shows three per group. Verified 12 notices with 10 unread, 8 escalations, 4 reminders and 2 groups. Checked ticket links, expansion, read updates, focus restoration and bell synchronisation. Mark recent applies to unread items in the returned feed, including other tabs.
- Ran vendor/bin/phpunit tests/Feature/ReportingTest.php (10 tests, 330 assertions), vendor/bin/pint --test on the changed PHP files, npm run typecheck, npm test (23 passed), npm run build -- --outDir /tmp/c7/build --emptyOutDir (entry JS 43.28 kB gzip). Updated the reporting contract.
- In a fresh private PostgreSQL cxqa cluster, ran YAANDU_SCOPE_FIXTURE=1 php artisan db:seed --class='Tests\BrowserFixtures\SyntheticStaffSeeder' then php artisan db:seed --class='Tests\BrowserFixtures\WorkspaceSeeder'. The latter pins workflow cycles and targets the synthetic visual account. With YAANDU_TEST_URL pointing to the disposable localhost preview, ran YAANDU_WORKSPACE_FIXTURE=1 npm run test:e2e -- tests/browser/staff.spec.ts --grep 'workspace reconciles' --reporter=line (3 passed). Ran YAANDU_SCOPE_FIXTURE=1 npm run test:e2e -- tests/browser/department-scope.spec.ts --reporter=line (3 passed) for department restrictions and direct staff API denial. Use fresh accounts for repeat runs because recovery codes are single use.
- Deployment used bash /tmp/cxvalidate, verified controller hashes before and after docker cp, php -l and a manifest swap. bash -e /tmp/cxassets matched 63 files. node /tmp/yaandu-c1/live.cjs passed on localhost:8080 at three widths. Authenticated checks used synthetic previews only. Stopped temporary services and verified HTTP 200 for /login, /dashboards and /workflow-notices. Rebuild the app image from current source when recreating the container to retain the controller updates.

## C8 · 19 December 2026

Compared supplied staff redesign PNGs 04–06 with masked synthetic administrator captures in Chromium at 1440×900, 768×1024 and 390×844. The supplied images are desktop references. Tablet and mobile checks assessed reflow, focus, labels and document overflow. The local c8.html gallery includes full-page captures. No API or schema change.

- 04 /feedback-inbox · Minor differences. Compact search, filters and view switch above selected rows. Additional filters and Kanban take more space than the reference. Tablet keeps both columns and mobile places detail before the queue. Checked selected English and Tamil feedback, manual classification controls, high priority and source filtering. Simulated has_more for Next and Previous and confirmed unknown counts are omitted. This checks the controls, not distinct server pages.
- 05 /feedback-analysis · Minor differences. The queue shows reference, branch and review state because the projection lacks message excerpts and independent severity. Verified focus, acceptance, revision, saving a correction and the Reviewed tab. Removed confidence from one intercepted detail response and verified the technical disclosure was absent. Queued tab visibility was checked without a populated pending record.
- 06 /feedback-channels · Minor differences. Active count, status, per-channel actions, creation and cancellation. Tablet stacks fields within the form. Mobile places the form below the directory. Verified retention description, QR creation, download filename, draft reset and focus. Department executive saw no creation controls at any width. A department head's branch-wide POST returned 403 without creating a row.

Ran npm run typecheck, npm test (23 passed), npm run build -- --outDir /tmp/c8/build --emptyOutDir, git diff --check and vendor/bin/phpunit tests/Feature/FeedbackIntakeTest.php tests/Feature/FeedbackAnalysisTest.php (23 passed, 377 assertions). PHPUnit used c8_features on a private socket. Browser runs used SyntheticStaffSeeder with YAANDU_SCOPE_FIXTURE=1 in disposable PostgreSQL cxqa clusters. A different database name was rejected by the seeder guard. Kept the guard intact and used a fresh cluster.

Ran playwright test --config=/tmp/c8/final.config.ts tests/browser/feedback-redesign.spec.ts and tests/browser/department-scope.spec.ts separately against localhost port 8099. The temporary config used the repo's three viewports with webServer disabled. The first pass exposed a stale Montserrat assertion, updated to Inter. Tablet on the first layout and mobile on the final layout timed out at synthetic sign-in and passed on independent retries. Final results were three administrator and three department passes.

Local deployment used bash /tmp/c8/publish to copy assets before switching the manifest. bash /tmp/cxvalidate confirmed existing PostgreSQL and session configuration. bash -e /tmp/cxassets matched all 63 scripts and styles. The local login check passed at all three widths. All three routes returned HTTP 200 on port 8080. Authenticated workflows ran only on synthetic data. Stopped the disposable services and rechecked the local inbox (200).

## C9 · 19 December 2026

Compared Cases, Tickets list and Ticket detail Work, Evidence and Activity against the five matching PNGs in the supplied archive. Verified each reference byte-for-byte. Two Chromium passes used synthetic administrator accounts at 1440×900, 768×1024 and 390×844. The second pass stacks phone table fields. All 15 final captures had zero document overflow. The local c9.html gallery masks sensitive content. Desktop references guided responsive reflow. No API, database or operational configuration change.

- 07 /casework?view=cases · Minor differences. Compact filters and short references. Progress uses visible tickets in detail because the list lacks totals. Checked the owner and ticket link and simulated zero tickets, one of two resolved and both resolved.
- 08 /casework?view=tickets · Dependency. The API supports individual assignment. Omitted the reference bulk toolbar. A simulated partial page hid queue totals. Checked the ten eligible options, required reason and saving an individual assignment.
- 09 /casework?ticket=:ref · Work · Minor differences. Single header, one primary next action in the tested state and secondary mobile note action. Pinned workflow, two breached timers, deadline expansion and adding a prerequisite checked. The rail follows content on narrower screens.
- 10 Evidence · Minor differences. Retains workflow, deadlines and people. Used two simulated attachment metadata rows for populated layout. Checked signed evidence access in PHPUnit. Did not upload or scan real files.
- 11 Activity · Minor differences. Internal composer above history. Saved a synthetic note and verified the timeline entry. Keyboard activation tested across sections.

Ran npm run build -- --outDir /tmp/c9/build --emptyOutDir, npm run typecheck, npm test (23 passed), git diff --check and vendor/bin/phpunit tests/Feature/CaseworkTest.php tests/Feature/WorkflowTest.php (16 passed, 250 assertions). The PHP suites ran on the isolated c8_features database in a fresh C9 PostgreSQL cluster. Browser fixtures used SyntheticStaffSeeder with YAANDU_SCOPE_FIXTURE=1 in two disposable cxqa clusters. WorkspaceSeeder supplied pinned workflows for the administrator. Ran DEVICE=tablet node /tmp/c9/check.cjs and DEVICE=mobile node /tmp/c9/states.cjs. A first-pass assignment locator timed out and the final check used the drawer's staff options. Ran playwright test tests/browser/department-scope.spec.ts --timeout=120000 --reporter=line (three passed). Department executives saw their scoped ticket, no reassignment control and no sibling data. Enter activated Evidence, Activity, Deadlines and Work with a shared heading and coordination panel.

Local deployment used bash /tmp/c9/publish to copy assets before swapping the manifest. bash /tmp/cxvalidate confirmed PostgreSQL and session configuration. bash -e /tmp/cxassets matched all 63 scripts and styles. node /tmp/yaandu-c1/live.cjs passed login checks at all three widths. Both queues returned HTTP 200 on port 8080. Authenticated checks used only the disposable fixtures. Stopped both fixture services and clusters and verified the preview tickets route still returned 200.

## C10 · 19 December 2026

Compared the three supplied PNGs with 18 Chromium dialog captures at 1440×900, 768×1024 and 390×844. Verified the reference files against the archive. The local c10.html gallery separates both creation forms and the three confirmation variants. Synthetic administrator data only. Tablet and phone layouts were checked for reflow against the supplied composites. No API, schema or deployment configuration change.

- 39 · Assign ticket · Minor differences. Manual assignment displays searchable cards for eligible staff. Current assignee, department and short ticket reference remain visible. Tested assignment submission, required reason, keyboard selection and cancellation. Searching for an unmatched name cleared selection and disabled saving. Clearing the query restored all 12 eligible choices at every width. No notification option exists in the contract. Automatic assignment remains available.
- 40 · Record feedback and New case · Minor differences. Checked both entry routes and queue triggers, telephone intake, permitted department selection and follow-up choices. Feedback creation and separate case creation each returned 201. Loading suggestions for the new reference returned 200. The staff endpoint accepts manual and telephone intake and does not store a consent flag. The form explains when to include a number. Public consent validation is unchanged.
- 41 · Reassignment, deadline pause and destructive confirmation · Minor differences. Existing assignments use a centered dialog. Whitespace alone could not enable saving. Presented a synthetic future deadline by intercepting the timer response. Verified reason gating and cancellation without pausing a live timer. The confirmation example uses custom-role deletion. System administrator controls were unavailable. Cancel received initial focus. Escape and Cancel restored focus without a DELETE request. The separate role regression completed confirmed deletion in the disposable fixture.

Ran npm run typecheck, npm test (23 passed), git diff --check and npm run build -- --outDir /tmp/c10/build --emptyOutDir through bash /tmp/c10/publish. Ran vendor/bin/phpunit tests/Feature/{Casework,Workflow,OrganisationAccess,FeedbackIntake}Test.php on the private c8_features database (44 tests, 638 assertions). Browser checks used SyntheticStaffSeeder and WorkspaceSeeder on socket-only disposable PostgreSQL clusters. Restarting the original fixture server generated a different testing key. Ran seeding and serving in the same session on a fresh fixture.

The initial pass exposed misplaced focus on intake cancellation and a tall assignment drawer. The final DEVICE=desktop JOBS=fcatr node /tmp/c10b/check.cjs run recorded focus restoration and zero dialog overflow for all 18 variants. DEVICE=tablet node /tmp/c10/search.cjs checked search and cancellation. Ran playwright test --config=/tmp/c10/qa.config.ts tests/browser/{feedback-redesign,staff-bulk}.spec.ts --timeout=120000 --reporter=line. Feedback passed all three projects. Staff initially failed on desktop and tablet while role save was pending. Added an enabled-state assertion before Enter and reran staff-bulk.spec.ts on the second fixture (three passed).

The local preview retained its existing PostgreSQL configuration. bash /tmp/cxvalidate validated the connection and sessions. bash -e /tmp/cxassets matched all 64 served scripts and styles. node /tmp/yaandu-c1/live.cjs passed the login checks at all three widths. Both creation URLs, the ticket queue and staff returned 200 on port 8080. Authenticated actions used only synthetic data.

DEVICE=desktop node /tmp/c10/restricted.cjs verified a department worker could not open assignment or reassignment at all three widths. Both temporary servers and clusters were stopped. The preview case creation URL still returned 200.

## C11 · 19 December 2026

Compared reference PNGs 42, 43, 44, 56 and 57 from the supplied ZIP with two Chromium passes. The local c11.html gallery uses the final 15 masked synthetic administrator captures. Verified the original PNG bytes against the archive. Desktop was 1440×900. Tablet 768×1024 and phone 390×844 were checked for reflow against the desktop designs. Zero document overflow in the final captures. No API, schema, publication policy or deployment configuration changes.

- 42 · /casework?case=:ref · Minor differences. The case title, owner, status and priority precede the closure rule, mandatory blockers and progress across visible tickets. The synthetic case had nine tickets and a longer summary than the design. Departmental work and closure remain distinct from customer confirmation.
- 43 · Resolution · Minor differences. The desktop audience selector sits beside the current version. It moves above the draft at narrower widths. Private and public text survived switching within the open case without crossing audiences. The public privacy checkbox enabled approval for a reviewer and reset after switching. An author submitted a synthetic public draft and could not approve it. The manual review and rework controls retain server restrictions.
- 44 · /reports?metric=validation_pending · Backend blocked for attempt history and staff closure. The scoped read-only queue links directly to Resolution. Checked pending, confirmed, rejected, partly resolved and unverified closed cases across four report filters. No manual closure or attempt logging was added.
- 56 · /casework?view=kanban · Minor differences. List and board reuse the current scoped page. With Active tickets only cleared, all nine references, owners and deadline timestamps matched across six populated lanes. Desktop uses six columns, tablet two and phone one. Enter opened the ticket and a permitted Start investigation action returned 200. No drag or direct status bypass.
- 57 · /casework?view=tickets&queue=escalations · Backend blocked for manual escalation. Displayed two overdue tickets and one due soon on the current page. The display clock refreshes every 15 seconds. Frozen-clock checks at all three widths included now and exactly one hour, excluded one millisecond later and excluded a paused overdue timer. Missing SLA results are flagged.

Ran npm run typecheck, npm test (29 passed in six files), git diff --check and npm run build -- --outDir /tmp/c11/build --emptyOutDir via bash /tmp/c11/publish. Main JavaScript was 43.28 kB gzip against the 158.286 kB ceiling. Casework and Reports remained lazy chunks at 20.51 and 7.17 kB gzip.

Ran vendor/bin/phpunit tests/Feature/{Casework,Workflow,Resolution,CustomerPortal,Reporting}Test.php on c8_features in a fresh private PostgreSQL cluster. All 35 tests passed with 791 assertions, including cross-branch reports, departmental isolation, customer access and public approval policy. Browser data came from SyntheticStaffSeeder, WorkspaceSeeder and a guarded temporary fixture for workflow stages, validation states and public review. All authenticated activity used disposable data.

Ran DEVICE=tablet JOBS=cbr node /tmp/c11/check.cjs and DEVICE=mobile node /tmp/c11/cutoff.cjs. Repeated full reloads triggered HTTP 429 on the background role-dashboards endpoint in both comparison passes. No C11 data requests failed. The separate DEVICE=tablet node /tmp/c11/nav.cjs run passed ordinary in-app navigation without HTTP errors after narrowing the version locator to the current paragraph. No throttle changes were made. Ran playwright test tests/browser/department-scope.spec.ts --timeout=120000 --reporter=line (three passed). node /tmp/c11/role.cjs independently checked one visible ticket, no reassignment and zero external requests for the restricted department user on the final build.

Local deployment used the existing PostgreSQL preview. bash /tmp/cxvalidate confirmed database and session settings. bash -e /tmp/cxassets verified 64 scripts and styles byte-for-byte. node /tmp/yaandu-c1/live.cjs checked login at all three widths. The case queue, validation report, board and escalation queue returned HTTP 200. After stopping the three private fixture services and clusters the preview board still returned 200.

## C12 · 21 December 2026

Compared seven original PNGs verified against the supplied archive with 21 masked Chromium captures in the local c12.html gallery. Desktop 1440×900, tablet 768×1024 and phone 390×844 had zero document overflow. Smaller widths were reviewed for reflow against desktop references. Authenticated checks used private synthetic PostgreSQL installations only. No API, schema or delivery configuration changes.

- 12 · /reports · Minor differences. Compact scope and volume comparison keep the real UTC window visible. Three branch records matched the summary for 22 November through 21 December. An empty single day showed zero.
- 13 · Work queues · Minor differences. All ten counts matched. The selected queue retained branch, dates and total. Overdue uses a separate colour.
- 14 · Outcomes · Minor differences. Seven cards include unverified closures separately. Missing rates showed dashes while the empty count remained zero.
- 15 · Trends · Minor differences. The accessible table stays visible. All 30 bars matched daily values including 27 zero days. Checked seven and thirty day labels and keyboard drill-through.
- 16 · All metrics · Minor differences. Grouped links reflow and keyboard navigation works. Restricted export returned 403.
- 17 · /report-builder · Minor differences. A seven-day preview retained all branches and matched nine records despite an active staff branch. Invalid 367-day input blocked preview. Enter focused results and editing cleared them. Conflict recovery reloads the current catalogue page. Revision rejection was tested on the server only.
- 18 · /scheduled-reports · Backend limitation. Checked centred creation, form focus, cancellation and restricted access. Active and Disabled displays used intercepted synthetic responses. The API has no separate paused state. The lifecycle test covered pending, independent approval, denial and disabling with zero runs. No reports delivered.

Ran npm run typecheck, npm test (29 passed), git diff --check and npm run build -- --outDir /tmp/c12/build --emptyOutDir via bash /tmp/c12/publish. Main gzip 43.28 kB. Ran vendor/bin/phpunit tests/Feature/ReportingTest.php (10 passed, 330 assertions) and vendor/bin/phpunit tests/Feature/ScheduledReportsTest.php --filter test_schedule_states_and_scope_without_delivery (one passed, ten assertions).

Ran DEVICE=tablet JOBS=rbs node /tmp/c12/check.cjs with explicit scope after an initial branch selection race. Repeated navigation triggered one background role-dashboards 429. Report requests succeeded. Ran playwright test tests/browser/report-redesign.spec.ts --config=/tmp/c8/final.config.ts --timeout=120000 --reporter=line (three passed after moving comparison before collapsing zero days). After refining conflict recovery reran DEVICE=mobile JOBS=b node /tmp/c12/check.cjs at all widths, node /tmp/c12/role.cjs and node /tmp/c12/state.cjs.

Local deployment at localhost:8080 uses existing PostgreSQL. Reran bash /tmp/cxvalidate outside the fixture shell after fixture variables prevented Compose interpolation. Configuration matched. bash -e /tmp/cxassets verified 64 served assets and node /tmp/yaandu-c1/live.cjs checked login at all widths. All seven routes returned 200. Reports remained available after shutting down both disposable installations.

## C13 · 21 December 2026

Implementation 494c5dc. Compared 19–25 from the supplied PNG archive with two Chromium passes. The local c13.html gallery verifies the seven source files against the ZIP and includes 21 masked synthetic administrator captures. Desktop 1440×900, tablet 768×1024 and mobile 390×844 had no document overflow. Smaller widths were reviewed for reflow against the desktop references. A department account could not open the staff list at any width. Staff, integration connections, system health and templates returned 403 for this account.

- 19 · /staff · Minor differences. The synthetic directory has more rows. Manage shows a selected row beside the profile on desktop and opens the profile alone at narrower widths. Cancelled deactivation and checked keyboard return. Protected account restrictions are explained inline. Grant isolation and session revocation were exercised in PHP.
- 20 · /staff → Roles and permissions · Minor differences. Protected System administrator has no edit or retirement action. Checked sticky heading and duplication into an editable matrix. Created, edited and removed an unassigned branch role in the private installation. Existing role retirement and active grants were covered by server tests.
- 21 · /management-assistant · Minor differences. Authorised answers retain the returned wording and sources. Editing the question removed the previous answer. Backend tests checked permitted departmental counts, empty results, unsupported actions and cross-scope denial.
- 22 · /workflow-policies · Minor differences. Five escalation steps, four versions and longer real policy names. Validated a copied draft, invalidated that result by editing and discarded it. Publication and pinned ticket versions were tested in PHP.
- 23 · /operations · Minor differences. Health uses local service states. Three simulated audit rows remained visible during an intercepted status 503. Audit rows scroll within their region on phones.
- 24 · /integration-connections · Minor differences. Intercepted synthetic metadata only. Cancel returned focus to Revoke connection. Google stayed disabled. No provider activation, credential display or revocation.
- 25 · /notification-templates · Minor differences. Long lists scroll on phones. Invalid placeholders disabled saving. Preview matched the draft and discard restored the original message. No notification was sent.

Ran npm run typecheck, npm test (29 passed), git diff --check and npm run build -- --outDir /tmp/c13/build --emptyOutDir via bash /tmp/c13/publish. Six lazy JS chunks. Main gzip 43.29 kB. No API or schema changes.

On guarded disposable PostgreSQL ran vendor/bin/phpunit tests/Feature/{OrganisationAccess,ManagementAssistant,Operations,Workflow}Test.php --exclude-filter 'webhook|connections_keep|retention_purges' (30 passed, 474 assertions) and vendor/bin/phpunit tests/Feature/CustomerPortalTest.php --filter 'anonymous_access_is_bound|customer_and_staff_realms' (two passed, 66 assertions).

Ran DEVICE=mobile JOBS=abcdefg node /tmp/c13/check.cjs across three sizes with zero external requests and DEVICE=desktop node /tmp/c13/restricted.cjs. Ran playwright test --config=/tmp/c13/qa.config.ts admin.spec.ts on synthetic data. Desktop and mobile passed. The tablet fixture rejected the authenticator code twice. The same tablet viewport passed with a different synthetic administrator using --project=tablet. The account-specific verification issue remains open. Updated tests/browser/staff.spec.ts assertions without running that broader suite.

Local preview used existing PostgreSQL. bash /tmp/cxvalidate confirmed app and session configuration. bash -e /tmp/cxassets verified all 65 served assets. node /tmp/yaandu-c1/live.cjs checked login at three widths. Six routes returned 200. After stopping the fixture server and private cluster, /staff still returned 200.

## C14 · 21 December 2026

Scope decision before implementation. Use the eleven labels and order in reference 45. Organisation uses saved name and time zone. Industry retains the organisation step URL. Administrator uses verified MFA. Branch and Departments use separate active counts. Branding shows configured or default. Email shows the transport without asserting delivery. AI shows configured service, local rules or disabled. Feedback channels remain optional. Workflows and Deadlines share the published default version because SLA targets belong to that version. Review remains a separate summary. Preserve existing destination saves and step URLs. No new completion flags, service activation or automatic publication. Root cause remains a single recorded analysis because the improvement API has no five-whys collection.

Implementation 2022185. Two Chromium comparisons with the supplied desktop PNGs for 45–47. The local c14.html gallery contains three archive-verified originals and nine masked administrator captures from the synthetic installation. Desktop 1440×900, tablet 768×1024 and mobile 390×844 had no document overflow. Narrow layouts were checked for reflow. No external page requests in the final comparison.

- 45 · /setup?step=organisation · Minor differences. The standalone setup rail shows saved state. All eleven available industry choices remain visible instead of the eight examples. Continued to settings, saved an industry on the private fixture and verified the selection after return and reload. Reopened all eleven steps, checked each status and returned from each destination. The department account could not see industry controls at any width. Direct setup access returned 403. No separate last-visited or completion record is stored.
- 46 · /workflow-policies?setup=deadlines · Minor differences. Four actual policy selectors replace the example priorities. All 28 displayed targets matched API minutes after unit conversion. Zero minutes returned 422. Restoring the target validated the draft, which was then discarded. The published version remains immutable. The feature suite checked version pinning. Mobile keeps the milestone visible while the table scrolls. Restricted request returned 403.
- 47 · /improvement?plan=:ref · Backend blocked for structured five-whys and related feedback excerpts. The real detail response supplied a single root cause, linked ticket and comparison window. Created a synthetic plan and completed corrective and preventive actions. Monitoring survived reload. Advanced only the synthetic monitoring date for independent review. Both baseline and monitoring rows matched the persisted measurement after reload. Checked the reviewed state at all three widths. Restricted access returned 404. Feature tests covered permitted non-admin scope, independent review and insufficient volume.

Ran npm run typecheck, npm test (29 passed), git diff --check and npm run build -- --outDir /tmp/c14/build --emptyOutDir via bash /tmp/c14/publish. Main gzip 43.30 kB. Setup, workflows and improvement stayed lazy at 3.24, 4.65 and 4.03 kB gzip. No API, schema or configuration changes.

Ran vendor/bin/phpunit tests/Feature/{Improvement,Workflow,OrganisationAccess,CustomerPortal}Test.php and vendor/bin/phpunit tests/Feature/OperationsTest.php --filter test_operations_require_verified_administration on private c8_features (33 passed, 571 assertions). Browser data came from SyntheticStaffSeeder, WorkspaceSeeder, guarded /tmp/c14/fixture.php and actual UI saves. No intercepted plan or policy responses.

Ran DEVICE=mobile JOBS=abc node /tmp/c14/check.cjs, SKIP_SHOT=1 DEVICE=desktop JOBS=a node /tmp/c14/resume.cjs and DEVICE=desktop node /tmp/c14/restricted.cjs. The first scripts needed a combobox locator and both action kinds. Rapid navigation hit 429 on role dashboards and operations. The final run omitted the unused setup dashboard request and spaced the destination checks without changing server limits. All eleven passed with no HTTP errors. Ran playwright test --config=/tmp/c14/qa.config.ts with review.spec.ts and save.spec.ts individually on the desktop project (two passed). Updated the broader staff.spec.ts without running that suite.

Local deployment used existing PostgreSQL. bash /tmp/cxvalidate confirmed app and session configuration. bash -e /tmp/cxassets matched 67 served scripts and styles. node /tmp/yaandu-c1/live.cjs checked login at all three widths. All three routes returned 200. Setup still returned 200 after stopping the isolated QA server and PostgreSQL cluster.
