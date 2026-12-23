# Reports and notice preview latency

Hostinger 5da8c85, authenticated Chromium with normal cache. The temporary audit16.cjs harness interleaved five full Reports navigations at each viewport with the workspace, notices, staff, settings and inbox. All 30 visits loaded with HTTP 200 API responses, no detected alerts and no horizontal overflow. No record contents were retained.

| Viewport | Earlier last API (one visit) | Last API median | Cards median | Cards maximum | Summary first byte median / max |
| --- | ---: | ---: | ---: | ---: | ---: |
| 1440 × 900 | 2568 | 5567 | 5085 | 10915 | 468 / 795 |
| 768 × 1024 | 1714 | 3018 | 2816 | 6246 | 189 / 681 |
| 390 × 844 | 3314 | 2205 | 1699 | 4427 | 197 / 893 |

Milliseconds from navigation except first byte, measured from request start. Cards use the second animation frame after a report value appears. The earlier single samples cannot establish a speedup. Decoded notice preview bytes fell from 2709 on Reports and 31299 on the workspace to 1203 on both. The full feed remained 31299.

On the slowest mobile visit, summary fetch began at 3452 ms. Desktop reached 10187 ms before starting that fetch. These waits include document loading, browser scheduling, session validation and component loading. First-byte timing includes network and server time. Neither metric isolates database time.

## Implementation and release checks

Load the Reports component alongside session checks. Keep report data behind access checks. Reuse scoped sentiment totals, aggregate the latest eligible validations by state and count ratings only on decisions. Include one previous-period count for comparison-enabled summaries. Detailed daily comparisons remain on demand.

After deployment repeat the same visits with a signed-in session. Check for four requests on Reports, no automatic comparison request, visible period chart and unchanged notice preview. Compare distributions and inspect request start separately from first byte before attributing residual spikes to hosting.

## Local verification

In an isolated QA copy, npm run build, npm run typecheck, npm test (29 passed), vendor/bin/pint --test on changed PHP files and vendor/bin/phpunit (245 passed, 5379 assertions) succeeded. PHPUnit and browser fixtures used separate disposable PostgreSQL databases.

Playwright test --config=long.config.ts --timeout=360000 --grep 'workspace reconciles' on staff.spec.ts passed tablet and mobile. Desktop timed out waiting for the initial notice preview during login. A desktop-only retry on fresh fixtures with the temporary action timeout increased from 12 to 120 seconds passed in 7.5 seconds. All three checked summary values and chart visibility, no comparison fetch and no horizontal overflow. These are local functional checks. Production timings above precede these changes.
