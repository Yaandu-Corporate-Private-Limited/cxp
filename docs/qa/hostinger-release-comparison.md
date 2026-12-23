# Hostinger release comparison

[PR 14](https://github.com/Yaandu-Corporate-Private-Limited/cxp/pull/14) went live at 13acb18 after ten GitHub checks passed. [Deployment](https://github.com/Yaandu-Corporate-Private-Limited/cxp/actions/runs/51234555979) verified the release. The readiness endpoint returned ok and five public HTML responses referenced the new bundle and preload links.

## Results

Both runs navigated 24 staff views at each of three widths. The browser used a separate authenticated session per run. The [baseline method](hostinger-performance.md) disabled the HTTP cache in both runs. These samples do not establish repeat-visit performance. All observed response codes were 200. Browser response events and completed resource timings are different counts.

| Width | Median API ms before → after | p95 API ms before → after | Median first API start ms before → after | Median last API end ms before → after | Faster views |
|---|---:|---:|---:|---:|---:|
| 1440 | 154 → 445 | 422 → 1044 | 2165 → 3708 | 2948 → 5224 | 4/24 |
| 768 | 196 → 352 | 615 → 982 | 2277 → 3132 | 2898 → 4828 | 8/24 |
| 390 | 251 → 205 | 2393 → 689 | 3666 → 836 | 6624 → 1516 | 19/24 |

The 329 baseline and 325 follow-up resource entries totalled 2,634,974 and 740,724 decoded bytes respectively. Notice traffic alone fell from 2,253,528 to 366,588 bytes. Header-only responses dropped from 31,299 to 2,709 bytes. Each dashboard navigation recorded one dashboard request instead of two.

Desktop and tablet latency increased in this sample. Desktop Kanban started the session request at 40,812 ms and finished the last API call at 42,630 ms. First contentful paint occurred at 40,888 ms. The browser was under variable load. A single sample cannot attribute differences to the deployment, network, server or device.

## Last recorded API completion in ms

The end of the last recorded API response includes background work. It does not guarantee a rendered list. The desktop inbox lacked both directory and list timings and tablet Kanban lacked the ticket timing in the follow-up. The baseline tablet cases readiness check timed out and the tablet analysis list timing was missing. Treat those comparisons as incomplete.

| Route | Desktop before → after | Tablet before → after | Mobile before → after |
|---|---:|---:|---:|
| / | 2184 → 9891 | 2279 → 4799 | 2321 → 3098 |
| /feedback-inbox | 2023 → 6907 | 2265 → 5524 | 3355 → 2917 |
| /casework?view=tickets | 4433 → 3169 | 975 → 8684 | 1593 → 2898 |
| /casework?view=kanban | 5168 → 42630 | 891 → 7609 | 1704 → 2100 |
| /casework?view=cases | 2822 → 26971 | 1078 → 4986 | 2573 → 1614 |
| /staff | 2874 → 4732 | 14359 → 7343 | 1940 → 2017 |
| /account | 3355 → 4231 | 10990 → 11909 | 15468 → 1875 |
| /settings | 8654 → 3871 | 3381 → 7523 | 1991 → 1345 |
| /organisation | 2792 → 4836 | 2653 → 4264 | 2019 → 2184 |
| /feedback-analysis | 1831 → 5111 | 4491 → 2733 | 5461 → 1577 |
| /feedback-channels | 3411 → 5280 | 2282 → 6055 | 2317 → 1238 |
| /workflow-notices | 4722 → 4637 | 2585 → 7311 | 1878 → 1082 |
| /workflow-policies | 2905 → 11296 | 2867 → 8289 | 6572 → 1367 |
| /notification-templates | 1763 → 4876 | 7003 → 4858 | 12272 → 1454 |
| /recognition | 1493 → 6304 | 4834 → 3184 | 7290 → 1084 |
| /improvement | 1216 → 8195 | 6338 → 3114 | 7477 → 1973 |
| /reports | 3619 → 6207 | 3618 → 3691 | 7322 → 2153 |
| /dashboards | 3123 → 7484 | 5207 → 5532 | 11925 → 1046 |
| /report-builder | 2992 → 3435 | 3625 → 4219 | 12009 → 1303 |
| /scheduled-reports | 3650 → 6076 | 2839 → 3722 | 8916 → 2570 |
| /management-assistant | 2491 → 5167 | 2309 → 2175 | 8045 → 1433 |
| /operations | 3966 → 3134 | 2334 → 2919 | 7939 → 1190 |
| /integration-connections | 3252 → 4619 | 4465 → 2462 | 10871 → 958 |
| /setup | 2159 → 5622 | 2930 → 1505 | 6675 → 1306 |

## Cache check

A separate unsigned browser requested the protected Kanban URL and followed the sign-in redirect at each width. All 16 build assets used the HTTP cache on both repeat navigations at every width. The first visit transferred 184,703 asset bytes at each width. The session request started at 3,048, 1,324 and 1,197 ms on cold visits and at 163–880 ms on cached visits. The main JavaScript response used gzip and a seven-day public cache lifetime. This test does not measure authenticated list rendering.
