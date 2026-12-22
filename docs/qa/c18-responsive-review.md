# C18 responsive comparison register

The local gallery pairs each of 62 original PNGs with 1440, 768 and 390 px views. Another 21 states use the same three widths. All 249 pairs decoded in Chromium. Each reference matched the supplied ZIP by SHA-256. Images remain local. Use the gallery screen selector and viewport controls, or append a fragment such as `#directory/390` to its URL.

The source column dates the evidence. C3–C17 captures retain their original synthetic data and styling, including earlier mobile headers. C18 captures use a synthetic administrator with local test branches. The [phase notes](../progress/ui-redesign-2.md) describe fixtures, permissions, interaction results and unresolved differences. The [screen audit](../design/redesign-audit-2.md) maps routes and acceptance criteria.

## Findings

- 01–26 and 42–59 retain live counts, variable row density and permission-dependent actions. Tablet layouts collapse the rail. On phones multi-column queues stack or scroll locally. The Access column on 19 is now reachable on phones. Sections 50 and 51 use the same scroll pattern.
- 27–30 retain compact authentication cards below desktop. 31–38 and 62 use centred forms at larger widths. The Tamil reference is a draft. Longer labels and real consent states alter the page height.
- 39–41 and 48 use individual overlays from composite artboards. A cropped overlay can be narrower than its viewport. The shell example masks the content area. 60–61 add the planned navigation and preserve real ticket actions.
- These are visual layout comparisons. Counts, masked content, workflow state and responsive adaptations prevent a pixel equivalence claim. Review outstanding product and accessibility decisions in C19.

## Browser measurements

A separate C18 sweep measured zero document overflow at each width for the routes below. The first rapid pass hit rate limits. Only the paced retry counts for these 29 route checks. Four further views passed at each width on the final build — staff list, staff detail, departments and service categories. The three lists scrolled horizontally with ArrowRight at 390 px while the document stayed in place. Other states use earlier phase evidence.

`/`, `/dashboards`, `/workflow-notices`, `/feedback-inbox`, `/feedback-analysis`, `/feedback-channels`, `/casework?view=cases`, `/casework?view=tickets`, `/reports`, `/reports?view=queues`, `/reports?view=outcomes`, `/reports?view=trends`, `/reports?view=metrics`, `/report-builder`, `/scheduled-reports`, `/management-assistant`, `/workflow-policies`, `/operations`, `/integration-connections`, `/notification-templates`, `/improvement`, `/settings`, `/operations?section=ai`, `/operations?section=retention`, `/operations?section=audit`, `/recognition`, `/casework?view=kanban`, `/casework?view=tickets&queue=escalations`, `/account`.

## Primary comparisons

| ID | Screen or state | Gallery key | Source | Widths reviewed |
|---|---|---|---|---|
| 01 | Workspace | `1` | C7 · `e452838` | 1440, 768, 390 |
| 02 | Role dashboards | `2` | C7 · `e452838` | 1440, 768, 390 |
| 03 | Notices | `3` | C7 · `e452838` | 1440, 768, 390 |
| 04 | Feedback inbox | `4` | C8 · `5f85449` | 1440, 768, 390 |
| 05 | AI classification review | `5` | C8 · `5f85449` | 1440, 768, 390 |
| 06 | Feedback channels | `6` | C8 · `5f85449` | 1440, 768, 390 |
| 07 | Cases | `7` | C9 · `6447f2b` | 1440, 768, 390 |
| 08 | Tickets list | `8` | C9 · `6447f2b` | 1440, 768, 390 |
| 09 | Ticket detail · Work | `9` | C9 · `6447f2b` | 1440, 768, 390 |
| 10 | Ticket detail · Evidence | `10` | C9 · `6447f2b` | 1440, 768, 390 |
| 11 | Ticket detail · Activity | `11` | C9 · `6447f2b` | 1440, 768, 390 |
| 12 | Reports · Overview | `12` | C12 · `9ddee9a` | 1440, 768, 390 |
| 13 | Reports · Work queues | `13` | C12 · `9ddee9a` | 1440, 768, 390 |
| 14 | Reports · Outcomes | `14` | C12 · `9ddee9a` | 1440, 768, 390 |
| 15 | Reports · Trends | `15` | C12 · `9ddee9a` | 1440, 768, 390 |
| 16 | Reports · All metrics | `16` | C12 · `9ddee9a` | 1440, 768, 390 |
| 17 | Report builder | `17` | C12 · `9ddee9a` | 1440, 768, 390 |
| 18 | Scheduled reports | `18` | C12 · `9ddee9a` | 1440, 768, 390 |
| 19 | Staff · Directory | `19` | C13 · `494c5dc` | 1440, 768, 390 |
| 20 | Staff · Roles and permissions | `20` | C13 · `494c5dc` | 1440, 768, 390 |
| 21 | Management assistant | `21` | C13 · `494c5dc` | 1440, 768, 390 |
| 22 | Workflow policies | `22` | C13 · `494c5dc` | 1440, 768, 390 |
| 23 | Operations | `23` | C13 · `494c5dc` | 1440, 768, 390 |
| 24 | Integration connections | `24` | C13 · `494c5dc` | 1440, 768, 390 |
| 25 | Notification templates | `25` | C13 · `494c5dc` | 1440, 768, 390 |
| 26 | Workflow notices · v2 | `26` | C7 · `e452838` | 1440, 768, 390 |
| 27 | Auth · Staff sign-in | `27` | C4 · `151d6c6` | 1440, 768, 390 |
| 28 | Auth · MFA verification | `28` | C4 · `151d6c6` | 1440, 768, 390 |
| 29 | Auth · Forgot password | `29` | C4 · `151d6c6` | 1440, 768, 390 |
| 30 | Auth · Reset password | `30` | C4 · `151d6c6` | 1440, 768, 390 |
| 31 | Portal · 1 Share feedback | `31` | C5 · `be49571` | 1440, 768, 390 |
| 32 | Portal · 2 Contact and consent | `32` | C5 · `be49571` | 1440, 768, 390 |
| 33 | Portal · 3 Verify code | `33` | C5 · `be49571` | 1440, 768, 390 |
| 34 | Portal · 4 Feedback received | `34` | C5 · `be49571` | 1440, 768, 390 |
| 35 | Portal · 5 Track feedback | `35` | C5 · `be49571` | 1440, 768, 390 |
| 36 | Portal · 6 Messages | `36` | C5 · `be49571` | 1440, 768, 390 |
| 37 | Portal · 7 Resolution and satisfaction | `37` | C5 · `be49571` | 1440, 768, 390 |
| 38 | Portal · 8 Reopen request | `38` | C5 · `be49571` | 1440, 768, 390 |
| 39 | Action · Assign ticket drawer | `39` | C10 · `14ee7c4` | 1440, 768, 390 |
| 40 | Action · Record feedback and Create case · Record feedback | `40f` | C10 · `14ee7c4` | 1440, 768, 390 |
| 41 | Dialogs · Reassign, pause, confirm · Reassign | `41r` | C10 · `14ee7c4` | 1440, 768, 390 |
| 42 | Case detail | `42` | C11 · `ac10e7c` | 1440, 768, 390 |
| 43 | Responses · drafts and approvals | `43` | C11 · `ac10e7c` | 1440, 768, 390 |
| 44 | Customer validation queue | `44` | C11 · `ac10e7c` | 1440, 768, 390 |
| 45 | Setup wizard · Industry | `45` | C14 · `2022185` | 1440, 768, 390 |
| 46 | Deadlines (SLA) configuration | `46` | C14 · `2022185` | 1440, 768, 390 |
| 47 | Improvement plan (CAPA) | `47` | C14 · `2022185` | 1440, 768, 390 |
| 48 | Command palette, notifications, states · Search results | `search-results` | C3 · `942daeb` | 1440, 768, 390 |
| 49 | Organisation settings | `49` | C15 · `89eda3b` | 1440, 768, 390 |
| 50 | Branches and departments | `50` | C15 · `89eda3b` | 1440, 768, 390 |
| 51 | Categories and taxonomy | `51` | C18 · `be75bf0` | 1440, 768, 390 |
| 52 | AI configuration | `52` | C15 · `89eda3b` | 1440, 768, 390 |
| 53 | Retention, consent and deletion | `53` | C15 · `89eda3b` | 1440, 768, 390 |
| 54 | Audit log | `54` | C15 · `89eda3b` | 1440, 768, 390 |
| 55 | Recognition centre | `55` | C15 · `89eda3b` | 1440, 768, 390 |
| 56 | Tickets board | `56` | C11 · `ac10e7c` | 1440, 768, 390 |
| 57 | Escalation queue | `57` | C11 · `ac10e7c` | 1440, 768, 390 |
| 58 | Custom role editor | `58` | C16 · `229f7e8` | 1440, 768, 390 |
| 59 | Profile and security | `59` | C16 · `229f7e8` | 1440, 768, 390 |
| 60 | Staff workspace (mobile) | `60` | C17 · `71cf96d` | 1440, 768, 390 |
| 61 | Staff ticket (mobile) | `61` | C17 · `71cf96d` | 1440, 768, 390 |
| 62 | Portal in Tamil (draft) · Form | `form` | C6 · `5bd51af` | 1440, 768, 390 |

## Additional comparisons

| ID | Screen or state | Gallery key | Source | Widths reviewed |
|---|---|---|---|---|
| 19 | Staff · Directory · Staff list | `directory` | C18 · `be75bf0` | 1440, 768, 390 |
| 28 | Auth · MFA verification · Recovery | `recovery` | C4 · `151d6c6` | 1440, 768, 390 |
| 34 | Portal · 4 Feedback received · Anonymous feedback | `anonymous` | C5 · `be49571` | 1440, 768, 390 |
| 40 | Action · Record feedback and Create case · Create case | `40c` | C10 · `14ee7c4` | 1440, 768, 390 |
| 41 | Dialogs · Reassign, pause, confirm · Pause request | `41p` | C10 · `14ee7c4` | 1440, 768, 390 |
| 41 | Dialogs · Reassign, pause, confirm · Confirm deletion | `41d` | C10 · `14ee7c4` | 1440, 768, 390 |
| 48 | Command palette, notifications, states · Notice results | `notice-results` | C3 · `942daeb` | 1440, 768, 390 |
| 48 | Command palette, notifications, states · Search empty | `search-empty` | C3 · `942daeb` | 1440, 768, 390 |
| 48 | Command palette, notifications, states · Notice empty | `notice-empty` | C3 · `942daeb` | 1440, 768, 390 |
| 48 | Command palette, notifications, states · Search loading | `search-loading` | C3 · `942daeb` | 1440, 768, 390 |
| 48 | Command palette, notifications, states · Notice loading | `notice-loading` | C3 · `942daeb` | 1440, 768, 390 |
| 48 | Command palette, notifications, states · Search denied | `search-denied` | C3 · `942daeb` | 1440, 768, 390 |
| 48 | Command palette, notifications, states · Notice denied | `notice-denied` | C3 · `942daeb` | 1440, 768, 390 |
| 48 | Command palette, notifications, states · Search error | `search-error` | C3 · `942daeb` | 1440, 768, 390 |
| 48 | Command palette, notifications, states · Notice error | `notice-error` | C3 · `942daeb` | 1440, 768, 390 |
| 48 | Command palette, notifications, states · Shell | `shell` | C3 · `942daeb` | 1440, 768, 390 |
| 50 | Branches and departments · Department list | `departments` | C18 · `be75bf0` | 1440, 768, 390 |
| 62 | Portal in Tamil (draft) · Consent | `consent` | C6 · `5bd51af` | 1440, 768, 390 |
| 62 | Portal in Tamil (draft) · Error | `error` | C6 · `5bd51af` | 1440, 768, 390 |
| 62 | Portal in Tamil (draft) · Receipt | `receipt` | C6 · `5bd51af` | 1440, 768, 390 |
| 62 | Portal in Tamil (draft) · Long Tamil labels | `long` | C6 · `5bd51af` | 1440, 768, 390 |
