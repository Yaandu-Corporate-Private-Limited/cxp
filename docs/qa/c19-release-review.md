# C19 local release review

21 December 2026 · `fe41268` · `codex/ui-redesign-2`

**Local preview verified. External release remains on hold.** All 62 screens were reviewed at 1440 × 900, 768 × 1024 and 390 × 844 in Chromium against the supplied reference PNGs. This review accepts responsive and fixture differences for local use only. It does not approve new product policy or Tamil copy. The [design audit](../design/redesign-audit-2.md) gives the intended behaviours and the [phase log](../progress/ui-redesign-2.md) records tests and local deployment.

## Decisions

53 primary screens have minor differences. Eight have unavailable operations. One needs language review. All have working local views. Backend blocked refers to the specific missing operation below. It does not mean the page failed to render.

| Screen | Disposition and remaining decision |
|---|---|
| 08 | Keep individual assignment. Bulk changes need a scoped API, partial failure handling and auditing. |
| 38 | Retain the reason field. Reopening has no customer-scoped scanned attachment contract. |
| 44 | Show validation state and follow-ups. Attempt history and unconfirmed closure require an approved contact policy and server actions. |
| 47 | Use the persisted root cause and linked ticket. Structured five-whys and related feedback excerpts need a new scoped contract. |
| 52 | Show classifier mode and threshold. Policy editing needs audited versions and human review. |
| 53 | Keep retention preview and history. Approval and deletion requests require an authorised lifecycle. |
| 54 | Keep scoped audit filters and pagination. Export needs separate access, redaction and audit rules. |
| 57 | Retain the due-soon and overdue view for the loaded page. Full-queue scope and manual escalation require a server query and policy. |
| 62 | Tamil is still a draft. Obtain native review for customer and consent copy. Some errors, file controls and tracking use English. |

## Accepted local differences

- 01–07 and 26 use authorised counts, branches, configured channels and available classifications. The tablet rail collapses. Phone cards prioritise daily tasks.
- 09–25 retain the actual workflow, report denominators, saved configuration and permission checks. The staff table has its own accessible name and scrolls independently of the page.
- 27–37 use split desktop authentication, compact tablet and phone cards, and centred customer forms. Consent and questions follow configuration.
- 39–43 and 48 separate the composite reference into reachable dialogs. Rework and approval stay distinct. Draft text and contact fields are masked in captures.
- 45–46 use existing setup signals, industry choices and workflow configuration. 49–51 retain list and hierarchy views where supported. 55–56 show synthetic recognition and ticket states. 58–61 preserve scope restrictions, account checks and the actual next ticket action. The phone navigation is an explicit plan addition.

## Comparison register

All 186 primary and 63 additional pairs use fresh synthetic captures. Each original PNG was checked against the supplied archive. The gallery keys below support direct navigation, for example `#41p/390`. Each row covers all three widths. No page-level horizontal overflow was observed. Some dialogs were captured at element size. The Tamil phone uses a 2× device scale. Only the provided artboard is a design reference. Other sizes were evaluated for reflow and usable layout.

Staff views use a synthetic administrator in the selected branch or permitted organisation scope. Authentication uses a signed-out or challenged synthetic user. Public intake and tracking use simulated responses, as do Tamil, search and notice states and ticket attachment metadata. The separate department checks cover permitted and denied navigation. The viewport checks are browser emulation, with no physical-device or screen-reader certification.

## Primary screens

| ID | View | Route or entry | Key | Review |
|---|---|---|---|---|
| 01 | Workspace | `/` | `1` | Minor differences |
| 02 | Role dashboards | `/dashboards` | `2` | Minor differences |
| 03 | Notices | `/workflow-notices · List` | `3` | Minor differences |
| 04 | Feedback inbox | `/feedback-inbox · select record` | `4` | Minor differences |
| 05 | AI classification review | `/feedback-analysis · select review` | `5` | Minor differences |
| 06 | Feedback channels | `/feedback-channels` | `6` | Minor differences |
| 07 | Cases | `/casework?view=cases` | `7` | Minor differences |
| 08 | Tickets list | `/casework?view=tickets` | `8` | Backend blocked |
| 09 | Ticket detail · Work | `/casework?ticket=:ref · Work` | `9` | Minor differences |
| 10 | Ticket detail · Evidence | `/casework?ticket=:ref · Evidence` | `10` | Minor differences |
| 11 | Ticket detail · Activity | `/casework?ticket=:ref · Activity` | `11` | Minor differences |
| 12 | Reports · Overview | `/reports` | `12` | Minor differences |
| 13 | Reports · Work queues | `/reports?view=queues` | `13` | Minor differences |
| 14 | Reports · Outcomes | `/reports?view=outcomes` | `14` | Minor differences |
| 15 | Reports · Trends | `/reports?view=trends` | `15` | Minor differences |
| 16 | Reports · All metrics | `/reports?view=metrics` | `16` | Minor differences |
| 17 | Report builder | `/report-builder` | `17` | Minor differences |
| 18 | Scheduled reports | `/scheduled-reports` | `18` | Minor differences |
| 19 | Staff · Directory | `/staff · Manage` | `19` | Minor differences |
| 20 | Staff · Roles and permissions | `/staff · Roles and permissions` | `20` | Minor differences |
| 21 | Management assistant | `/management-assistant` | `21` | Minor differences |
| 22 | Workflow policies | `/workflow-policies` | `22` | Minor differences |
| 23 | Operations | `/operations` | `23` | Minor differences |
| 24 | Integration connections | `/integration-connections` | `24` | Minor differences |
| 25 | Notification templates | `/notification-templates` | `25` | Minor differences |
| 26 | Workflow notices · v2 | `/workflow-notices · By ticket` | `26` | Minor differences |
| 27 | Auth · Staff sign-in | `/login` | `27` | Minor differences |
| 28 | Auth · MFA verification | `/login · challenge` | `28` | Minor differences |
| 29 | Auth · Forgot password | `/forgot-password` | `29` | Minor differences |
| 30 | Auth · Reset password | `/reset-password/:token` | `30` | Minor differences |
| 31 | Portal · 1 Share feedback | `/feedback · share` | `31` | Minor differences |
| 32 | Portal · 2 Contact and consent | `/feedback · contact` | `32` | Minor differences |
| 33 | Portal · 3 Verify code | `/feedback · verify` | `33` | Minor differences |
| 34 | Portal · 4 Feedback received | `/feedback · receipt` | `34` | Minor differences |
| 35 | Portal · 5 Track feedback | `/track · progress` | `35` | Minor differences |
| 36 | Portal · 6 Messages | `/track · messages` | `36` | Minor differences |
| 37 | Portal · 7 Resolution and satisfaction | `/track · review resolution` | `37` | Minor differences |
| 38 | Portal · 8 Reopen request | `/track · reject resolution` | `38` | Backend blocked |
| 39 | Action · Assign ticket drawer | `/casework?ticket=:ref · Assign` | `39` | Minor differences |
| 40 | Action · Record feedback and Create case · Record feedback | `/feedback-inbox?record_new=1 and /casework?view=cases&create=1` | `40f` | Minor differences |
| 41 | Dialogs · Reassign, pause, confirm · Reassign | `/casework · reassign or pause and /staff · retire role` | `41r` | Minor differences |
| 42 | Case detail | `/casework?case=:ref · Overview` | `42` | Minor differences |
| 43 | Responses · drafts and approvals | `/casework?case=:ref · Resolution` | `43` | Minor differences |
| 44 | Customer validation queue | `/reports?metric=validation_pending` | `44` | Backend blocked |
| 45 | Setup wizard · Industry | `/setup?step=organisation` | `45` | Minor differences |
| 46 | Deadlines (SLA) configuration | `/workflow-policies · Deadlines` | `46` | Minor differences |
| 47 | Improvement plan (CAPA) | `/improvement?plan=:ref` | `47` | Backend blocked |
| 48 | Command palette, notifications, states · Search results | `/ · Ctrl or Cmd K and bell` | `search-results` | Minor differences |
| 49 | Organisation settings | `/settings` | `49` | Minor differences |
| 50 | Branches and departments | `/organisation` | `50` | Minor differences |
| 51 | Categories and taxonomy | `/organisation?section=categories` | `51` | Minor differences |
| 52 | AI configuration | `/operations?section=ai` | `52` | Backend blocked |
| 53 | Retention, consent and deletion | `/operations?section=retention` | `53` | Backend blocked |
| 54 | Audit log | `/operations?section=audit` | `54` | Backend blocked |
| 55 | Recognition centre | `/recognition` | `55` | Minor differences |
| 56 | Tickets board | `/casework?view=kanban` | `56` | Minor differences |
| 57 | Escalation queue | `/casework?view=tickets&queue=escalations` | `57` | Backend blocked |
| 58 | Custom role editor | `/staff · Roles and permissions · Create role` | `58` | Minor differences |
| 59 | Profile and security | `/account` | `59` | Minor differences |
| 60 | Staff workspace (mobile) | `/ · phone` | `60` | Minor differences |
| 61 | Staff ticket (mobile) | `/casework?ticket=:ref · phone` | `61` | Minor differences |
| 62 | Portal in Tamil (draft) · Form | `/feedback · Tamil` | `form` | Needs revision |

## Additional states

| ID | View | Route or entry | Key | Review |
|---|---|---|---|---|
| 19 | Staff · Directory · Staff list | `/staff · Manage` | `directory` | Minor differences |
| 28 | Auth · MFA verification · Recovery | `/login · challenge` | `recovery` | Minor differences |
| 34 | Portal · 4 Feedback received · Anonymous feedback | `/feedback · receipt` | `anonymous` | Minor differences |
| 40 | Action · Record feedback and Create case · Create case | `/feedback-inbox?record_new=1 and /casework?view=cases&create=1` | `40c` | Minor differences |
| 41 | Dialogs · Reassign, pause, confirm · Pause request | `/casework · reassign or pause and /staff · retire role` | `41p` | Minor differences |
| 41 | Dialogs · Reassign, pause, confirm · Confirm deletion | `/casework · reassign or pause and /staff · retire role` | `41d` | Minor differences |
| 48 | Command palette, notifications, states · Notice results | `/ · Ctrl or Cmd K and bell` | `notice-results` | Minor differences |
| 48 | Command palette, notifications, states · Search empty | `/ · Ctrl or Cmd K and bell` | `search-empty` | Minor differences |
| 48 | Command palette, notifications, states · Notice empty | `/ · Ctrl or Cmd K and bell` | `notice-empty` | Minor differences |
| 48 | Command palette, notifications, states · Search loading | `/ · Ctrl or Cmd K and bell` | `search-loading` | Minor differences |
| 48 | Command palette, notifications, states · Notice loading | `/ · Ctrl or Cmd K and bell` | `notice-loading` | Minor differences |
| 48 | Command palette, notifications, states · Search denied | `/ · Ctrl or Cmd K and bell` | `search-denied` | Minor differences |
| 48 | Command palette, notifications, states · Notice denied | `/ · Ctrl or Cmd K and bell` | `notice-denied` | Minor differences |
| 48 | Command palette, notifications, states · Search error | `/ · Ctrl or Cmd K and bell` | `search-error` | Minor differences |
| 48 | Command palette, notifications, states · Notice error | `/ · Ctrl or Cmd K and bell` | `notice-error` | Minor differences |
| 48 | Command palette, notifications, states · Shell | `/ · Ctrl or Cmd K and bell` | `shell` | Minor differences |
| 50 | Branches and departments · Department list | `/organisation` | `departments` | Minor differences |
| 62 | Portal in Tamil (draft) · Consent | `/feedback · Tamil` | `consent` | Needs revision |
| 62 | Portal in Tamil (draft) · Error | `/feedback · Tamil` | `error` | Needs revision |
| 62 | Portal in Tamil (draft) · Receipt | `/feedback · Tamil` | `receipt` | Needs revision |
| 62 | Portal in Tamil (draft) · Long Tamil labels | `/feedback · Tamil` | `long` | Needs revision |
