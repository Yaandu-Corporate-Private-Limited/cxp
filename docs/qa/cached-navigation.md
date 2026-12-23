# Hostinger staff navigation with browser caching enabled

Release 13acb18, measured before the follow-up navigation changes. This completes the cached comparison for the [previous release audit](hostinger-release-comparison.md). The staff session was established interactively with MFA. No credentials, business records or response payloads are included.

## Results

All 72 full navigations completed in Chromium with normal HTTP caching enabled. Each width covered 22 staff routes, including three casework views. No horizontal overflow or nonempty main alert was observed. All 335 observed API response events returned HTTP 200. Resource Timing recorded 328 completed calls. Seven extra response events were observed during the first desktop home navigation, which followed sign-in. Only the completed resource entries for the measured documents are used below.

| Viewport | Calls | Median API ms | p95 API ms | Median first API start ms | Median first paint with content ms | Median last API end ms |
|---|---:|---:|---:|---:|---:|---:|
| 1440 × 900 | 109 | 166 | 529 | 1214 | 1282 | 1828 |
| 768 × 1024 | 109 | 137 | 303 | 924 | 986 | 1383 |
| 390 × 844 | 110 | 180 | 567 | 1043 | 1086 | 1749 |

## Per-view timings

Each cell shows milliseconds from navigation to first API start / last API response. These timings include browser and network work. They do not isolate database execution or measure when every row painted.

| Path | Desktop | Tablet | Mobile |
|---|---:|---:|---:|
| / | 367 / 782 | 784 / 1529 | 293 / 860 |
| /feedback-inbox | 659 / 1046 | 1051 / 1536 | 320 / 673 |
| /casework?view=tickets | 1204 / 1768 | 1647 / 2008 | 864 / 1316 |
| /casework?view=kanban | 3186 / 4147 | 1332 / 1819 | 820 / 2111 |
| /casework?view=cases | 1027 / 1421 | 1107 / 1567 | 1124 / 1702 |
| /staff | 1924 / 2885 | 941 / 1416 | 1222 / 1842 |
| /account | 1390 / 1880 | 981 / 1299 | 911 / 1433 |
| /settings | 1116 / 1743 | 952 / 1367 | 889 / 2025 |
| /organisation | 2095 / 3497 | 1430 / 2155 | 1427 / 2053 |
| /feedback-analysis | 1707 / 2657 | 1463 / 1922 | 987 / 1508 |
| /feedback-channels | 1484 / 1869 | 906 / 1399 | 1101 / 1796 |
| /workflow-notices | 1196 / 1816 | 1270 / 1599 | 1452 / 2199 |
| /workflow-policies | 972 / 1630 | 1076 / 1440 | 1989 / 2585 |
| /notification-templates | 2794 / 3266 | 213 / 479 | 1369 / 2011 |
| /recognition | 1364 / 1840 | 232 / 1304 | 1931 / 2666 |
| /improvement | 1223 / 1885 | 159 / 406 | 5466 / 6719 |
| /reports | 1327 / 2426 | 225 / 674 | 1099 / 2304 |
| /dashboards | 5964 / 6543 | 835 / 1152 | 624 / 1003 |
| /report-builder | 751 / 1271 | 865 / 1154 | 744 / 1093 |
| /scheduled-reports | 663 / 1557 | 810 / 1169 | 1127 / 1529 |
| /management-assistant | 1292 / 2158 | 694 / 1157 | 663 / 1100 |
| /operations | 958 / 1571 | 679 / 964 | 1376 / 2018 |
| /integration-connections | 1001 / 1526 | 308 / 765 | 635 / 1279 |
| /setup | 996 / 1664 | 1101 / 1678 | 768 / 1570 |

## Interpretation

- The desktop dashboard took 6,543 ms to finish API activity. Its first request started at 5,964 ms. The mobile improvement screen took 6,719 ms and started at 5,466 ms. The longest individual API request across all views took 884 ms. The evidence points to startup and request sequencing as priorities. There is insufficient evidence to attribute these outliers to a database query.
- The inbox, analysis queue, cases, ticket list and ticket board had explicit checks for a successful, completed list request. The other views used main-heading visibility, disappearance of loading statuses, network idle and two rendering frames. Detail dialogs, destructive actions, customer sessions and alternate roles were outside this production pass.
- One sample per route and width, desktop first and mobile last, on a shared machine with varying load. Caching was enabled throughout. Individual assets may have been cold on the first visit. No request interception was used. No direct comparison of hardware or statistically controlled speedup is implied.

## Follow-up implementation

Begin a single session request when entering a staff route while the lazy workspace loads. The workspace consumes the result for that navigation only, handles authentication errors and cancels pending work on unmount. Fresh verification still gates screen data. The organisation directory and authorised templates now load concurrently. A template failure no longer prevents handling a requested branch.

## Local verification

- npm run typecheck, npm run build and npm test passed (29 frontend tests).
- bash /tmp/perf/live/cached-check tests/browser/{workspace-startup,department-scope,live-inventory}.spec.ts passed nine Chromium checks across desktop, tablet and mobile with a production build and synthetic disposable PostgreSQL fixtures. The inventory copy used a longer timeout with unchanged assertions.
- The new startup test holds the workspace JavaScript request, verifies that the session request already started, then releases the module and verifies a single request, guest redirect and public recovery flow.
