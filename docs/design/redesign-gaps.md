# Staff console redesign gaps

## B1 shell

| Reference element | Current behavior |
|---|---|
| Global search and Ctrl K | The shell displays a disabled search field and explains the available page filters. The shortcut is a reference hint. The console has page-specific search, with no shared search endpoint. |
| Active branch and branch switcher | Staff structure data can identify a branch when exactly one accessible branch is active. The sidebar omits a branch label in other cases. The shell disables switching because the current product applies branch filters per page. |
| Sidebar counts | Pills use the role dashboard's scoped period counts when it returns the relevant metrics. Cases shows open cases. Tickets shows tickets with breached deadlines. Feedback shows feedback awaiting triage. |
| Unread notifications | The bell reflects unread notices in the current scoped endpoint response, limited to the latest 50. It refreshes on workspace load, periodically, and after marking a notice read. The API supplies no separate account-wide unread total. |
| Organisation time zone | The staff identity response omits organisation timezone. Check permitted settings projections and cover the gap before changing page-level date formatting. |
| Inter coverage | Inter subsets from the reference bundle cover the scripts in the supplied font CSS. Tamil uses the platform fallback. |
| Compact search field | The placeholder can clip at rail widths. The full disabled-state explanation remains available on hover and keyboard focus. |

## B3 Workspace and feedback

| Reference element | Current behavior |
|---|---|
| Workspace priority split | The reporting summary provides the scoped new-feedback total without a high/normal breakdown for that same reporting period. The new-feedback card shows the verified total. |
| Workspace deadline table | Shows up to four distinct reachable tickets from the overdue report, or scoped notices when the report is unavailable. Each row verifies current-cycle SLA timers before showing the count and worst escalation. The fixture exercised the empty state. |
| Tickets on time | Derived from open tickets minus breached tickets within the reporting scope and period. A zero or unavailable denominator suppresses the ring. This differs from the historical first-resolution SLA compliance metric. |
| Feedback and analysis tab totals | Tab counts appear only after a complete unfiltered response. A paginated response cannot establish totals. High priority selects the existing high value. Urgent remains available in the priority filter. Queued selects the pending analysis state. Processing remains separately selectable. |
| AI queue excerpts and severity | The analysis list omits message excerpts and distinct severity. Message text comes from the selected detail endpoint. Correction uses the API's priority field and per-aspect department and category fields. |
| Staff date timezone | B3 timestamps use the organisation timezone when the existing settings endpoint authorises access and returns it. Other staff retain the record details, with the affected timestamps hidden until a permitted projection is available. |
| Channel retention copy | The form uses the requested sentence. Evidence-linked expiry deferrals are documented in the privacy lifecycle materials. Product and privacy owners should confirm how exceptions appear in this helper. |
