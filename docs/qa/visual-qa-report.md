# Visual QA report

Sprint 0 produced design specifications and a screen inventory. Screen screenshots and visual findings will begin with an implemented interface. Capture 1920×1080, 1440×900, 1280×800, 768×1024 and 390×844 views in Playwright. Include stable fixtures for table density, word wrapping, navigation, status, chart accessibility, skeleton, empty and error states. Review typography, contrast, spacing, overflow, focus and mobile interactions manually. Each report entry needs screen, role, state, viewport, screenshot, defect, owner and recheck result.

## Sprint 1 foundation

Playwright covers 1440×900, 768×1024 and 390×844 using synthetic staff. It captures sign-in, password recovery, password reset, MFA challenge, workspace, account and organisation settings. It checks the initial keyboard focus, sign-in layout overflow, anonymous-route redirection, navigation disclosure, and the verified administrator save and logout flow.

Screenshots are generated under test-results and uploaded by the CI workflow. The intended checks for 1920×1080, 1280×800 and full screen-reader behaviour remain part of pilot visual and accessibility QA.

The local Chromium run passed all nine tests and generated 21 captures. Manual spot checks covered form alignment, field wrapping, focus outline, navigation and the settings layout at representative widths.

## Sprint 2 organisation and access

The organisation and staff browser flows passed at 1440×900, 768×1024 and 390×844. Playwright generated organisation-structure and staff-administration screenshots at each width with synthetic records. Manual spot checks reviewed desktop and tablet structure, and mobile staff invitation and role controls for hierarchy, wrapping and readability. Editors open before the directory and focus the first field so long department lists do not obscure a new form. Advanced screen-reader and pilot checks remain scheduled.

## Sprint 3 feedback intake

Playwright covered the public QR form, staff channel configuration, scoped inbox and Kanban at 1440×900, 768×1024 and 390×844. Screenshots are under test-results/sprint-03 in the local run. Manual spot checks reviewed mobile form wrapping and consent, tablet QR controls, and desktop filters and Kanban. The channel checkbox now normalises database booleans, and the responsive rerun checks its initial state. The local tests exercised anonymous submission and staff triage. External iframe embedding and the full screen-reader audit remain planned checks.

## Sprint 4 classification review

Playwright completed the classification correction flow at 1440×900, 768×1024 and 390×844. The review screenshots show the original recommendation and a saved correction with its reason. Manual spot checks reviewed desktop queue rows and mobile readability of the original recommendation, decision and history. Browser fixtures used PHP fallback, and the private rules service was validated separately from the Compose worker.

## Sprint 5 case and ticket workspace

Playwright passed the casework flow at 1440×900, 768×1024 and 390×844. Screenshots cover a parent case with two departmental tickets, a resolved ticket with investigation and activity, and the paginated Kanban view. Visual review covered the desktop case summary, tablet board and mobile ticket detail. The browser regression checks confirm a fresh parent projection after a ticket update and preserve investigation entry while a status request is in progress.

## Sprint 6 workflow and deadlines

Chromium passed all nine cases at 1440×900, 768×1024 and 390×844. The verified staff flow published a policy, recorded a follow-up and opened a verified ticket from its notice. Screenshots in `test-results/sprint-06-verified` show the policy editor and ticket deadlines at all three widths. Visual review covered the desktop editor and the ticket deadline rows on tablet and mobile.

## Sprint 7 response approval and release

Chromium passed all nine cases at 1440×900, 768×1024 and 390×844. The casework flow uses separate author and reviewer sessions, exercises the release guard and confirms a released private message in the customer preview. Captures are in `test-results/sprint-07-verified`. Visual inspection covered the desktop draft, tablet release error and mobile preview.

## Sprint 8 customer portal

Chromium passed all nine cases at 1440×900, 768×1024 and 390×844. The synthetic customer opened the case with an anonymous receipt, read the released response, replied and requested reopening. Staff then read the reply and reason. The three portal captures in `test-results/sprint-08` were visually reviewed for wrapping and readable actions.

## Sprint 9 reports and actions

Chromium passed all nine cases at 1440×900, 768×1024 and 390×844. The browser workflow covered a branch filter, response coverage with no satisfaction rating, keyboard focus on the drill-down heading, CSV download and navigation to the underlying case. Visual review covered desktop summary cards and tablet and mobile detail layouts. Captures are under `test-results/sprint-09-verified`.

## Sprint 11 keyboard and pilot viewports

The synthetic staff and customer journey ran at 1920×1080, 1440×900, 1280×800, 768×1024 and 390×844. The checks cover skip-link activation, main-content focus on navigation, scroll reset, report drill-down focus and overflow at the tested widths. The wide reporting view and compact customer portal were visually reviewed. Captures are under `test-results/sprint-11-verified`. Screen-reader review remains a human sign-off item.

## Sprint 12.1 improvement plans

Chromium passed all nine cases at 1440×900, 768×1024 and 390×844. The staff journey exercised plan creation, the related-ticket link, action completion and monitoring dates. The monitoring captures in `test-results/sprint-12-capa` were visually reviewed at all three widths.

## Sprint 12.2 recognition

Chromium passed all nine cases at 1440×900, 768×1024 and 390×844. The approval captures were visually reviewed at all three widths. The staff journey also confirmed that the recipient could follow the approved notice to personal recognition.

## Sprint 12.3 scheduled reports

Chromium passed all nine cases at 1440×900, 768×1024 and 390×844. The staff flow requested a schedule in one session and approved it in another. The three approval captures in `test-results/sprint-12-scheduled-reports` were visually reviewed.

## Sprint 13.1 management assistant

Chromium passed all nine cases at 1440×900, 768×1024 and 390×844. The staff flow opened the assistant from an improvement plan and followed a filtered answer to the report drill-down. Captures in `test-results/sprint-13-assistant` were visually reviewed at all three widths.

## Sprint 13.2 workflow designer

Chromium passed nine cases at 1440×900, 768×1024 and 390×844. The workflow journey previewed a published version, removed a required path, checked the validation message, restored the path and published a valid draft. Designer captures in `test-results/sprint-13-workflow-designer` were visually reviewed at all three widths.

## Application-wide UI audit

### Method and coverage

Used the disposable Playwright SQLite fixture server with synthetic data and Chromium at 1440×900, 768×1024, and 390×844. Captures include route entry and populated workflows. The inventory verifies a visible page title, settled staff loading states, and no document-level horizontal overflow. The underlying application migration, API, permissions and business rules were outside this visual change.

| Screen family | Reviewed routes and states | Finding and refinement |
|---|---|---|
| Staff access | Sign-in, authenticator, password recovery and reset, invitation, SSO unavailable fallback | Entry cards had excessive vertical dead space on compact screens and weak button hierarchy. Shared entry primitives now bring forms into view and give primary actions consistent targets. |
| Workspace and administration | Workspace, account, organisation settings, guided setup, structure, staff, operations, integration connections, notification templates and workflow policies | The long rail made daily work difficult to find and displaced mobile content. Grouped links and collapsed narrow navigation reveal the page sooner. White panels, consistent controls and the removal of the perimeter focus outline improve scanning. |
| Service operations | Inbox, AI classification review, feedback channels, case list, ticket list and Kanban, parent case, ticket detail, deadlines, response review, notices | View buttons competed with the case-creation action. The casework toolbar separates them. List state and urgency use compact labels with readable text. Row metadata remains readable and wraps at narrow widths. |
| Performance | Reports and actions, executive and branch role dashboards, report builder, scheduled reports, improvement plans, recognition and management assistant | Action queues were below diagnostic cards. The new layout promotes drill-downs, aligns comparable values, adds a compact dashboard period and role header, prioritizes nonzero exception metrics, and keeps chart values and denominators readable alongside bars. |
| Public intake and resolution | Direct feedback, QR feedback, widget, Tamil questions, email verification, attachment, receipt, tracking sign-in, case messages, reply, decision and reopening | Tracking gave the resolution decision the same visual weight as replying. The decision now follows the response and precedes the reply form. On mobile, headings and fields start near the top, primary buttons span the panel, and case identifiers wrap. |

The audit covers implemented screens and the representative states above. Live enterprise SSO, cross-device hardware and assistive-technology verification require their respective environments. Chromium screenshots are viewport evidence and do not substitute for those checks.

Spot-checked contrast on the shared palette. Body text, muted text, primary action, selection, error and urgency ranged from 6.50:1 to 15.80:1. Control borders measured 3.64:1 and the focus ring 5.99:1 against white.

### Verification results

- The default Chromium suite passed 21 checks. The three edition-specific checks were skipped there and passed in a separate Standard run.
- The matched inventory covers 32 screen states per viewport. Existing populated workflow captures add case creation and closure, ticket deadlines, response review, dashboards, comparison and customer reopening.
- SQLite passed 70 backend tests with one PostgreSQL-only test skipped. The two frontend unit tests, TypeScript, Vite, and PHP formatting checks passed.
- The screenshot gallery is under `test-results/visual-audit/index.html` in the local checkout. Re-run the inventory with `npm run test:e2e -- tests/browser/visual-inventory.spec.ts`.

## Modern workspace refresh

Reviewed the branded sign-in, staff workspace, feedback inbox, ticket board and reporting surfaces in Chromium at 1440×900, 768×1024 and 390×844. The reduced mobile layout preserves the sign-in form and menu disclosure. Board counts reflect the current page. Report action cues use existing permission-scoped counts. The screen inventory and workflow suite passed 22 checks with five edition or viewport-specific skips. TypeScript, both frontend unit tests, and the Vite build passed. The rebuilt local Docker application passed readiness. Final screenshots are under `test-results/modern-ui-final`.

## Workflow-focused UI refresh

The workspace now opens assigned tickets and unreviewed feedback directly. At tablet and mobile widths, the avatar and navigation sit in one header. The inbox shows applied search and filter chips. Case detail gives closure blockers prominence and separates overview, departmental tickets, resolution and activity. Closing a case opened from the queue returns focus to its row.

Role dashboards and Reports surface exceptions ahead of the general metrics. Reports shows the prior feedback count when period comparison is available. Staff and integration creation forms open on demand. Guided setup shows progress for steps with measurable requirements. Scheduled reporting separates pending, active, disabled, and completed runs. The customer portal presents both sides of the conversation in chronological order.

The visual baseline is `test-results/report-navigation-final`. Updated captures are in `test-results/workflow-ux-verified` at 1440×900, 768×1024, and 390×844. The fixtures are synthetic. Follow-up coverage includes production-volume queue density, physical device and assistive-technology checks, and further chart, improvement-plan and recognition refinements.

The main Chromium suite passed 22 checks with five edition or viewport-specific skips. The separate Standard run passed all three checks. SQLite passed 73 tests with one PostgreSQL-only skip. TypeScript, both frontend unit tests, the Vite build, and `git diff --check` passed. The local Compose readiness endpoint returned HTTP 200 and the workspace served the rebuilt assets.

## Light console redesign

The white navigation rail and teal palette apply across the staff console. The workspace performance panel uses the authenticated role dashboard API and links each displayed metric to its underlying report records. Reports compares feedback counts against a common scale and places actionable queues alongside the comparison on wide displays. Narrow displays keep the queue before the comparison. Standard edition shows current feedback without a period comparison.

Spot-checked the new palette. Teal buttons and links against white measured 7.04:1, sidebar text against white 9.19:1, muted canvas text 5.83:1, comparison annotations against deep teal 9.47:1, and amber action labels 7.47:1. Control borders against white measured 3.33:1.

Focused Chromium checks passed at 1440×900, 768×1024, and 390×844. They covered the workspace snapshot, metric link to underlying records, return to overview, period comparison, and document width. Captures are under `test-results/console-focused`. TypeScript, both frontend unit tests, the production build, `git diff --check`, and local Compose readiness passed. The broader browser rerun encountered timeouts and was stopped.

## Staff administration workspace

The previous Staff screen placed the role catalogue and editor below the directory. The revised screen gives the directory the full width by default and opens staff details beside it on desktop or above it on smaller screens. Roles and permissions has its own view with one selected role and a filterable custom-role editor. The permission checklist scrolls independently so Save and Cancel remain below the checklist. The application continues to use the existing staff, grants and custom-role endpoints.

Compare the previous Staff capture in `test-results/staff-access-final` with `staff-directory.png`, `staff-administration.png` and `custom-role-editor.png` under `test-results/staff-workspace-verified`. The Chromium projects use synthetic records at 1440×900, 768×1024 and 390×844.

The rebuilt frontend passed all nine cases in `npm run test:e2e -- tests/browser/staff.spec.ts`. The scenarios included keyboard access to sign-in and recovery, staff search and status filtering, custom role creation and staff role grants. Visual review covered the desktop directory, tablet staff details and mobile staff details and role editor. The local Docker readiness endpoint returned OK after the final rebuild.

## Shared UI density and motion

The inventory covers 22 staff destinations, public entry and authentication screens, and the embedded feedback widget. The shared CSS tightens spacing, widens record collections where needed, and defines consistent surfaces, controls and short transitions. Motion runs only when the browser reports no reduced-motion preference.

Organisation structure uses a branch toolbar, separate department and service category tables, and eight rows per page. Search covers both names and codes for departments and service, category and department names for categories. Add and edit actions use a native modal with keyboard dismissal and focus restoration. Operations, Recognition, Organisation settings and Report Builder make better use of desktop width and stack on narrower screens. Report Builder caps the height of the metric picker so the Run and Save controls remain close to the form.

The five Chromium inventory projects cover 390×844, 768×1024, 1280×800, 1440×900 and 1920×1080. Screen captures from synthetic fixtures are under `test-results/ui-redesign-final`. Staff workflow captures show populated organisation tables under `test-results/ui-redesign-verified`. The user-provided Organisation structure screenshot served as the reference for the previous layout.

The visual inventory passed all five Playwright projects and captured 160 images. The staff suite passed all nine cases across desktop, tablet and mobile. TypeScript, two Vitest cases, the Vite build and Git whitespace checks passed. A Chromium check on the local sign-in verified that the entrance animation is disabled with reduced motion and enabled with the default motion preference. The local Docker readiness endpoint returned OK and Organisation structure returned HTTP 200 after rebuilding.

## Direct staff account setup

The staff workflow passed all nine Playwright checks across desktop, tablet and mobile. The administrator creates a synthetic account with a branch role and sees that grant in the staff detail. The blank setup form was captured and reviewed at all three sizes under `test-results/staff-direct-create`. The PHP suite passed 78 tests with one engine-specific test skipped. The local Docker readiness check returned OK.

## Interface makeover

The shared staff shell, public entry surfaces, controls, selected states and record tables use the updated palette and elevation. Staff setup opens in a focused form with account details and role scope grouped separately. The browser scenario checks the form heading receives focus, the directory is hidden while editing, and Cancel restores focus to Create staff. My account, Feedback inbox, Feedback channels, Management Assistant and Notification templates have screen-specific layout changes. The visual inventory also checks all other registered staff, authentication and public destinations for rendering and horizontal overflow at each viewport.

The earlier staff creation captures in `test-results/staff-direct-create` provide the baseline for the side-by-side layout. Use `test-results/interface-makeover-verified` for the final screen inventory and `test-results/interface-makeover-staff-final` for the settled desktop Create staff capture. The three-viewport staff workflow screenshots are under `test-results/interface-makeover-staff`. Transitions respect the browser's reduced-motion preference. The screenshot suite disables animations when taking captures to show the settled layout.

All five final visual inventory projects passed and produced 160 screenshots. The staff workflow passed nine checks across desktop, tablet and mobile, and the final desktop rerun passed all three checks after the Feedback channels and Management Assistant refinements. TypeScript, both frontend unit tests and the Vite build passed. The local readiness endpoint returned OK, and Chromium confirmed the entry animation switches off when reduced motion is enabled.

## Staff navigation grouping

The sidebar groups frequent destinations under Daily work, Insights and improvement, and People and organisation. System settings uses a keyboard-operable disclosure for administrative tools and opens automatically on a system page. Related feedback and reporting pages keep their parent section highlighted. Browser workflow evidence and the workspace capture are under `test-results/sidebar-navigation`.

## Module submenus and ticket views

Casework exposes separate Cases and Tickets links. Tickets opens in List view and provides a List and Kanban switch. The staff workflow uses the sidebar to move from a case to the ticket list, then opens Kanban and checks that the resolved lane is visible. Feedback, Reporting and Organisation expose related destinations in keyboard-operable submenus. Standard edition checks confirm Enterprise-only links remain absent when the relevant submenus are open. The visual review inspected the active Casework submenu, ticket controls and card layout. The final settled Kanban captures are under `test-results/module-submenus-final`.

## Automatic feedback follow-up

The PHP feature test submits synthetic customer feedback covering a 4/5 rating, a 5/5 suggestion, a 5/5 complaint, and 5/5 praise. It verifies one case per qualifying record across repeated job runs, a ticket only for identified departments, case links in both staff detail endpoints, and no automatic customer responses. The Python suite passed 13 tests. The rules matched the expected overall sentiment and aspect sets for all 45 examples across the existing synthetic evaluation, pilot and readiness fixtures after rule tuning. These fixtures are regression evidence and do not establish calibrated confidence or performance on unseen production data.

## Context-aware complaint recommendations

The healthcare profile distinguishes admission delays, room hygiene and nursing conduct. The PHP fallback and private rules service both pass a synthetic multi-issue case that explicitly verifies three department routes and high priority. The PHP workflow also checks that an outdated, unreviewed recommendation can be requeued, that a duplicate request is rejected, and that a current recommendation cannot be requeued again.

On the 45 existing synthetic regression records, overall sentiment matched 45/45 and the complete aspect set matched 41/45 (91.1%) against the original labels. The four differences all used the new Nursing topic where the original labels used Staff. All 16 critical safety fixtures were detected, with zero false alarms among the 29 other fixtures. This is a regression set used during development. Measuring deployment accuracy requires a separate labelled sample.

## Focused classification review

The review workspace puts the recommendation, suggested departments and unresolved routing at the top. Long source feedback, saved decisions and classifier diagnostics open on demand. The queue has its own view, and Back to queue restores focus to its heading. Playwright checks that the main review receives keyboard focus, diagnostics stay collapsed until opened, a correction saves and appears in history, and the queue returns on exit. A saved decision displays as a summary with a Revise review action. The settled review captures are under `test-results/compact-classification-final`.

### Feedback-to-resolution visibility

- `php artisan test --compact` passed with 81 tests, 1 skipped and 1,453 assertions. Pint, `npm run typecheck`, `npm run build` and `git diff --check` passed.
- `npm run test:e2e -- tests/browser/staff.spec.ts` passed all 9 tests with the local synthetic fixture server and Chrome. The staff flow checks the source link, mandatory ticket blockers and the customer response. The customer flow checks the confirmation prompt and the reopened status.
- Inspected `case-progress.png` and `customer-portal.png` at 1440×900, 768×1024 and 390×844 in `test-results/case-progress`. Links and actions wrap within the mobile layout.

### Automatic departmental routing

- `php artisan test --compact` passed with 82 tests, 1 skipped, and 1,475 assertions. Coverage includes multi-department routing before review, category mapping, repeated processing, routing decisions and cross-branch and cross-department denials.
- `YAANDU_ROUTING_FIXTURE=1 npm run test:e2e -- tests/browser/routing.spec.ts` passed on desktop, tablet and mobile. The scenario confirms case acceptance, ticket rejection, feedback visibility, and the rejection indicator in the parent case.
- Screenshots are in `test-results/automatic-routing-verified`. The case and ticket views were checked for legibility and mobile overflow with synthetic feedback.
- The existing staff and customer regression suite, `npm run test:e2e -- tests/browser/staff.spec.ts`, also passed all 9 scenarios across the three viewports. Type checking, production build, Pint and `git diff --check` passed.

### Bulk staff creation and role management

- `php artisan test --compact` passed with 84 tests, 1 skipped, and 1,508 assertions. New checks cover mixed scopes, all-or-nothing creation, duplicate email handling, credential protection, and role deletion safeguards.
- `npm run test:e2e -- tests/browser/staff-bulk.spec.ts` passed all 3 desktop, tablet, and mobile scenarios after correcting a test selector. The flow covers spreadsheet paste, scoped account creation, role creation, editing, and deletion.
- Reviewed the bulk form and role confirmation screenshots in `test-results/staff-bulk-verified`. Password inputs are masked in screenshots. Both screens passed horizontal overflow checks.
- Pint, TypeScript, the production frontend build, and `git diff --check` passed.

### Staff directory and account views

- `php artisan test --compact` passed with 85 tests, 1 skipped and 1,517 assertions. The new profile test checks protected accounts, email uniqueness and invalidation of old password-reset and remember-me credentials.
- `npm run test:e2e -- tests/browser/staff.spec.ts tests/browser/staff-bulk.spec.ts` passed all 12 scenarios after the directory assertion was updated to search across paginated results.
- Inspected directory and separate account screenshots at desktop, tablet and mobile widths in `test-results/staff-profile-verified`. The browser scenarios verified profile editing, deactivation and reactivation, return focus, and custom role management. Type checking, production build, Pint, OpenAPI YAML parsing, and `git diff --check` passed.

### Direct staff editing and administrator password reset

- `php artisan test --compact` passed with 86 tests, 1 skipped and 1,530 assertions. Coverage includes protected accounts, confirmation validation, credential invalidation, and audit recording.
- `npm run test:e2e -- tests/browser/staff.spec.ts` passed all 9 desktop, tablet and mobile scenarios. The workflow opens edit and reset directly from the directory and saves a replacement password for synthetic staff. Reset form screenshots were captured before entering the password.
- Type checking, production build, Pint, contract parsing and `git diff --check` passed. The local Docker readiness endpoint returned OK, and the served bundle and route list include the reset controls.

### Industry-neutral staff roles

Type checking, production build, and `git diff --check` passed. The bulk staff Playwright workflow passed on desktop, tablet, and mobile with the renamed role options, mixed scopes, and custom role management. Screenshots are in `test-results/generic-staff-roles`.

### Feedback detail and contextual triage

The staff Playwright suite passed all 9 desktop, tablet and mobile scenarios. The workflow verifies that the inbox stays hidden while detail is open, a synthetic classifier response prefills the triage editor, and an empty note cannot be submitted. Type checking, production build and the backend suite passed with 88 tests and 1 skipped.

### Feedback and casework handoffs

- `npm run typecheck`, `npm run build` and `git diff --check` passed.
- `php artisan test --compact` passed 88 tests with one skipped.
- `YAANDU_ROUTING_FIXTURE=1 npm run test:e2e -- tests/browser/routing.spec.ts` passed on desktop, tablet and mobile. Reviewed synthetic ticket screenshots at all three sizes. The routing test checked the case and ticket links, accept and reject actions, and viewport overflow.
- The local Docker build was rebuilt and `/health/ready` returned `{"status":"ok"}`.
- `npm run test:e2e -- tests/browser/staff.spec.ts` passed all nine checks against the final build, including keyboard sign-in, ticket investigation, verification, SLA milestone and customer response on desktop, tablet and mobile. An earlier run overlapped a frontend rebuild and failed at the QR image check. The clean rerun passed.

### Daily work and escalation

- `npm run typecheck`, `npm run build` and `git diff --check` passed.
- `php artisan test --compact` passed 88 tests with one skipped. Scoped casework filters and executive escalation notice visibility were checked.
- `npm run test:e2e -- tests/browser/staff.spec.ts` passed all nine checks on desktop, tablet and mobile. Reviewed synthetic workspace screenshots at each size. Browser checks included keyboard login, the dashboard's direct links, the active ticket filter, published workflows and the case resolution journey.
- Local Docker images were rebuilt and localhost readiness returned `{"status":"ok"}`.

### Workflow notice context

- `npm run typecheck`, `npm run build` and `git diff --check` passed.
- `php artisan test --compact` passed 88 tests with one skipped. The notice test covers case visibility for department staff and metadata redaction for executive-only notices.
- `npm run test:e2e -- tests/browser/staff.spec.ts` passed all nine checks. Verified the ticket title, current status, case link and read action using synthetic notices across desktop, tablet and mobile.
- Rebuilt the local Docker images and received `{"status":"ok"}` from localhost readiness.

### Organisation profile and staff appearance

- Type checking, frontend build and Git diff checks passed. The backend suite passed 89 tests with one skipped.
- A focused Playwright check saved a synthetic address, website, contact details, font, accent and raster logo, then reloaded settings and checked for horizontal overflow. It passed on desktop, tablet and mobile.
- Rebuilt the local Docker images, applied the organisation profile migration and confirmed local readiness.
