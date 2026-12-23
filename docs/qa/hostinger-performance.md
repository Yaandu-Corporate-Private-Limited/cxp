# Authenticated Hostinger performance audit

Production main 7e3f75d served health.yaandu.com. The staff session was established by manual sign-in and MFA in a temporary browser profile. The run covered 22 staff routes plus separate ticket list and board states. There were 72 navigations in one session, with 329 completed API resource timings. All observed HTTP responses from the API were 200. No horizontal overflow was detected. The tablet cases view timed out waiting for readiness, so its incomplete timings require a repeat.

## Method and limits

The test used Chromium at 1440 × 900, 768 × 1024 and 390 × 844 in that order. These are emulated viewports on the same machine. Playwright request interception restricted traffic to the portal's read paths and disabled the HTTP cache. We sampled each view once per width using a full navigation. No screen captures, request bodies, response bodies, query values from production data, or credentials were recorded. The browser closed at the end.

API duration includes network and browser delays. The first request start and last API completion come from resource timing relative to navigation. The end of the last response is a proxy for data availability. It includes background requests and does not establish when the last row painted. The browser waited for the main heading and network idle and checked two animation frames. A busy test machine, fixed run order and caching conditions prevent a causal comparison between devices. The percentiles below pool requests across routes. They are not per-endpoint service levels.

| Width | API samples | Median API ms | p95 API ms | Median first API start ms | Median last API completion ms |
| --- | ---: | ---: | ---: | ---: | ---: |
| 1440 | 110 | 154 | 422 | 2165 | 2948 |
| 768 | 108 | 196 | 615 | 2277 | 2898 |
| 390 | 111 | 251 | 2393 | 3666 | 6624 |

## Each view

Cells give the API request count, slowest API duration in milliseconds and time from navigation to the last API response in milliseconds. An asterisk marks the incomplete run.

| Staff route | Desktop | Tablet | Mobile |
| --- | ---: | ---: | ---: |
| / | 9 / 247 / 2184 | 9 / 243 / 2279 | 10 / 818 / 2321 |
| /feedback-inbox | 5 / 371 / 2023 | 5 / 116 / 2265 | 5 / 355 / 3355 |
| /casework?view=tickets | 5 / 490 / 4433 | 5 / 152 / 975 | 5 / 223 / 1593 |
| /casework?view=kanban | 5 / 221 / 5168 | 5 / 132 / 891 | 5 / 211 / 1704 |
| /casework?view=cases | 5 / 170 / 2822 | 4 / 121 / 1078 * | 5 / 430 / 2573 |
| /staff | 5 / 272 / 2874 | 5 / 652 / 14359 | 5 / 222 / 1940 |
| /account | 3 / 189 / 3355 | 3 / 1076 / 10990 | 3 / 2393 / 15468 |
| /settings | 4 / 171 / 8654 | 4 / 243 / 3381 | 4 / 185 / 1991 |
| /organisation | 5 / 212 / 2792 | 5 / 200 / 2653 | 5 / 282 / 2019 |
| /feedback-analysis | 5 / 153 / 1831 | 4 / 445 / 4491 | 5 / 225 / 5461 |
| /feedback-channels | 4 / 913 / 3411 | 4 / 269 / 2282 | 4 / 258 / 2317 |
| /workflow-notices | 3 / 250 / 4722 | 3 / 277 / 2585 | 3 / 371 / 1878 |
| /workflow-policies | 5 / 168 / 2905 | 5 / 228 / 2867 | 5 / 385 / 6572 |
| /notification-templates | 4 / 125 / 1763 | 4 / 176 / 7003 | 4 / 5899 / 12272 |
| /recognition | 4 / 272 / 1493 | 4 / 695 / 4834 | 4 / 693 / 7290 |
| /improvement | 4 / 146 / 1216 | 4 / 710 / 6338 | 4 / 441 / 7477 |
| /reports | 5 / 213 / 3619 | 5 / 398 / 3618 | 5 / 520 / 7322 |
| /dashboards | 4 / 199 / 3123 | 4 / 815 / 5207 | 4 / 1636 / 11925 |
| /report-builder | 4 / 194 / 2992 | 4 / 283 / 3625 | 4 / 4694 / 12009 |
| /scheduled-reports | 4 / 308 / 3650 | 4 / 167 / 2839 | 4 / 919 / 8916 |
| /management-assistant | 4 / 202 / 2491 | 4 / 160 / 2309 | 4 / 389 / 8045 |
| /operations | 6 / 791 / 3966 | 6 / 296 / 2334 | 6 / 2733 / 7939 |
| /integration-connections | 4 / 375 / 3252 | 4 / 414 / 4465 | 4 / 755 / 10871 |
| /setup | 4 / 229 / 2159 | 4 / 227 / 2930 | 4 / 1787 / 6675 |

## Findings and implementation

- The session request began seconds into many cold navigations. Allow the browser to discover hashed modules for the requested screen and static dependencies in the initial HTML. Keep other screens lazy. No user data is embedded in preload hints.
- The notice feed transferred 31,299 decoded bytes on every route, totalling 751,176 bytes per width. For header-only use, hydrate four visible items and retain unread identifiers for the entire scoped first page. The full notices view and workspace escalation fallback still receive full results.
- The dashboards page fetched both navigation and full dashboard counts. Reuse the first permitted dashboard response in the header. Changing the selected role does not replace the navigation counts.
- Fetch branches and the feedback analysis queue concurrently.
- The longest mobile requests were concurrent notice and dashboard reads on notification templates (5,899 and 5,889 ms). The mobile report builder session read took 4,694 ms. These outliers have no isolated server-side attribution. A repeat should include warm navigations and server timing on an unloaded client.

Coverage excludes separate customer identities, private record details, token links, modal states, mutation workflows and alternate permission sets on production. A production comparison requires deployment of the candidate and a new authenticated session. No production data or schema was changed.

## Candidate QA

- Isolated checkout and synthetic PostgreSQL databases. No production credentials were used to test the candidate.
- npm run typecheck, npm run build, npm test (29 tests), vendor/bin/pint --test on the changed PHP code and vendor/bin/phpunit (245 tests, 5,366 assertions) passed.
- Checked generated module preload links over HTTP for login, casework, staff, public feedback and dashboards. Each included the corresponding hashed screen module.
- Playwright department-scope, feedback-redesign and visual-inventory ran at 1440 × 900, 768 × 1024 and 390 × 844. Six initial checks passed. The tablet scope check and tablet and mobile inventory checks exceeded local time limits. All three passed with longer limits and unchanged assertions. The local inventory wrapper reused its script name as the log filename and exited 127 after Playwright reported both inventory checks passed. The test database was stopped by the exit trap.
- The workspace reconciliation test now checks for one initial dashboard request and a four-row preview with additional unread IDs. Tablet and mobile passed. The desktop run exceeded the 12-second sign-in action timeout before reaching these assertions.
- The desktop workspace test passed with a 60-second action limit on a fresh fixture. All 12 unique browser checks passed across the three widths including reruns.
