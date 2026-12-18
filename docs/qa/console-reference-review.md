# Console design review, 17 December 2026

The numbers below follow the supplied staff redesign archive in order. The HTML is the source of typography, colours and component dimensions. The PNGs show sample states. Production pages use permitted records, configured options, and the current date. Names, counts and private content in the references are not fixtures. Visual review covers composition and controls, with differences recorded below. It does not certify pixel identity.

## Reference map

| No. | Screen and way to open it | Visual comparison and behaviour |
| --- | --- | --- |
| 1 | Workspace, / | Greeting, four report cards, urgent work and highlights. Personal cases and restricted-role fallbacks remain. |
| 2 | /dashboards | Role picker, attention panel and metric cards. Roles come from the session. |
| 3 | /workflow-notices, List | Individual rows with ticket links and read actions. |
| 4 | /feedback-inbox, select feedback | Inbox and preview columns, status chips and triage controls. Filters remain available. |
| 5 | /feedback-analysis, select a review | Review queue beside recommendations and human decision controls. |
| 6 | /feedback-channels | Channel cards and a creation form. Empty state when no channel exists. |
| 7 | /casework?view=cases | Queue tabs, filters, owner and status columns. |
| 8 | /casework?view=tickets | List and board switch, scoped filters, deadlines and assignees. |
| 9 | Ticket, Work | Workflow steps, original context, next action and deadline rail. |
| 10 | Ticket, Evidence | Shared header and deadlines, attachment panel and empty state. |
| 11 | Ticket, Activity | Shared header, activity timeline and internal comments where allowed. |
| 12 | /reports | Attention list beside dark volume panel, headline cards below. |
| 13 | /reports?view=queues | Linked queue counts and exception emphasis. |
| 14 | /reports?view=outcomes | Outcome cards use real numerators and denominators. |
| 15 | /reports?view=trends | Trend chart and sentiment breakdown. Sparse data produces fewer bars. |
| 16 | /reports?view=metrics | Searchable grouped metric directory. |
| 17 | /report-builder | Saved definitions and an editable report form. |
| 18 | /scheduled-reports | Schedule tabs, request action and empty state. |
| 19 | /staff | Directory table, search and status filters. Opening a profile uses the existing detail view. |
| 20 | /staff, Roles and permissions | Grouped role index, permission matrix and protected administrator guidance. |
| 21 | /management-assistant | Suggested questions, filters, answer and sources. Uses supported questions only. |
| 22 | /workflow-policies | Escalation cards and version list with preview and draft actions. |
| 23 | /operations | Health, retention and audit sections. |
| 24 | /integration-connections | Disabled Google notice and configured connection list. |
| 25 | /notification-templates | Template list, editor and preview. |
| 26 | /workflow-notices, By ticket | Grouped notices, per-ticket context and unread actions. |
| 27 | /login | Dark brand column, white sign-in panel, show password control, policy note. Compact card through 820px. |
| 28 | Sign in, MFA | Verification mark, six boxes backed by one autofill input, recovery and back links. |
| 29 | /forgot-password | Request form and neutral response following submission. |
| 30 | Reset link | Two password fields and length and confirmation checks. Email field appears if the link omits it. |
| 31 | /feedback | Progress, configured four-choice radio tiles, stars, branch, message and optional upload. The form does not invent services or questions. |
| 32 | Continue to contact | Optional email and required consent, anonymous path and back action. |
| 33 | Request verification | Six code boxes and change-email action. |
| 34 | Feedback receipt | Success mark, private reference, copy action, next steps and tracking link. |
| 35 | /track, authenticated | Case status, progress steps, customer update and actions. |
| 36 | Send a message | Separate conversation with incoming and outgoing bubbles and reply composer. |
| 37 | Review resolution | Resolution summary, decision and satisfaction rating. Uses the existing decision selector. |
| 38 | Choose reopening | Reason, satisfaction, back and explicit submission. There is no customer attachment endpoint for this decision. |
| 39 | Work, Assign ticket | Right drawer, scoped department and assignment choices, mandatory reason and explicit save. |
| 40 | Record feedback and New case | Two separate modal forms, each with its own validation and cancel action. |
| 41 | Reassign, timer exception, role removal | Shared modal treatment. Reassignment uses the assignment drawer. Pause and resume require an eligible timer. Role retirement requires confirmation. |
| 42 | Select a case | Progress, linked feedback, owner and departmental tickets are organised into sections. |
| 43 | Case, Resolution | Response editor, approvals and customer conversation, accessible only for eligible cases. |
| 44 | /reports?metric=validation_pending | Validation status tabs on scoped report results. The reporting date range applies. |
| 45 | /setup?step=organisation | Industry tiles use allowed installation values. Selection is reviewed in settings and requires explicit save. |
| 46 | Workflow policies, Deadlines (SLA) | Versioned milestones, working minutes and escalation intervals. Changes use Copy as draft. |
| 47 | /improvement, select plan | Progress, linked tickets, action counts, root cause, monitoring and review. |
| 48 | Ctrl or Command + K, bell | Command dialog, shortcuts, scoped search results, notification popover and empty states. |
| 49 | /settings | Grouped profile fields and live brand preview. Only supported fields can be saved. |
| 50 | /organisation | Branch picker, hierarchy, departments and editing controls. |
| 51 | /organisation?section=categories | Searchable taxonomy for the selected branch. |
| 52 | /operations?section=ai | Read-only engine status and threshold from the operational API, with review link. |
| 53 | /operations?section=retention | Actual retention preview, deferrals, recent runs and consent guidance. Policy approval and customer deletion requests have no backing workflow here. |
| 54 | /operations?section=audit | Filterable audit history with paging. No unsupported CSV action. |
| 55 | /recognition | Stage filters on this page, recommendations and personal recognition. Decisions remain individual. |
| 56 | /casework?view=kanban | Six lanes on wide screens, stacked responsively. Workflow changes stay inside tickets. |
| 57 | /casework?view=tickets&queue=escalations | Overdue or due within one hour among running timers on the current page. No manual escalation trigger. |
| 58 | Staff, Roles and permissions, Create role | Editable permission matrix, scope, filters and review guidance. Grants are limited to server-supplied permissions. |
| 59 | /account | Identity, authenticator status, password and notification preferences. Session revocation uses the existing action. |
| 60 | Phone workspace | Dark header and compact task cards. Available reports and creation shortcuts are preserved. |
| 61 | Phone ticket | Status, owner and next action, with Add note opening the internal comment field for authorised staff. |
| 62 | /feedback, Tamil | Tamil text, translated configured choices and Tamil font. Only enabled languages and approved copy are shown. |

## Checks run

- npm run typecheck, npm test (16 passed), npm run build and git diff --check passed.
- npm run test:e2e -- tests/browser/department-scope.spec.ts tests/browser/staff.spec.ts --grep 'department workspace|staff sign-in and recovery' --reporter=line passed six checks across the three viewport profiles. These used isolated PostgreSQL with synthetic records.
- Local Playwright capture and retries covered 1–62 at 1440×900, 768×1024 and 390×844. Compared contact sheets with the supplied images, including the phone layouts. The inventory counts routes and visual states, not every interaction or every permission combination. Some lists showed empty states. Portal and improvement detail used intercepted synthetic responses. Recovery email delivery was simulated. The role retirement confirmation was not independently exercised.
- Recaptured ticket sections, drawers and case views after layout changes. An intermittent Add note focus failure led to moving heading focus ahead of the related case request. A targeted Chromium check using synthetic responses passed at 320, 390 (three runs), 768 and 1440 px after that change. The full inventory predates that focus fix.
- Checked the deployed login in Chromium at all three profile widths without horizontal overflow. Verified Laravel PostgreSQL connectivity with SELECT 1 and the sessions table. Compared each of the 62 served JS and CSS files with the final local build byte for byte. No authenticated testing against the existing database.

The capture scripts were temporary local tools. No screenshots, test identities or authentication material are included in Git. No API contract changed.

## Side-by-side review, 18 December 2026

Compared all 62 supplied images in paired contact sheets with synthetic Chromium captures. Matched viewport dimensions to half the reference PNG pixel dimensions for full screens. Compared the assignment drawer separately and inspected individual dialogs for the composite examples. Recaptured after revisions. A local HTML viewer loaded all 62 pairs plus the second form and bell popover. The images are excluded from Git.

Adjusted sign-in and recovery spacing, ticket context and section tabs, queue filters, dashboard cards, report spacing, the setup grid, portal steps, the Tamil header and phone layouts. Keyboard labels remain available for the compact filters. No API or database schema changes.

The comparisons are qualitative. Differences remain in the dashboard role picker state, list contents and empty states, ticket actions, the extra navigation in setup, and the configured Tamil form. Screens 40, 41 and 48 are composite examples. The preview includes separate forms on 40, the timer exception on 41 and search and notifications on 48. The role retirement dialog is not captured. The portal and plan detail use synthetic API responses.

- npm run build, npm run typecheck, npm test (16 passed) and git diff --check passed.
- npm run test:e2e -- tests/browser/department-scope.spec.ts tests/browser/staff.spec.ts --grep 'department workspace|staff sign-in and recovery' --reporter=line passed six checks with temporary PostgreSQL fixtures. Initially the notice assertion found both the header and list copies. Scoped that assertion to the notices region and retained the page-wide exclusion check.
- Chromium loaded the local login at 1440×900, 768×1024 and 390×844 without horizontal overflow. Laravel connected to the existing Compose PostgreSQL database. The login bundle and 62 served script and style files matched the final build after stopping the isolated QA services.
