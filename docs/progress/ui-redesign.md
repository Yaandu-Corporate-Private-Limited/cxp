# Staff console redesign verification

## B0 baseline

Build measured on `26e121215d45070a32630fad8457839d2d8e437d`, before frontend edits.

Command

```sh
npm ci && npm run build
```

Output

```text
added 179 packages, and audited 186 packages in 2s
found 0 vulnerabilities
vite v8.4.0 building client environment for production...
✓ 217 modules transformed.
public/build/assets/main-C9fBLBEu.js                                    462.39 kB │ gzip: 137.64 kB
✓ built in 576ms
```

The 15% main-chunk gzip budget is **158.286 kB** based on the reported baseline. B0 performed source and reference inspection and a production build. The shell and page acceptance checks belong to their implementation batches.

## B1 staff shell

```sh
npm run typecheck && npm test && npm run build
YAANDU_BROWSER_PORT=8333 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-b1-verified YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/staff.spec.ts -g 'staff sign-in and recovery|staff-only routes|staff shell navigation' --reporter=line
YAANDU_BROWSER_PORT=8334 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-b1-inventory YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/visual-inventory.spec.ts --project desktop --project mobile --reporter=line
git diff --check
```

```text
vue-tsc --noEmit                    exit 0
Test Files  1 passed (1)
Tests  2 passed (2)
✓ 218 modules transformed.
public/build/assets/main-BnWIWe2u.js                                    468.73 kB │ gzip: 139.75 kB
✓ built in 610ms
9 passed (58.4s)
2 passed (47.3s)
git diff --check                    exit 0
```

Playwright checked the 1440px sidebar, 768px rail, and 390px drawer. Keyboard checks covered mobile open, Escape and focus return. The desktop and mobile inventory found the shell on all 22 authenticated routes. Screenshots were inspected for the shell on desktop, tablet and mobile. The first runs exposed a duplicate accessible menu button on mobile and one tablet authentication timeout. The final run passed after making the background inert and hidden from assistive technology while the drawer is open.

The supplied section-label token measured 4.08:1 against the ink sidebar. The rendered section labels use a 10% surface mix and measure 4.93:1. Inter WOFF2 files and the OFL notice come from the supplied HTML. The main JS gzip increased by 2.11 kB and remains below the 158.286 kB ceiling. Hosted CI is pending a push.

## B2 shared components

Run `npm run dev` and open `/resources/dev/staff-ui.html` on the Vite origin from the terminal. The gallery uses synthetic examples, loads only in development, and has no production manifest entry.

```sh
npm run typecheck && npm test && npm run build
YAANDU_BROWSER_OUTPUT=/tmp/yaandu-b2-gallery YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- --config tests/dev/playwright.config.ts --reporter=line
rg -n '#[[:xdigit:]]{3,8}\b|rgba?\(|hsla?\(' resources/css/staff-components.css resources/js/components/staff-ui resources/js/dev
rg -n 'staff-ui|StaffUiGallery' public/build/manifest.json
git diff --cached --check
```

```text
vue-tsc --noEmit                    exit 0
Test Files  2 passed (2)
Tests  13 passed (13)
✓ 219 modules transformed.
public/build/assets/main-CuW11D4F.js                                    468.73 kB │ gzip: 139.75 kB
✓ built in 525ms
2 passed (11.2s)
rg checks                           no matches
git diff --cached --check           exit 0
```

The gallery covers button and badge variants, table loading, empty and error states, filter removal, progress and workflow states, and form errors. Playwright exercised desktop and mobile tab navigation, menu navigation, focus return, and row selection. Desktop and mobile screenshots were checked. A filter chip spacing defect found in the screenshots was fixed and the final suite passed. The first Vitest run exposed an SSR assertion that treated Vue hydration comments as content. The assertion now checks rendered markup after filtering those comments. Main JS gzip remains 139.75 kB against the 158.286 kB ceiling. These primitives are ready for page integration in the following batches. Hosted CI is pending a push.

## B3 Workspace and feedback

```sh
npm run typecheck && npm test && npm run build
YAANDU_BROWSER_PORT=8342 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-b3-check YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/feedback-redesign.spec.ts --reporter=line
YAANDU_ROUTING_FIXTURE=1 YAANDU_BROWSER_PORT=8341 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-b3-routing YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/routing.spec.ts --project desktop --reporter=line
git diff --cached --check
```

```text
vue-tsc --noEmit                    exit 0
Test Files  3 passed (3)
Tests  16 passed (16)
✓ 251 modules transformed.
public/build/assets/main-CDKbbvB2.js                                    490.56 kB │ gzip: 146.38 kB
✓ built in 696ms
3 passed (25.7s)
1 passed (10.8s)
git diff --cached --check           exit 0
```

The walkthrough covers Workspace metrics and deep links, inbox tabs and quick filters, record preview and manual classification, AI review acceptance, and channel creation and QR download. It checks viewport overflow and uncaught page errors at desktop, tablet and mobile sizes. The routing regression passed before the final mobile CSS adjustment. The initial browser attempt was blocked by a stale Vite hot marker left by the development gallery. After clearing that marker, the walkthrough passed. Screenshot inspection identified tight mobile channel rows. The final gallery of B3 screenshots verifies the channel actions now wrap below the channel details.

The main JS gzip is 146.38 kB against the 158.286 kB ceiling. The longer staff administration walkthrough was outside this targeted run. Hosted CI is pending a push. See the [redesign gaps](../design/redesign-gaps.md) for unavailable fields and the scope of derived metrics.

## B4 Casework and workflow notices

```sh
npm run typecheck && npm test && npm run build
YAANDU_ROUTING_FIXTURE=1 YAANDU_BROWSER_PORT=8344 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-b4-final YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/routing.spec.ts --reporter=line > /tmp/yaandu-b4-final.log 2>&1
git diff --cached --check
```

```text
vue-tsc --noEmit                    exit 0
Test Files  3 passed (3)
Tests  16 passed (16)
✓ 258 modules transformed.
public/build/assets/main-CPyJqF2_.js                                    501.39 kB │ gzip: 149.59 kB
✓ built in 726ms
3 passed (19.4s)
git diff --cached --check           exit 0
```

The browser walkthrough exercised both queues, linked case and ticket detail, routing decisions, and Evidence and Activity navigation at desktop, tablet and mobile sizes. The first run exposed duplicate synthetic case titles across branches after navigation. The successful rerun reapplies the fixture branch filter. Desktop case queue and mobile ticket screenshots were inspected. The browser run used the synthetic administrator fixture. Department-only staff, grouped notice mutations, the full staff walkthrough, and a dedicated accessibility audit remain unverified. The build emitted Vite's 500 kB minified-chunk warning. The main bundle is within the 158.286 kB gzip budget. See the [redesign gaps](../design/redesign-gaps.md#b4-casework-and-workflow-notices) for API limitations.

## Pre-B5 and B5

```sh
git check-ignore -v public/hot
composer update guzzlehttp/guzzle laravel/framework nesbot/carbon --with-dependencies --minimal-changes --no-interaction
composer audit
vendor/bin/pint --test tests/BrowserFixtures/SyntheticStaffSeeder.php
npm run typecheck && npm test && npm run build
YAANDU_ROUTING_FIXTURE=1 YAANDU_SCOPE_FIXTURE=1 YAANDU_BROWSER_PORT=8386 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-pre-b5-final YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/{department-scope,feedback-redesign,routing}.spec.ts --reporter=line
YAANDU_ROUTING_FIXTURE=1 YAANDU_SCOPE_FIXTURE=1 YAANDU_BROWSER_PORT=8389 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-b5-verified YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/{department-scope,routing,report-redesign}.spec.ts --reporter=line
```

```text
.gitignore:19:/public/hot public/hot
No security vulnerability advisories found.
{"tool":"pint","result":"passed"}
vue-tsc --noEmit                    exit 0
Test Files  3 passed (3)
Tests  16 passed (16)
public/build/assets/main-WBzMFLDW.js   108.51 kB │ gzip: 41.75 kB
public/build/assets/ReportCharts-CHIP91Ey.js   4.14 kB │ gzip: 1.91 kB
9 passed (53.0s)
9 passed (1.9m)
```

Before lazy loading, the main chunk measured 501.39 kB minified and 149.59 kB gzip. After lazy loading and B5 it measured 108.51 kB minified and 41.75 kB gzip. The gzip ceiling is 158.286 kB. See the [visual review](../qa/visual-qa-redesign/README.md).

The [initial hosted run](https://github.com/Yaandu-Corporate-Private-Limited/cxp/actions/runs/48944921992) at `18e09bd` passed Intelligence, Compose, MySQL 8.4 and MariaDB 10.11. Foundation stopped at Composer audit with 14 advisories. The targeted lockfile update resolved the audit locally. The initial combined browser run exposed an ambiguous synthetic analysis selector. The successful rerun selects by feedback reference.

### Hosted browser regressions

The [B5 hosted run at `825df0b`](https://github.com/Yaandu-Corporate-Private-Limited/cxp/actions/runs/48945968456) passed Intelligence, Compose, MySQL 8.4 and MariaDB 10.11. Foundation reached Playwright after the dependency audit fix. The failed browser checks exposed shared one-time recovery codes, an already-reviewed analysis fixture, and mobile overflow in the case queue. Dedicated recovery codes, revision-aware assertions, and a constrained grid track address those failures. The long staff walkthrough also now includes resolved tickets explicitly before checking the Kanban lane.

```sh
git archive HEAD | tar -tf - | awk '/^public\/hot$/{bad=1} END{print bad ? "public/hot present" : "public/hot absent"; exit bad}'
npm audit --audit-level high && composer audit
YAANDU_BROWSER_PORT=8392 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-b5-regressions YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/{staff,report-redesign,visual-inventory}.spec.ts --project mobile -g 'viewport width|reports expose' --reporter=line
YAANDU_BROWSER_PORT=8394 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-b5-staff-complete YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/staff.spec.ts --project desktop -g 'verified administrator' --reporter=line
```

```text
public/hot absent
found 0 vulnerabilities
No security vulnerability advisories found.
3 passed (1.1m)
1 passed (40.4s)
```

## B6 verification

```sh
npm run typecheck && npm test && npm run build
YAANDU_BROWSER_PORT=8402 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-b6-focus YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/{report-redesign,feedback-redesign}.spec.ts --project desktop --project mobile --reporter=line
YAANDU_VISUAL_QA=1 YAANDU_ROUTING_FIXTURE=1 YAANDU_BROWSER_PORT=8403 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-b6-final-visual YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/redesign-visual-qa.spec.ts --project desktop --project mobile --reporter=line
git diff --cached --check
```

```text
vue-tsc --noEmit                    exit 0
Test Files  3 passed (3)
Tests  16 passed (16)
public/build/assets/main-7N5vx8mA.js      108.51 kB │ gzip: 41.75 kB
public/build/assets/NotoSansTamil-tamil-BvcwE0Z9.woff2  80.50 kB
✓ built in 601ms
4 passed (21.3s)
2 passed (22.1s)
git diff --cached --check           exit 0
```

The first inventory run reported a desktop rail position of −0.5 px at the end of the page. The rerun allows one pixel for browser rounding and checks that the page scrolls, the rail stays sticky, and its height matches the viewport. See the [36 screen captures](../qa/visual-qa-redesign/README.md#b6-visual-review). The keyboard pass used existing Playwright coverage. Axe-core is pending dependency approval.

## Ticket detail follow-up

```sh
DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan test --compact --filter=WorkflowTest
vendor/bin/pint --test app/Modules/{Workflow/TicketWorkflow,Cases/TicketController}.php tests/Feature/WorkflowTest.php
npm run typecheck && npm test && npm run build
YAANDU_VISUAL_QA=1 YAANDU_ROUTING_FIXTURE=1 YAANDU_BROWSER_PORT=8415 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-ticket-polish-approved YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/{routing,redesign-visual-qa,feedback-redesign}.spec.ts --project desktop --project mobile --reporter=line
git diff --cached --check
```

```text
{"tool":"phpunit","result":"passed","tests":5,"passed":5,"assertions":111,"duration_ms":482}
{"tool":"pint","result":"passed"}
vue-tsc --noEmit                    exit 0
Test Files  3 passed (3)
Tests  16 passed (16)
public/build/assets/main-ClOlCUFP.js   108.68 kB │ gzip: 41.83 kB
6 passed (57.6s)
git diff --cached --check           exit 0
```

The workflow test verifies that a pinned ticket keeps the older status path and a new ticket follows the revised path. Initially the routing test found that the case back link opens Overview and the three work actions wrapped at 390 px. The test now reopens Departmental tickets to inspect routing, and the mobile work row keeps the buttons together. Browser resource assertions verified that the staff inbox loaded the Tamil WOFF2 and made no Montserrat font request.
