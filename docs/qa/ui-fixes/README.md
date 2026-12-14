# Staff UI fixes

The screenshots use disposable synthetic fixtures. The baseline used `2bbbe04`. The role screenshot moves from the former default custom role to a built-in role to show the locked state and duplication control.

| Check | Before | After |
|---|---|---|
| Sidebar at 1440 × 800 | [Before](01-sidebar-1440-before.png) | [After](01-sidebar-1440-after.png) |
| Sidebar at 1280 × 720 | [Before](01-sidebar-1280-before.png) | [After](01-sidebar-1280-after.png) |
| Grouped workflow notices | [Before](02-notices-before.png) | [After](02-notices-after.png) |
| Assistant date fields | [Before](03-assistant-before.png) | [After](03-assistant-after.png) |
| Operations time zone | [Before](03-operations-before.png) | [After](03-operations-after.png) |
| Role dashboard selector | [Before](04-role-dashboards-before.png) | [After](04-role-dashboards-after.png) |
| Report builder metrics | [Before](05-report-builder-before.png) | [After](05-report-builder-after.png) |
| Connection revocation | [Before](06-connections-before.png) | [After](06-connections-after.png) |
| Audit identifiers | [Before](07-audit-before.png) | [After](07-audit-after.png) |
| Roles and permissions | [Before](08-permissions-before.png) | [After](08-permissions-after.png) |

The sidebar walkthrough checks the active link and the bottom of the scroll region against the profile. The fixtures also cover grouped notice expansion and marking read, the assistant date field, the selected dashboard role, metric counts, path copying, the confirmation dialog, audit labels, and duplication of a built-in role. The first regression run found the old inline revocation selector. The rerun uses the confirmation dialog.

```sh
npm run typecheck && npm test && npm run build
YAANDU_UI_FIXTURE=1 YAANDU_UI_FIXES_BEFORE=1 YAANDU_BROWSER_PORT=8421 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-ui-fixes-before-final YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/ui-fixes.spec.ts --project desktop --reporter=line
YAANDU_UI_FIXTURE=1 YAANDU_BROWSER_PORT=8425 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-ui-fixes-verified YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/ui-fixes.spec.ts --project desktop --reporter=line
YAANDU_BROWSER_PORT=8424 YAANDU_BROWSER_OUTPUT=/tmp/yaandu-ui-fixes-regression YAANDU_CHROMIUM_PATH='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' npm run test:e2e -- tests/browser/{staff,staff-bulk}.spec.ts --project desktop --reporter=line
git diff 2bbbe04..HEAD --check
```

```text
vue-tsc --noEmit  exit 0
Test Files  3 passed (3)
Tests  16 passed (16)
✓ built in 961ms
1 passed (15.0s)
1 passed (14.3s)
5 passed (1.5m)
git diff 2bbbe04..HEAD --check  exit 0
```
