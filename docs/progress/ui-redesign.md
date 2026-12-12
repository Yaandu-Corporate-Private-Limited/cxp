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
