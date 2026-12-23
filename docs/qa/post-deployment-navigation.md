# Cached Hostinger comparison after PR 15

[Deployment 51245795146](https://github.com/Yaandu-Corporate-Private-Limited/cxp/actions/runs/51245795146) activated 83e886a. The comparison uses the [cached baseline](cached-navigation.md) at 13acb18. Each run used a new authenticated staff session and normal browser caching. The home screen, settings and list views were measured before the compact notification follow-up.

Each row pools one full document navigation per staff view. The browser completed the same 24 views at each width in desktop, tablet and mobile order. The inbox, cases, ticket list, Kanban and analysis queue also waited for completion of the expected list API. Initial HTML timing, asset transfer sizes and network phases were collected only during the follow-up. No records, credentials or response bodies were retained.

## Baseline → deployed release, milliseconds

| Width | Median API | API p95 | Median first API start | Median first contentful paint | Median last API completion | Views finishing sooner |
|---|---:|---:|---:|---:|---:|---:|
| 1440 | 166 → 163 | 529 → 610 | 1214 → 922 | 1282 → 1030 | 1828 → 1528 | 19/24 |
| 768 | 137 → 173 | 303 → 463 | 924 → 640 | 986 → 698 | 1383 → 1202 | 13/24 |
| 390 | 180 → 224 | 567 → 881 | 1043 → 784 | 1086 → 838 | 1749 → 1320 | 16/24 |

## Network observations

| Width | Timed calls | Median HTML first byte ms | Median API request to first byte ms | Build assets reporting zero transfer / total |
|---|---:|---:|---:|---:|
| 1440 | 109 | 306 | 146 | 265/306 |
| 768 | 109 | 236 | 162 | 306/306 |
| 390 | 110 | 253 | 196 | 306/306 |

## Last recorded API completion, milliseconds

| Staff view | Desktop | Tablet | Mobile |
|---|---:|---:|---:|
| / | 782 → 1280 | 1529 → 2272 | 860 → 1209 |
| /feedback-inbox | 1046 → 1605 | 1536 → 939 | 673 → 1124 |
| /casework?view=tickets | 1768 → 1571 | 2008 → 1434 | 1316 → 1300 |
| /casework?view=kanban | 4147 → 2134 | 1819 → 1628 | 2111 → 1167 |
| /casework?view=cases | 1421 → 1402 | 1567 → 616 | 1702 → 768 |
| /staff | 2885 → 2624 | 1416 → 853 | 1842 → 2590 |
| /account | 1880 → 1698 | 1299 → 991 | 1433 → 1326 |
| /settings | 1743 → 2798 | 1367 → 1204 | 2025 → 1867 |
| /organisation | 3497 → 2710 | 2155 → 864 | 2053 → 1118 |
| /feedback-analysis | 2657 → 1519 | 1922 → 413 | 1508 → 1807 |
| /feedback-channels | 1869 → 1361 | 1399 → 785 | 1796 → 1436 |
| /workflow-notices | 1816 → 1030 | 1599 → 990 | 2199 → 1688 |
| /workflow-policies | 1630 → 1192 | 1440 → 1705 | 2585 → 1335 |
| /notification-templates | 3266 → 2236 | 479 → 1407 | 2011 → 1811 |
| /recognition | 1840 → 2141 | 1304 → 1361 | 2666 → 1314 |
| /improvement | 1885 → 1849 | 406 → 1440 | 6719 → 1154 |
| /reports | 2426 → 2568 | 674 → 1714 | 2304 → 3314 |
| /dashboards | 6543 → 1159 | 1152 → 1803 | 1003 → 1704 |
| /report-builder | 1271 → 445 | 1154 → 1200 | 1093 → 1827 |
| /scheduled-reports | 1557 → 1538 | 1169 → 900 | 1529 → 1184 |
| /management-assistant | 2158 → 904 | 1157 → 1377 | 1100 → 1238 |
| /operations | 1571 → 1135 | 964 → 975 | 2018 → 1362 |
| /integration-connections | 1526 → 516 | 765 → 2095 | 1279 → 881 |
| /setup | 1664 → 618 | 1678 → 850 | 1570 → 1204 |

The last response includes background work and does not establish the exact time when all rows painted. Resource duration includes browser scheduling and networking. Time to first byte includes transport and application processing. No production SQL profiling was performed. Machine load varied and local build and test activity overlapped part of the audit. A single pass cannot establish a causal performance change. These were emulated viewports on the same machine, not physical devices. Customer-authenticated routes, record details and modal states were outside the comparison.

## Follow-up

The header needs four messages and scoped ticket links. The previous preview hydrated ticket details, related cases, feedback and SLA events. The home screen fetched up to 50 detailed notices even for staff using reports. The candidate adds an opt-in compact preview and retains unread IDs across the full first page. Ticket references still require ticket visibility, including for executive alerts. The full feed remains available on the notices page and when the home screen needs a fallback for missing or failed reports.

## Findings and verification

All 72 navigations on the expected release passed readiness checks with no detected horizontal overflow or main alert. All 328 API response events returned HTTP 200. Median last-response time fell at all three widths and 48 of 72 views finished sooner. The API p95 increased at each width. On mobile Reports the three concurrent requests took 1,206–1,286 ms, with 995–1,270 ms between request start and first response byte. This warrants monitoring under consistent load. The browser data cannot identify an individual server query as the cause.

The measured home response for notices was 31,299 decoded bytes at each width. Header previews elsewhere were 2,709 bytes. These are pre-fix measurements. The compact implementation avoids the case, feedback and escalation enrichment queries and requests four items on the home screen when reports are available.

Local candidate checks used synthetic data in disposable PostgreSQL databases. npm run typecheck, npm run build, npm test (29 tests), vendor/bin/pint --test on affected PHP files and vendor/bin/phpunit (245 tests, 5,376 assertions) passed. Six Playwright checks across 1440, 768 and 390 pixels passed with extended local timeouts. They checked department isolation, header data, unread counts, escalation fallback after a simulated report outage and dashboard requests. No migration is required.
