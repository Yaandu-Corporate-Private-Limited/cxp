# Staff console redesign plan

B0 baseline is `26e1212` on `codex/ui-redesign`, created from `origin/main` in a separate worktree. The supplied prompt governs behavior. The ZIP contains 18 screenshots and the HTML contains 18 ordered artboards, embedded assets and an Inter license notice. Use them as visual references. Use existing staff API calls for displayed values.

## Artboard map

Routes below refer to the Vue router in `resources/js/main.ts`. The staff routes mount `resources/js/views/Workspace.vue`, which selects the current page. Child view names below are relative to `resources/js/views` unless noted.

| Artboard | Route or state | Component and data | Existing behavior to preserve |
|---|---|---|---|
| Workspace | `/` | `Workspace.vue`, `components/DailyWork.vue`, role dashboards, workflow notices | Workday links, permissions, performance, recent notices |
| Role dashboards | `/dashboards` | `RoleDashboards.vue`, GET `/api/v1/role-dashboards` | Role and scope selection, metrics and destinations |
| Feedback inbox | `/feedback-inbox` | `FeedbackInbox.vue`, feedback list/detail, organisation structure and analysis | Filters, pagination, intake, notes, bulk triage, case and attachment actions |
| AI classification review | `/feedback-analysis` | `FeedbackAnalysis.vue`, analysis list/detail and organisation structure | State filter, recommendation and saved review, retry |
| Feedback channels | `/feedback-channels` | `FeedbackChannels.vue`, feedback channels endpoint | Admin visibility, channel creation/editing, QR and link controls |
| Cases | `/casework?view=cases` | `Casework.vue`, cases list, detail, branch options | View filters, case creation, linked tickets and response work |
| Tickets list | `/casework?view=tickets` | `Casework.vue`, tickets list and organisation structure | List and Kanban, filters, pagination, detail navigation |
| Ticket detail – Work | `/casework`, selected ticket | `casework/TicketDetail.vue`, ticket detail, SLA, parent case and assignment | Next-action logic, workflow permissions, investigation and transition controls |
| Ticket detail – Evidence | Same selected ticket, Evidence tab | `TicketDetail.vue`, ticket attachment list, upload and signed link endpoints | Scoped downloads and scanner checks |
| Ticket detail – Activity | Same selected ticket, Activity tab | `TicketDetail.vue`, `casework/ActivityList.vue`, ticket detail and comments endpoint | Server activity and internal comments |
| Reports – Overview | `/reports`, Overview | `Reports.vue`, reports summary and feedback comparison | Scoped metrics, comparison, filters and drill-down |
| Reports – Work queues | `/reports`, Work queues | `Reports.vue`, reports summary and metric detail | Queue metrics and destinations |
| Reports – Outcomes | `/reports`, Outcomes | `Reports.vue`, reports summary and metric detail | Outcome values, coverage and existing wording |
| Reports – Trends | `/reports`, Trends | `Reports.vue`, `ReportCharts.vue`, chart series endpoint | Existing chart loading, empty and error handling |
| Reports – All metrics | `/reports`, All metrics | `Reports.vue`, reports summary | Metric search, grouped display, drill-down and export |
| Report builder | `/report-builder` | `ReportBuilder.vue`, report builder definitions and preview | Feature gate, save, preview and revision handling |
| Scheduled reports | `/scheduled-reports` | `ScheduledReports.vue`, report schedules and run data | Feature gate, schedule creation, approval and run history |
| Workflow notices | `/workflow-notices` | `WorkflowNotices.vue`, workflow notices list/read | Live scoped notices, existing mark-read action and ticket links |

## Delivery

- B1 scopes tokens, typography and responsive navigation to the staff shell. Reuse the permission-gated links, submenu behavior and accessible navigation from the current Workspace. `b0e0eee` on `codex/modern-workspace-ui` is already an ancestor of the baseline. Its panel-based workflows, compact report views and visual inventory are available here.
- B2 builds the requested primitives and a development-only gallery before page migrations. B3–B5 use existing queries and mutations, with per-batch tests. B6 reviews all 18 states at the two requested sizes. `tests/browser/staff.spec.ts` covers login and navigation, `routing.spec.ts` covers routing, and `visual-inventory.spec.ts` provides viewport checks. Keep public and customer routes out of the staff style scope.
- No runtime package proposed. Use repo-owned SVG icons and an OFL-licensed Inter WOFF2 asset bundled with its notice. Inspect font coverage before adopting the reference subset and preserve Tamil fallback. The project already has SVG chart handling. Keep it and add the accessible table fallback where requested.
- Verify live counts against response scope. A paginated page length cannot establish a total. Group real notices by ticket where appropriate. The existing notice payload provides `read_at` for the unread indicator. Global search and branch switching have no shell-wide API behavior in the inspected shell. Use disabled controls with an explanation unless a matching existing behavior is identified. Record unsupported values in the gaps file.
- The staff session returns preferred locale and branding but omits organisation timezone. The settings view can retrieve timezone for authorised users. Before migrating dates, check whether a permitted projection supplies the organisation timezone for standard staff. If it does not, record the gap and hide affected timestamps where required. Current formatting is distributed across views and no translation package is declared.
- Preserve existing edition gates, navigation URL state, deep links and staff roles. Check desktop, rail and mobile drawer keyboard/focus behavior. Reference copy, sample people and counts never become production defaults. Keep shell requests first-party and avoid adding a data fetch to restricted routes without an existing permission check.

Build evidence and the gzip ceiling are recorded in [UI redesign verification](../progress/ui-redesign.md).
