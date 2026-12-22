# API performance review

The shared staff shell used to fetch the complete organisation directory and administrator settings on unrelated routes. Restoring a saved branch after mounting the screen could repeat its requests. Ticket lists requested a complete SLA history per active ticket. The workspace also requested full ticket details for each escalation and a full reporting summary for five figures. These request chains multiply connection, session and database work. Local timings do not establish how much time Hostinger spends on any individual request.

## Changes and boundaries

- Resolve permitted branches with the session before mounting staff screens. Cancel obsolete session reads. Fetch full settings only on the settings page and request scoped selection fields elsewhere. Limit navigation and workspace reporting to displayed figures.
- Reuse role definitions and permission grants within a single routed GET. Grants are keyed by user and permission. No shared authorization cache or schema changes.
- Join running timers to the current workflow cycle. Fetch the earliest deadline for the scoped ticket page in one batch. Apply overdue and unassigned filters before pagination. Batch the home screen's authorized escalation details and limit case and feedback previews to four.
- Search staff in the request body, debounce searches, cancel obsolete reads and fetch ten accounts per page. Keep selected-user grants available across pages. Fetch active delegate choices only on demand. The legacy GET remains available for existing clients.
- Page notices in groups of 50 and scheduled reports and run history in groups of 25. Notice grouping and filters apply to the current page. Report history uses the owner's full permitted scope. Existing paginated queues retain their controls. Short selectors, latest-event previews, detail panels, exports and fixed configuration lists have different completeness requirements and were not converted to paged lists.

## Local sample

Chromium at 1440 × 900 with a synthetic administrator, saved branch, production Vite bundles and PHP's local development server on disposable PostgreSQL. Baseline was main at ceb1fcb. One navigation per route per build in table order. After network idle, count resource timing entries for /api/v1/, sum decodedBodySize and take maximum responseEnd in milliseconds from navigation start. This includes initial bundle loading and background requests. It does not measure rendering completion or server processing alone.

| Route | Calls before → after | Decoded bytes before → after | Last API response, ms before → after |
| --- | ---: | ---: | ---: |
| Account | 6 → 3 | 29,153 → 9,018 | 568 → 309 |
| Staff | 8 → 5 | 51,661 → 22,463 | 221 → 164 |
| Feedback inbox | 10 → 5 | 52,575 → 10,834 | 193 → 142 |
| Tickets | 28 → 5 | 63,062 → 10,712 | 423 → 156 |
| Organisation | 8 → 5 | 41,049 → 20,914 | 246 → 131 |
| Settings | 6 → 4 | 29,153 → 17,640 | 155 → 111 |
| Combined | 66 → 27 | 266,653 → 91,581 | |

The ticket sample eliminated 16 individual SLA calls. The final home screen alone used nine calls and 11,939 decoded bytes. No HTTP errors occurred in the final benchmark. Small synthetic fixtures and local network conditions limit extrapolation. Production latency, larger datasets and individual interaction timings across the complete design catalogue remain unmeasured.

## Verification

Used an isolated dependency copy, temporary socket-only PostgreSQL clusters, separate browser and PHPUnit databases and synthetic seeders. The developer preview database received no fixture, migration or reset commands.

- npm run typecheck, npm run build and npm test passed with 29 Vitest tests. Pint passed on changed PHP paths. Ruby YAML parsed the six edited OpenAPI files.
- vendor/bin/phpunit passed 245 tests and 5,364 assertions including cross-scope checks, ticket summaries, directory search and schedule filtering.
- bash /tmp/perf/all tests/browser/{department-scope,visual-inventory,staff-bulk,feedback-redesign}.spec.ts passed 12 Playwright checks at 1440 × 900, 768 × 1024 and 390 × 844. Inventory coverage included 22 staff routes plus public and authentication states.
- YAANDU_WORKSPACE_FIXTURE=1 bash /tmp/perf/work tests/browser/staff.spec.ts --grep 'workspace reconciles' passed on desktop, tablet and mobile. The fixture checks two distinct overdue tickets, milestone counts, dashboard role changes and notice interactions.
- bash /tmp/perf/run before and bash /tmp/perf/run gated ran the temporary Chromium benchmark described above.
- Local Docker app refreshed from the previously running image with changed application, configuration and route files. PostgreSQL driver, SELECT 1 and the session table verified before and after. The first release check saw HTTP 502 during startup. Repeating node scripts/check-local-ui.mjs verified 79 assets, five lazy routes and 42,776 gzip bytes in the entry. Anonymous access to /casework?view=tickets redirected to login without horizontal overflow at 1440, 768 and 390 pixels.

For future releases, compare the same branch scope, dataset, cache state and route order. Monitor counts, bytes and median and tail response times separately. Keep raw URLs, search values, payloads and authentication headers out of performance logs.
