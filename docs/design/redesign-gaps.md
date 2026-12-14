# Staff console redesign gaps

## B1 shell

| Reference element | Current behavior |
|---|---|
| Global search and Ctrl K | The shell displays a disabled search field and explains the available page filters. The shortcut is a reference hint. The console has page-specific search, with no shared search endpoint. |
| Active branch and branch switcher | Staff structure data can identify a branch when exactly one accessible branch is active. The sidebar omits a branch label in other cases. The shell disables switching because the current product applies branch filters per page. |
| Sidebar counts | Pills use the role dashboard's scoped period counts when it returns the relevant metrics. Cases shows open cases. Tickets shows tickets with breached deadlines, using a red pill for positive counts and the tooltip “Tickets with overdue deadlines”. Feedback shows feedback awaiting triage. |
| Unread notifications | The bell reflects unread notices in the current scoped endpoint response, limited to the latest 50. It shares the notice feed described in the pre-B5 follow-up. The API supplies no separate account-wide unread total. |
| Organisation time zone | The staff identity response omits organisation timezone. Check permitted settings projections and cover the gap before changing page-level date formatting. |
| Inter coverage | Inter subsets from the reference bundle cover the scripts in the supplied font CSS. Tamil uses the bundled Noto Sans Tamil WOFF2. |
| Compact search field | The placeholder can clip at rail widths. The full disabled-state explanation remains available on hover and keyboard focus. |

## B3 Workspace and feedback

| Reference element | Current behavior |
|---|---|
| Workspace priority split | The reporting summary provides the scoped new-feedback total without a high/normal breakdown for that same reporting period. The new-feedback card shows the verified total. |
| Workspace deadline table | Shows up to four distinct reachable tickets from the overdue report, or scoped notices when the report is unavailable. Each row verifies current-cycle SLA timers before showing the count and worst escalation. The fixture exercised the empty state. |
| Tickets on time | Derived from open tickets minus breached tickets within the reporting scope and period. A zero or unavailable denominator suppresses the ring. This differs from the historical first-resolution SLA compliance metric. |
| Feedback and analysis tab totals | Tab counts appear only after a complete unfiltered response. A paginated response cannot establish totals. High priority selects the existing high value. Urgent remains available in the priority filter. Queued selects the pending analysis state. Processing remains separately selectable. |
| AI queue excerpts and severity | The analysis list omits message excerpts and distinct severity. Message text comes from the selected detail endpoint. Correction uses the API's priority field and per-aspect department and category fields. |
| Staff date timezone | B3 timestamps use the organisation timezone when the existing settings endpoint authorises access and returns it. Other staff see browser-local timestamps with an explicit time zone. |
| Channel retention copy | The form uses the requested sentence. Evidence-linked expiry deferrals are documented in the privacy lifecycle materials. Product and privacy owners should confirm how exceptions appear in this helper. |

## B4 Casework and workflow notices

| Reference element | Current behavior |
|---|---|
| Queue counts and case progress | Counts require a complete response for the selected queue. Unassigned and overdue filter the current ticket page. Linked ticket totals and completion ratios are available in case detail. |
| Ticket fields and controls | The queue uses current-cycle SLA data to show the earliest running deadline. Category and assignment capability are available in detail. A deadline progress bar needs an authoritative start and duration in the queue projection. |
| Bulk assignment and escalation | The existing workflow supports individual assignment and automatic escalation. Bulk assignment and manual escalation require dedicated backend operations and permission checks. |
| Workflow stepper | The ticket response supplies the statuses reachable from Open in its active workflow version, ordered by the workflow status catalogue. The stepper marks progress by position. Actual transitions remain visible in Activity. The existing permission-filtered actions control which transitions the actor can execute. |
| Notice volume | Grouping and Mark all apply to the latest 50 scoped notices. A follow-up should verify that the backend emits at most one escalation notice per ticket, level, milestone and cycle. |

## Pre-B5 follow-up

- Staff timestamps use the organisation zone when available and the browser zone otherwise, with the selected IANA zone displayed. Proposed backend change: add one read-only `timezone` field to the authenticated staff identity response. Project the existing organisation setting and leave the settings endpoint's authorisation intact.
- Staff pages show the time zone once. The organisation settings API supplies the zone to authorised staff. Other staff use the labelled browser zone. Management assistant dates use the shared staff form field and its report window remains UTC.
- The bell and notices page share a single notice feed. Background requests are spaced at least 60 seconds apart and paused while the document is hidden. A successful read or mark-all action refreshes immediately. Sidebar metric badges use the existing role-dashboard response once per shell mount. The two data sets currently require separate endpoints.
- Staff Tamil fallback uses the local WOFF2 subset. See [font provenance](font-provenance.md).

## B5 Reporting

- Dashboard cards reflect the metrics granted to the selected role. A closed-loop progress bar needs matched numerator and denominator cohorts. The dashboard endpoint returns separate counts with independent event dates.
- Trends plots the selected report period and scope. The data table preserves unavailable values and authorised drill-downs.

- Operations audit history receives actor and resource identifiers from the existing API. It displays staff and resource numbers until a permitted names projection is available.
