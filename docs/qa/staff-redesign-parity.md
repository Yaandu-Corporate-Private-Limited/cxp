# Staff console redesign verification

Base: merged main `43d4cc8`. The design archive contains 26 reference images and 25 distinct views. The two notices references share one view. The changes use existing permissions and API data.

- Ticket Work, Evidence and Activity all show the workflow progress, customer feedback and current deadlines. Workflow actions still appear on Work.
- Notification templates have a keyboard-operable list, editor and live preview. Operations has a scrollable audit table. Workflow policies show escalation recipients in cards.
- Reports, scheduled reports, role dashboards, management assistant, feedback inbox and analysis, feedback channels, casework, staff directory and permissions, notices, and integration connections received layout or control refinements.
- Existing data constraints remain as described in [the comparison](merged-redesign-comparison.md) and [the design gaps](../design/redesign-gaps.md). The inventory captures the routed-ticket scenario, reference views and their seeded states. It does not establish visual parity for every possible record state.
- Local preview uses the production frontend bundles and a disposable synthetic SQLite database. Its persistent preview is at `http://localhost:8081/login`. Hostinger activation remains pending the previously reported database migrations.

## Commands and results

```sh
npm run typecheck && npm test && npm run build
git diff --check
YAANDU_ROUTING_FIXTURE=1 YAANDU_BROWSER_PORT=8081 node tests/browser/server.mjs
curl -fsS -o /dev/null -w 'Local login HTTP %{http_code}\n' http://localhost:8081/login
YAANDU_VISUAL_QA=1 YAANDU_ROUTING_FIXTURE=1 YAANDU_BROWSER_PORT=8085 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-design-parity-release YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/redesign-visual-qa.spec.ts --project desktop --project tablet --project mobile --reporter=line
YAANDU_UI_FIXTURE=1 YAANDU_BROWSER_PORT=8083 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-design-parity-notices YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/ui-fixes.spec.ts --project desktop --reporter=line
YAANDU_BROWSER_PORT=8084 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-design-parity-settings YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/staff.spec.ts --grep 'manages installation settings' --project desktop --project tablet --project mobile --reporter=line
```

```text
vue-tsc --noEmit (exit 0)
Test Files  3 passed (3)
Tests  16 passed (16)
✓ built in 622ms
git diff --check (exit 0)
Local login HTTP 200
Visual inventory: 3 passed (29.0s), 75 captures
Notices and administration controls: 1 passed (16.0s)
Installation settings and template save/reset: 3 passed (25.1s)
```

## Workspace spacing follow-up

The desktop rail is anchored to the viewport with its own scrolling navigation. My cases now sits below Needs action, with View my tickets inside the queue card.

```sh
npm run typecheck && npm test && npm run build
YAANDU_ROUTING_FIXTURE=1 YAANDU_VISUAL_QA=1 YAANDU_BROWSER_PORT=8095 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-workspace-polish YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/redesign-visual-qa.spec.ts --project desktop --project mobile --reporter=line
YAANDU_UI_FIXTURE=1 YAANDU_BROWSER_PORT=8096 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-workspace-short YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/ui-fixes.spec.ts --project desktop --reporter=line
```

Typecheck exited 0. Vitest reported 16 passed (16). Vite built in 577ms. The desktop and mobile inventory reported 2 passed (37.3s), and the short viewport test reported 1 passed (17.5s). The updated build was deployed to localhost:8080 and readiness returned `{"status":"ok"}` using the existing PostgreSQL volume.

### Staff sign-in on narrow screens

The sign-in, password recovery, reset and verification views share the same compact card at widths up to 820 px. The card centers when it fits and allows the page to scroll when the form needs more room. The desktop split layout remains in use at wider widths.

`npm run build` completed with `✓ built in 611ms`. The following command used a disposable synthetic database and reported `3 passed (8.7s)` across 1440 × 900, 768 × 1024 and 390 × 844.

```sh
YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' YAANDU_BROWSER_PORT=8196 npx playwright test tests/browser/staff.spec.ts -g 'staff sign-in and recovery'
```

The browser checks covered balanced spacing on narrow screens, horizontal overflow, sign-in button visibility, keyboard focus and navigation through password recovery and reset.

## 17 December 2026 · Console refresh

Base cfc549e. The supplied bundle has 62 pages. This pass covers shared typography and header, workspace, branding settings, ticket board, mobile internal notes, recognition, account and guided setup. It does not establish full reference parity. No API changes.

- npm run typecheck, npm test (16 passing), npm run build and git diff --check passed.
- Temporary local Playwright checks used intercepted requests, synthetic responses and the production Vue bundle with Chromium 1243. No application server or database was used. Commands were node /tmp/yc-check.cjs, node /tmp/yc-more.cjs and node /tmp/yc-ticket.cjs. The temporary scripts are outside the repository.
- At 320, 390, 820 and 1440 CSS pixels, checked workspace with and without reporting permission, admin brand preview, six ticket lanes, guided setup, recognition filters, account, English to Tamil feedback and ticket detail. All 36 combinations passed the document width check. Inspected representative screenshots, checked keyboard focus in staff navigation and verified that Add note focuses the internal comment field on phones. This is partial accessibility coverage.
- Local MySQL socket authentication failed. Laravel, saved settings, real authorisation, database isolation and the database-backed Playwright specs remain unverified. No data changes, server start, push or deployment.

### Local preview follow-up

The user clarified that local deployment uses existing PostgreSQL and server deployment uses MySQL. The existing Compose project already served the cfc549e frontend at port 8080. A Laravel bootstrap via docker exec yaandu-cx-app-1 php -r confirmed pgsql, SELECT 1 and the sessions table. Ran docker cp public/build/. into /app/public/build/ on yaandu-cx-edge-1 and yaandu-cx-app-1 for 24d7d36. Both manifest checksums matched. Node fetch of /login returned HTTP 200. Main JS, CSS, SignIn and Workspace bundles matched local files byte for byte. Container recreation from older images can revert this preview. No migrations, resets, seeds or authenticated tests.
