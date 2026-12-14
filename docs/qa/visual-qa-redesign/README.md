# B1–B4 visual review

Desktop and mobile captures use synthetic records. The gallery captures may extend below the viewport.

| Batch | Captures | Review |
|---|---|---|
| B1 | Staff shell | Desktop rail and mobile drawer checked. The shell walkthrough covers keyboard focus. |
| B2 | Component gallery | Desktop and mobile component states checked, including the filter chip spacing fix. |
| B3 | Workspace, inbox, analysis, channels | Mobile channel actions wrap below details. Browser checks cover horizontal page overflow. |
| B4 | Case and ticket queues and detail | Queue alignment and mobile ticket actions checked. On narrow screens the tables scroll within their cards. |
| Follow-up | Tamil feedback and scoped notices | Tamil renders in the row and detail. The browser test checks the self-hosted face loaded. The department fixture shows exactly one in-scope ticket and unread notice. |
| B5 | Trends | Chart and data table captured at both widths. Playwright checks page overflow, the chart's accessible name, and keyboard drill-down. |


## B6 visual review

The 1440 × 900 and 390 × 844 viewport runs used isolated synthetic data. Full-page captures retain the viewport width and include offscreen content. The inventory checks page-level overflow, page errors, headings and targeted keyboard actions.

| Screen | Desktop | Mobile | Review |
|---|---|---|---|
| Workspace | [1440](b6-01-workspace-1440.png) | [390](b6-01-workspace-390.png) | Responsive cards and desktop rail |
| Role dashboards | [1440](b6-02-role-dashboards-1440.png) | [390](b6-02-role-dashboards-390.png) | KPI grid and scoped period |
| Feedback inbox | [1440](b6-03-feedback-inbox-1440.png) | [390](b6-03-feedback-inbox-390.png) | Search and filters wrap. Enter opens a record and focuses its heading. |
| Classification | [1440](b6-04-classification-1440.png) | [390](b6-04-classification-390.png) | Recommendation and review actions |
| Feedback channels | [1440](b6-05-feedback-channels-1440.png) | [390](b6-05-feedback-channels-390.png) | Empty list and channel form |
| Cases | [1440](b6-06-cases-1440.png) | [390](b6-06-cases-390.png) | Table scroll contained in its card |
| Tickets | [1440](b6-07-tickets-1440.png) | [390](b6-07-tickets-390.png) | Queue tabs and table scroll contained in its card |
| Ticket work | [1440](b6-08-ticket-work-1440.png) | [390](b6-08-ticket-work-390.png) | Next action and customer context |
| Ticket evidence | [1440](b6-09-ticket-evidence-1440.png) | [390](b6-09-ticket-evidence-390.png) | Keyboard opens Evidence. Empty state and disabled upload. |
| Ticket activity | [1440](b6-10-ticket-activity-1440.png) | [390](b6-10-ticket-activity-390.png) | Keyboard opens Activity. Comment form and record history. |
| Reports overview | [1440](b6-11-reports-overview-1440.png) | [390](b6-11-reports-overview-390.png) | Scoped period and outcome cards |
| Reports work queues | [1440](b6-12-reports-work-queues-1440.png) | [390](b6-12-reports-work-queues-390.png) | Action tiles and count labels |
| Reports outcomes | [1440](b6-13-reports-outcomes-1440.png) | [390](b6-13-reports-outcomes-390.png) | Outcome cards wrap with readable measures |
| Reports trends | [1440](b6-14-reports-trends-1440.png) | [390](b6-14-reports-trends-390.png) | Axis, bars and data table. Enter drills into records. |
| Reports all metrics | [1440](b6-15-reports-all-metrics-1440.png) | [390](b6-15-reports-all-metrics-390.png) | Grouped metrics, search, and full-height sticky rail |
| Report builder | [1440](b6-16-report-builder-1440.png) | [390](b6-16-report-builder-390.png) | Saved definitions and metric selection |
| Scheduled reports | [1440](b6-17-scheduled-reports-1440.png) | [390](b6-17-scheduled-reports-390.png) | Schedule tabs and empty state |
| Workflow notices | [1440](b6-18-workflow-notices-1440.png) | [390](b6-18-workflow-notices-390.png) | Unread filter and empty state |

The keyboard pass covers sign-in, mobile drawer focus return, feedback detail, ticket sections and report drill-down. The sticky desktop sidebar test scrolls a long report and checks its viewport position and height. Contrast was reviewed visually. Automated axe-core analysis awaits dependency approval.

- [7-day Trends](b6-trends-7-1440.png), [30-day Trends](b6-trends-30-1440.png), and [sparse Trends](b6-trends-sparse-1440.png). The first two use deterministic synthetic chart values. The sparse chart uses the real scoped API.
- [Tamil row and preview at 1440](b6-feedback-tamil-1440.png) and [390](b6-feedback-tamil-390.png).


### Ticket detail follow-up

The desktop and mobile captures for Workspace, Cases, Tickets, Ticket Work, Evidence, Activity, and Tamil feedback were refreshed. The routing walkthrough verifies the ticket H1, breadcrumb, return to case, enabled workflow stages, and one primary action in Next Step. Save draft, Acknowledge ticket, and Start investigation share a row at both viewport widths. The Tickets pill counts breached deadlines and uses a red style when the count is positive. Zero retains the neutral style.
