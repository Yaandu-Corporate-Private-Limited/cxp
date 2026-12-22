# C0 — Screen audit

18 December 2026 · baseline `55a87fd` · [Implementation plan](redesign-plan-2.md) · [Capture history](../qa/console-reference-review.md)

**62 reference screens have an existing page, state or partial equivalent.** 41 require alignment, 12 need stronger evidence and 9 have an outstanding capability or launch dependency. No screen has been signed off as pixel-identical. Counts describe the leading issue per reference. Other issues can coexist.

The numbered inventory follows the supplied PNG archive and prior review order. Each heading gives the exact archive filename. The brief says 61 artboards. Both notices views and the Tamil draft have independent references. Composite examples remain single rows with separate checks.

**Align** means a layout, interaction or state discrepancy is visible or supported by code inspection. **Verify** means the principal gap is an untested state, sparse fixture or masked content. **Dependency** means part of the requested outcome needs a contract, policy or language decision. Continue with the supported portion. The linked files are the main Vue owners, with the shared shell in [Workspace](../../resources/js/views/Workspace.vue). API families are relative to `/api/v1/` except paths starting with `/`. Placeholders stand for authorised records. These are source mappings, not successful live requests.

## Index

| Batch | Screens |
|---|---|
| C3 | [48](#screen-48) |
| C4 | [27](#screen-27), [28](#screen-28), [29](#screen-29), [30](#screen-30) |
| C5 | [31](#screen-31), [32](#screen-32), [33](#screen-33), [34](#screen-34), [35](#screen-35), [36](#screen-36), [37](#screen-37), [38](#screen-38) |
| C6 | [62](#screen-62) |
| C7 | [01](#screen-01), [02](#screen-02), [03](#screen-03), [26](#screen-26) |
| C8 | [04](#screen-04), [05](#screen-05), [06](#screen-06) |
| C9 | [07](#screen-07), [08](#screen-08), [09](#screen-09), [10](#screen-10), [11](#screen-11) |
| C10 | [39](#screen-39), [40](#screen-40), [41](#screen-41) |
| C11 | [42](#screen-42), [43](#screen-43), [44](#screen-44), [56](#screen-56), [57](#screen-57) |
| C12 | [12](#screen-12), [13](#screen-13), [14](#screen-14), [15](#screen-15), [16](#screen-16), [17](#screen-17), [18](#screen-18) |
| C13 | [19](#screen-19), [20](#screen-20), [21](#screen-21), [22](#screen-22), [23](#screen-23), [24](#screen-24), [25](#screen-25) |
| C14 | [45](#screen-45), [46](#screen-46), [47](#screen-47) |
| C15 | [49](#screen-49), [50](#screen-50), [51](#screen-51), [52](#screen-52), [53](#screen-53), [54](#screen-54), [55](#screen-55) |
| C16 | [58](#screen-58), [59](#screen-59) |
| C17 | [60](#screen-60), [61](#screen-61) |

## Screen 01

**Workspace.png** · Align · C7

- Open `/` · [DailyWork](../../resources/js/components/DailyWork.vue)
- Data from `reports`, `reports/tickets_overdue`, `cases`, `feedback`
- **Finding** — Four cards and ring exist. The action area shows empty tables and the new-feedback priority split lacks scoped totals.
- **Acceptance** — Show one row per reachable overdue ticket. Test duplicate milestones, zero denominator and restricted fallback. Omit unavailable splits.

## Screen 02

**Role dashboards.png** · Align · C7

- Open `/dashboards` · [RoleDashboards](../../resources/js/views/RoleDashboards.vue)
- Data from `role-dashboards`
- **Finding** — Role selector was closed. Intro and attention areas stack above a taller metric grid. Closed-loop bars need compatible denominators.
- **Acceptance** — Open selector with selected role marked. Verify progress against the same period and omit unknown ratios.

## Screen 03

**Notices.png** · Verify · C7

- Open `/workflow-notices · List` · [WorkflowNotices](../../resources/js/views/WorkflowNotices.vue)
- Data from `workflow-notices`
- **Finding** — Empty feed hides the intended row hierarchy. The bell and list repeat notice text.
- **Acceptance** — Seed read and unread notices. Check per-row links, focus and mark-read updates in both surfaces. Limit claims to returned records.

## Screen 04

**Feedback inbox.png** · Align · C8

- Open `/feedback-inbox · select record` · [FeedbackInbox](../../resources/js/views/FeedbackInbox.vue)
- Data from `feedback`, `feedback/:ref`, `feedback/bulk`
- **Finding** — Filter area pushes the queue down. Masked previews limit text review. Totals require complete results.
- **Acceptance** — Keep selection visible beside preview. Test long text, pagination, bulk permissions and unknown counts.

## Screen 05

**AI classification review.png** · Align · C8

- Open `/feedback-analysis · select review` · [FeedbackAnalysis](../../resources/js/views/FeedbackAnalysis.vue)
- Data from `feedback-analysis`, `feedback-analysis/:ref/review`
- **Finding** — The form dominates the preview. List excerpts and separate severity are unavailable in the current projection.
- **Acceptance** — Separate suggestion from decision. Test absent confidence, correction and queued analysis without invented badges.

## Screen 06

**Feedback channels.png** · Verify · C8

- Open `/feedback-channels` · [FeedbackChannels](../../resources/js/views/FeedbackChannels.vue)
- Data from `feedback-channels`
- **Finding** — Creation form is visible but the QR tile has no populated example in the capture.
- **Acceptance** — Create a synthetic channel in QA. Check QR, expiry explanation and permission-restricted creation.

## Screen 07

**Cases.png** · Align · C9

- Open `/casework?view=cases` · [Casework](../../resources/js/views/Casework.vue)
- Data from `cases`
- **Finding** — List uses more vertical space. Summary progress must reflect actual related tickets.
- **Acceptance** — Verify tabs, owner, progress and case links with zero, partial and complete departmental work.

## Screen 08

**Tickets list.png** · Dependency · C9

- Open `/casework?view=tickets` · [Casework](../../resources/js/views/Casework.vue)
- Data from `tickets`, `tickets/:ref/sla`
- **Finding** — Reference shows selected rows and a bulk toolbar. Current controls use individual assignment and page-scoped filters.
- **Acceptance** — Keep supported queue actions. Do not present bulk assign as executable. Check incomplete pages and eligible assignees.

## Screen 09

**Ticket detail · Work.png** · Align · C9

- Open `/casework?ticket=:ref · Work` · [TicketDetail](../../resources/js/casework/TicketDetail.vue)
- Data from `tickets/:ref`, `tickets/:ref/transition`, `tickets/:ref/sla`
- **Finding** — Extra context and links shift Next Step lower. Stepper uses reachable workflow states. Multiple actions compete on mobile.
- **Acceptance** — Prioritise one permitted next step, separate deadline rail and preserve pinned policy. Test blockers and alternate transitions.

## Screen 10

**Ticket detail · Evidence.png** · Verify · C9

- Open `/casework?ticket=:ref · Evidence` · [TicketDetail](../../resources/js/casework/TicketDetail.vue)
- Data from `tickets/:ref/attachments`
- **Finding** — Empty attachment area does not establish the populated evidence layout. Shared ticket header is taller.
- **Acceptance** — Exercise upload, scan pending, rejected file, verification evidence and authorised download in QA.

## Screen 11

**Ticket detail · Activity.png** · Verify · C9

- Open `/casework?ticket=:ref · Activity` · [TicketDetail](../../resources/js/casework/TicketDetail.vue)
- Data from `tickets/:ref`, `tickets/:ref/comments`
- **Finding** — Composer and timeline are present with sparse history. Rail and composer spacing differ.
- **Acceptance** — Test chronological history, long internal notes, keyboard submit and exclusion from the customer view.

## Screen 12

**Reports · Overview.png** · Align · C12

- Open `/reports` · [Reports](../../resources/js/views/Reports.vue)
- Data from `reports`, `reports/comparison/feedback_received`
- **Finding** — Scope row separates tabs and overview. Dark volume card and action grid sit lower.
- **Acceptance** — Compact the scope line. Check real period, comparison availability and zero-volume rendering.

## Screen 13

**Reports · Work queues.png** · Align · C12

- Open `/reports?view=queues` · [Reports](../../resources/js/views/Reports.vue)
- Data from `reports`, `reports/:metric`
- **Finding** — Scope controls and card density differ. Counts depend on report filters.
- **Acceptance** — Keep overdue and action colours distinct. Drill through with identical branch and period.

## Screen 14

**Reports · Outcomes.png** · Align · C12

- Open `/reports?view=outcomes` · [Reports](../../resources/js/views/Reports.vue)
- Data from `reports`, `reports/:metric`
- **Finding** — Outcome cards are present. Different fixture totals cannot demonstrate confirmation semantics.
- **Acceptance** — Separate acknowledged, resolved, confirmed and unconfirmed outcomes. Test missing denominators.

## Screen 15

**Reports · Trends.png** · Align · C12

- Open `/reports?view=trends` · [Reports](../../resources/js/views/Reports.vue), [ReportCharts](../../resources/js/views/ReportCharts.vue)
- Data from `reports/charts/:key`, `reports/comparison/:metric`
- **Finding** — Sparse series and the table change chart depth. The reference uses a compact chart beside a breakdown.
- **Acceptance** — Check axes, date labels, equivalent data table and missing days with a multi-day fixture.

## Screen 16

**Reports · All metrics.png** · Align · C12

- Open `/reports?view=metrics` · [Reports](../../resources/js/views/Reports.vue)
- Data from `reports`, `reports/:metric`
- **Finding** — Index grouping and column density differ from the reference matrix.
- **Acceptance** — Align group headings and drill-through links. Verify keyboard order and scoped export permissions.

## Screen 17

**Report builder.png** · Align · C12

- Open `/report-builder` · [ReportBuilder](../../resources/js/views/ReportBuilder.vue)
- Data from `report-builder`, `report-builder/preview`
- **Finding** — Saved items and extra selections extend the editor below the reference first fold.
- **Acceptance** — Keep title, measures and preview action in a compact hierarchy. Test invalid combinations and revision conflicts.

## Screen 18

**Scheduled reports.png** · Verify · C12

- Open `/scheduled-reports` · [ScheduledReports](../../resources/js/views/ScheduledReports.vue)
- Data from `report-schedules`
- **Finding** — Empty panel is flatter and lacks the reference’s centred action hierarchy.
- **Acceptance** — Make permitted creation discoverable from the empty state. Check existing, paused and restricted schedules without delivery.

## Screen 19

**Staff · Directory.png** · Align · C13

- Open `/staff · Manage` · [Staff](../../resources/js/views/Staff.vue)
- Data from `staff`, `staff/:id/status`, `staff/:id/grants`, `staff/grants/:id`
- **Finding** — Capture shows the directory without the selected Manage panel.
- **Acceptance** — Exercise list and detail side by side, narrow-screen return, disable reasons and grant isolation.

## Screen 20

**Staff · Roles and permissions.png** · Align · C13

- Open `/staff · Roles and permissions` · [Staff](../../resources/js/views/Staff.vue)
- Data from `staff`, `staff/roles`
- **Finding** — Role rail and matrix exist. Guidance consumes more height and the selected built-in state differs.
- **Acceptance** — Pin row and column context on scroll. Keep System administrator protected. Verify duplicate, custom edit and retirement separately.

## Screen 21

**Management assistant.png** · Align · C13

- Open `/management-assistant` · [ManagementAssistant](../../resources/js/views/ManagementAssistant.vue)
- Data from `management-assistant`
- **Finding** — Large inputs and prompt controls push the answer down compared with the reference.
- **Acceptance** — Group scope chips, question and read-only answer. Display only facts returned. Test empty and insufficient-scope results.

## Screen 22

**Workflow policies.png** · Align · C13

- Open `/workflow-policies` · [WorkflowPolicies](../../resources/js/views/WorkflowPolicies.vue)
- Data from `workflow-policies`, `workflow-policies/validate`
- **Finding** — Escalation matrix and version history are denser than the ladder example.
- **Acceptance** — Align milestones and escalation order. Distinguish draft, validation and publication. Running work retains its version.

## Screen 23

**Operations.png** · Align · C13

- Open `/operations` · [OperationsConsole](../../resources/js/views/OperationsConsole.vue)
- Data from `operations/status`, `operations/retention`, `operations/audit`
- **Finding** — Service cards use mainly neutral styling. Audit sample is empty.
- **Acceptance** — Use labelled health tones, independent error states and readable audit rows. Keep unavailable status distinct from healthy.

## Screen 24

**Integration connections.png** · Verify · C13

- Open `/integration-connections` · [IntegrationConnections](../../resources/js/views/IntegrationConnections.vue)
- Data from `integration-connections`
- **Finding** — Google warning and empty list are visible. A revoke confirmation already exists but is uncaptured.
- **Acceptance** — Use synthetic connection metadata. Check destructive styling, cancel and focus return without provider activation or secret display.

## Screen 25

**Notification templates.png** · Align · C13

- Open `/notification-templates` · [NotificationTemplates](../../resources/js/views/NotificationTemplates.vue)
- Data from `notification-templates`
- **Finding** — List and editor exist. Preview, disabled controls and save placement differ.
- **Acceptance** — Show selected template, editable copy and safe preview together. Test invalid placeholders and discard without sending.

## Screen 26

**Workflow notices · v2.png** · Verify · C7

- Open `/workflow-notices · By ticket` · [WorkflowNotices](../../resources/js/views/WorkflowNotices.vue)
- Data from `workflow-notices`, `workflow-notices/:id`
- **Finding** — Grouped capture is empty. Groups and mark-all apply to a limited feed of up to 50.
- **Acceptance** — Seed multiple notices per ticket. Assert one row per notice, stable grouping and accurate read scope.

## Screen 27

**Auth · Staff sign-in.png** · Verify · C4

- Open `/login` · [SignIn](../../resources/js/views/SignIn.vue)
- Data from `/sanctum/csrf-cookie`, `/login`
- **Finding** — Desktop split is close. Focused field and password Show treatment differ. Compact tablet card is intentional.
- **Acceptance** — Verify Inter, keyboard focus, password toggle, SSO visibility and neutral errors. Preserve compact layout through 820 px.

## Screen 28

**Auth · MFA verification.png** · Verify · C4

- Open `/login · challenge` · [SignIn](../../resources/js/views/SignIn.vue), [VerificationCode](../../resources/js/components/VerificationCode.vue)
- Data from `/two-factor-challenge`
- **Finding** — Six slots and recovery link exist. Screenshot is blank or masked and does not prove recovery entry.
- **Acceptance** — Test paste, leading zero, bad code, switching methods, focus and no credential capture.

## Screen 29

**Auth · Forgot password.png** · Verify · C4

- Open `/forgot-password` · [SignIn](../../resources/js/views/SignIn.vue)
- Data from `/forgot-password`
- **Finding** — Order now matches the confirmation example. Prior success was simulated.
- **Acceptance** — Test identical account-existence messaging, throttle and retry with outbound mail intercepted.

## Screen 30

**Auth · Reset password.png** · Align · C4

- Open `/reset-password/:token` · [SignIn](../../resources/js/views/SignIn.vue)
- Data from `/reset-password`
- **Finding** — Confirmation input lacks its own Show control. Checks differ from the filled example.
- **Acceptance** — Verify both toggles, actual password policy, matching, expired token and no-referrer behaviour.

## Screen 31

**Portal · 1 Share feedback.png** · Align · C5

- Open `/feedback · share` · [PublicFeedback](../../resources/js/views/PublicFeedback.vue)
- Data from `public/feedback`
- **Finding** — Dynamic questions and attachment guidance change vertical rhythm. Reference is a shorter form.
- **Acceptance** — Keep configured questions and required fields. Verify stars, long choices, attachments and 16 px inputs at 390 px.

## Screen 32

**Portal · 2 Contact and consent.png** · Align · C5

- Open `/feedback · contact` · [PublicFeedback](../../resources/js/views/PublicFeedback.vue)
- Data from `public/feedback`, `public/feedback/email-code`
- **Finding** — Anonymous option and consent stack differently. A single screenshot covers only one path.
- **Acceptance** — Test anonymous receipt and identified consent plus verification separately. No selective review prompts.

## Screen 33

**Portal · 3 Verify code.png** · Verify · C5

- Open `/feedback · verify` · [PublicFeedback](../../resources/js/views/PublicFeedback.vue), [VerificationCode](../../resources/js/components/VerificationCode.vue)
- Data from `public/feedback/email-code`, `public/feedback`
- **Finding** — Masked slots obscure partial entry. Delivery was intercepted.
- **Acceptance** — Test paste, correction, invalid and expired codes, email change and rate limiting with synthetic responses.

## Screen 34

**Portal · 4 Feedback received.png** · Verify · C5

- Open `/feedback · receipt` · [PublicFeedback](../../resources/js/views/PublicFeedback.vue)
- Data from `public/feedback`
- **Finding** — Receipt and tracking action exist. Copy and follow-up content differ by language.
- **Acceptance** — Check private tracking code retrieval, copy fallback and anonymous versus identified next steps. No identifiers in artifacts.

## Screen 35

**Portal · 5 Track feedback.png** · Align · C5

- Open `/track · progress` · [CustomerPortal](../../resources/js/views/CustomerPortal.vue)
- Data from `customer/session`, `customer/case`
- **Finding** — Case summary and sign-out increase header height. Timeline differs with available milestones.
- **Acceptance** — Keep progress and latest update prominent. Compare missing and unknown references, cross-customer denial and sign-out.

## Screen 36

**Portal · 6 Messages.png** · Align · C5

- Open `/track · messages` · [CustomerPortal](../../resources/js/views/CustomerPortal.vue)
- Data from `customer/case`, `customer/replies`
- **Finding** — Conversation includes extra navigation and an almost empty thread. Composer is near the bottom.
- **Acceptance** — Test incoming and outgoing messages, retry, long text and soft keyboard. Never expose internal comments.

## Screen 37

**Portal · 7 Resolution and satisfaction.png** · Align · C5

- Open `/track · review resolution` · [CustomerPortal](../../resources/js/views/CustomerPortal.vue)
- Data from `customer/case`, `customer/decision`
- **Finding** — Decision selector replaces illustrated choice cards. Resolution content and rating hierarchy differ.
- **Acceptance** — Use accessible choices bound to supported decisions. Verify rating is distinct from confirmation and silence.

## Screen 38

**Portal · 8 Reopen request.png** · Dependency · C5

- Open `/track · reject resolution` · [CustomerPortal](../../resources/js/views/CustomerPortal.vue)
- Data from `customer/decision`
- **Finding** — Reopening shares the decision form. No attachment input contract was found for customer decisions.
- **Acceptance** — Show reason, back and explicit submit. Preserve entered text on failure. Omit unsupported attachment upload.

## Screen 39

**Action · Assign ticket drawer.png** · Align · C10

- Open `/casework?ticket=:ref · Assign` · [TicketDetail](../../resources/js/casework/TicketDetail.vue), [ActionDialog](../../resources/js/components/ActionDialog.vue)
- Data from `ticket-assignment/:department`, `tickets/:ref/assignment`
- **Finding** — Drawer uses scoped selectors and a required reason. The pictured person cards and notify choice are absent.
- **Acceptance** — Keep eligible choices, owner context and keyboard focus. Do not promise notifications without a contract.

## Screen 40

**Action · Record feedback and Create case.png** · Align · C10

- Open `/feedback-inbox?record_new=1 and /casework?view=cases&create=1` · [FeedbackInbox](../../resources/js/views/FeedbackInbox.vue), [Casework](../../resources/js/views/Casework.vue), [ActionDialog](../../resources/js/components/ActionDialog.vue)
- Data from `feedback/staff`, `cases`, `cases/options/:branch`
- **Finding** — Two separate modals correspond to one composite. The app has more validation and routing fields.
- **Acceptance** — Check each trigger, source, consent, permitted departments, linked feedback, cancel and focus restoration separately.

## Screen 41

**Dialogs · Reassign, pause, confirm.png** · Align · C10

- Open `/casework · reassign or pause and /staff · retire role` · [TicketDetail](../../resources/js/casework/TicketDetail.vue), [TicketSlaPanel](../../resources/js/casework/TicketSlaPanel.vue), [Staff](../../resources/js/views/Staff.vue), [ActionDialog](../../resources/js/components/ActionDialog.vue)
- Data from `tickets/:ref/assignment`, `tickets/:ref/sla/exceptions`, `staff/roles/:role`
- **Finding** — Timer dialog was captured. Reassignment reuses the drawer. Retirement uses inline confirmation and lacks visual evidence.
- **Acceptance** — Require reasons before save. Confirm eligible custom-role retirement with safe default, Escape and trigger focus. Block protected roles.

## Screen 42

**Case detail.png** · Align · C11

- Open `/casework?case=:ref · Overview` · [Casework](../../resources/js/views/Casework.vue)
- Data from `cases/:ref`, `cases/:ref/customer`
- **Finding** — Closing blockers and ticket summary exist. The header, progress bar and status hierarchy differ.
- **Acceptance** — Show closing rule and mandatory blockers together. Test five separate resolution and validation states using supported data.

## Screen 43

**Responses · drafts and approvals.png** · Align · C11

- Open `/casework?case=:ref · Resolution` · [CaseResponses](../../resources/js/casework/CaseResponses.vue), [CustomerConversation](../../resources/js/casework/CustomerConversation.vue)
- Data from `cases/:ref/responses`, `cases/:ref/customer`, `cases/:ref/resolution-preview`
- **Finding** — Form and conversation replace the illustrated draft rail. Approval, publication and return for rework are conditional.
- **Acceptance** — Separate public and private drafts. Test privacy gate and reviewer roles. Do not label rework as final rejection or manual checks as automated scans.

## Screen 44

**Customer validation queue.png** · Dependency · C11

- Open `/reports?metric=validation_pending` · [Reports](../../resources/js/views/Reports.vue), [CustomerConversation](../../resources/js/casework/CustomerConversation.vue)
- Data from `reports/validation_pending`, `cases/:ref/customer`
- **Finding** — Report drill-down and per-case follow-ups exist. No dedicated attempt log or staff close-unconfirmed action found in reviewed routes.
- **Acceptance** — Keep read-only status queue and case links. Define attempt policy and authorised transition before adding a close action.

## Screen 45

**Setup wizard · Industry.png** · Dependency · C14

- Open `/setup?step=organisation` · [SetupWizard](../../resources/js/views/SetupWizard.vue), [Workspace](../../resources/js/views/Workspace.vue)
- Data from `operations/setup`, `organisation/settings`
- **Finding** — Seven linked steps with surrounding staff navigation versus eleven guided steps. Industry choice continues to settings.
- **Acceptance** — Map eleven steps to real settings and completion signals. Verify reload and resume. Get contract approval for persistence that existing saves cannot express.

## Screen 46

**Deadlines (SLA) configuration.png** · Align · C14

- Open `/workflow-policies · Deadlines` · [WorkflowPolicies](../../resources/js/views/WorkflowPolicies.vue)
- Data from `workflow-policies`, `workflow-policies/validate`
- **Finding** — Milestone catalogue and copy-as-draft flow replace inline editing. Rows are taller than the example.
- **Acceptance** — Show target units, working time, escalation and version together. Verify validation errors and unchanged running work.

## Screen 47

**Improvement plan (CAPA).png** · Align · C14

- Open `/improvement?plan=:ref` · [ImprovementPlans](../../resources/js/views/ImprovementPlans.vue)
- Data from `improvement-plans/:ref`
- **Finding** — Summary and review use stacked sections. Prior detail used an intercepted response. Five-whys data needs contract verification.
- **Acceptance** — Separate related work, root cause, actions and effectiveness. Validate against seeded real endpoint. Never invent a five-step analysis.

## Screen 48

**Command palette, notifications, states.png** · Align · C3

- Open `/ · Ctrl or Cmd K and bell` · [StaffSearch](../../resources/js/components/StaffSearch.vue), [Workspace](../../resources/js/views/Workspace.vue)
- Data from `feedback`, `cases`, `tickets`, `workflow-notices`
- **Finding** — Search and notification popover open independently. Loading, no access and error samples are not covered by one screenshot.
- **Acceptance** — Capture both overlays and every state. Test keyboard close, branch change, empty results, failures and role isolation.

## Screen 49

**Organisation settings.png** · Align · C15

- Open `/settings` · [Workspace](../../resources/js/views/Workspace.vue)
- Data from `organisation/settings`
- **Finding** — Two-column preview exists. Longer settings form changes first-fold grouping.
- **Acceptance** — Group profile, branding and supported portal controls. Check live preview, invalid colours, discard and save permissions.

## Screen 50

**Branches and departments.png** · Align · C15

- Open `/organisation` · [Organisation](../../resources/js/views/Organisation.vue)
- Data from `organisation/structure`, `branches`
- **Finding** — Flat selection and edit controls differ from the department hierarchy and detail pane.
- **Acceptance** — Keep list access. Add keyboard tree only with supplied relationships. Check head, hours and assignees independently by branch.

## Screen 51

**Categories and taxonomy.png** · Align · C15

- Open `/organisation?section=categories` · [Organisation](../../resources/js/views/Organisation.vue)
- Data from `organisation/structure`, `organisation/templates`
- **Finding** — Compact taxonomy results lack the populated example’s depth. Template and count coverage depend on installation.
- **Acceptance** — Exercise nested categories, search and permitted template preview. Never copy reference counts into live data.

## Screen 52

**AI configuration.png** · Dependency · C15

- Open `/operations?section=ai` · [OperationsConsole](../../resources/js/views/OperationsConsole.vue)
- Data from `operations/status`
- **Finding** — Classifier status and threshold are read-only. The design implies editable policy controls.
- **Acceptance** — Display actual mode, threshold and review handoff. No writable mock switches or hard-coded 70 percent. Require versioned policy support before editing.

## Screen 53

**Retention, consent and deletion.png** · Dependency · C15

- Open `/operations?section=retention` · [OperationsConsole](../../resources/js/views/OperationsConsole.vue)
- Data from `operations/retention`
- **Finding** — Retention summary and history exist. Policy approval and deletion-request queue were not found in operations routes.
- **Acceptance** — Keep preview non-destructive. Show actual deferrals, policy limits and consent guidance. Require audited authorisation for any new destructive action.

## Screen 54

**Audit log.png** · Dependency · C15

- Open `/operations?section=audit` · [OperationsConsole](../../resources/js/views/OperationsConsole.vue)
- Data from `operations/audit`
- **Finding** — Captured history is empty. Operations provides filtered history but no dedicated audit export was found.
- **Acceptance** — Test readable actors, actions, permitted record links, time and paging. Hide export until a scoped server contract exists.

## Screen 55

**Recognition centre.png** · Align · C15

- Open `/recognition` · [Recognition](../../resources/js/views/Recognition.vue)
- Data from `recognition`, `recognition/:id/decision`
- **Finding** — Additional personal section and page-based stages differ from the three-tab example.
- **Acceptance** — Keep nomination and human verification and approval separate. Label page scope and prevent sentiment rankings.

## Screen 56

**Tickets board.png** · Align · C11

- Open `/casework?view=kanban` · [Casework](../../resources/js/views/Casework.vue)
- Data from `tickets`, `tickets/:ref/sla`, `tickets/:ref/transition`
- **Finding** — Board groups the current list by status. The reference has six populated stages and suggests movement.
- **Acceptance** — Reconcile status mapping without dropping tickets. Compare list and board IDs, owner and deadline. Use permitted ticket transitions with keyboard access.

## Screen 57

**Escalation queue.png** · Dependency · C11

- Open `/casework?view=tickets&queue=escalations` · [Casework](../../resources/js/views/Casework.vue)
- Data from `tickets`, `tickets/:ref/sla`
- **Finding** — Current page filter includes deadlines within one hour or already breached. No manual escalation route found.
- **Acceptance** — Label current-page scope and cutoff. Check exact boundary and paused timers. Keep manual escalation unavailable pending policy and contract.

## Screen 58

**Custom role editor.png** · Align · C16

- Open `/staff · Roles and permissions · Create role` · [Staff](../../resources/js/views/Staff.vue)
- Data from `staff`, `staff/roles`, `staff/roles/:role`
- **Finding** — Real custom-role creation and editing exist. Wide permission matrix differs from the example’s compact scope grid.
- **Acceptance** — Show case grants as unavailable at department scope. Clear invalid grants on scope change. Verify denial server-side and protected-role rules.

## Screen 59

**Profile and security.png** · Align · C16

- Open `/account` · [Workspace](../../resources/js/views/Workspace.vue)
- Data from `staff/me`, `staff/preferences`, `staff/password`, `staff/other-sessions`
- **Finding** — Account sections and session controls differ from the example. Credential controls depend on verification state.
- **Acceptance** — Group identity, notifications and security. Test unverified account, MFA setup, password validation and session revocation confirmation.

## Screen 60

**Staff workspace (mobile).png** · Align · C17

- Open `/ · phone` · [DailyWork](../../resources/js/components/DailyWork.vue), [Workspace](../../resources/js/views/Workspace.vue)
- Data from `reports`, `tickets`, `cases`, `workflow-notices`
- **Finding** — Dark header and three task cards exist. Extra controls and lower sections extend the view. No dedicated bottom navigation.
- **Acceptance** — Keep three top tasks, add role-aware bottom navigation and 44 px targets. Verify drawer, keyboard order, safe areas and long branch names.

## Screen 61

**Staff ticket (mobile).png** · Align · C17

- Open `/casework?ticket=:ref · phone` · [TicketDetail](../../resources/js/casework/TicketDetail.vue), [Workspace](../../resources/js/views/Workspace.vue)
- Data from `tickets/:ref`, `tickets/:ref/comments`, `tickets/:ref/transition`
- **Finding** — Tabs and context precede Next Step. Add note and the workflow action can both look primary.
- **Acceptance** — Use one primary action per actual state. Do not force Resolve on an unrouted ticket. Verify note focus, blockers and 44 px targets.

## Screen 62

**Portal in Tamil (draft).png** · Dependency · C6

- Open `/feedback · Tamil` · [PublicFeedback](../../resources/js/views/PublicFeedback.vue)
- Data from `public/feedback`
- **Finding** — Configured Tamil form includes more questions than the draft. Native language approval is outstanding.
- **Acceptance** — Use approved copy and Noto Sans Tamil. Test long text, field errors, consent, receipt and tracking. Require native review before launch.
