# Administrator guide scope

The product is in discovery. Implementation sprints will document initial setup, organisation and branch configuration, users and scoped roles, data handling, provider settings and recovery. Publish validated onboarding and support procedures with the pilot.

## Foundation administrator

Use the [local setup instructions](../../README.md) to create the initial account. In My account, confirm your password to enrol an authenticator. Store recovery codes in an approved secure location. Sign out and sign in with the authenticator before using Organisation settings. The settings form saves the installation's name, industry, time zone and default locale. An MFA-verified administrator can revoke their other staff sessions from My account.

Industry and time zone use dropdowns. The installation operator can customise the industry list or restrict the IANA time zone list in config/organisation.php. An existing saved value remains selectable until replaced. For India, select **India Standard Time (Asia/Kolkata)**.

## Sprint 2 organisation and staff administration

Sign in with your authenticator. In **Organisation structure**, create branches and choose their parent, time zone, business hours and holiday dates. Select a branch, then open **Departments** or **Service categories**. Search or page through the selected list to find a record. Use **Hierarchy** in the **Display** control to see branch and department relationships within your scope. Click **Apply industry template** and choose Healthcare, Hospitality, Retail, Education or Financial services to add missing departments and categories. Operators can edit the starter definitions in `config/industry_templates.php` and rebuild the application image. The template keeps existing records. An authorised staff member can use **Export CSV** to download the scoped branch and department list.

In **Staff**, invite an employee using their work email. Invitations expire after 24 hours and can be reissued while pending. Local development sends them to Mailpit. Assign a role and its required branch or department scope. To arrange temporary coverage, select **Delegate** on an eligible scoped grant and choose an active colleague and expiry. Deactivating an account signs it out. Revoking the source grant also removes access from its delegates.

Set the staff workspace display name and accent in **Organisation settings**. Staff members can save language and email preferences under **My account**. The notification engine will use these preferences when it is implemented.

## Sprint 3 feedback channels and inbox

The direct feedback form lists active branches. From **Feedback inbox**, open **Feedback channels** to create a QR or website widget for a branch and, optionally, a department. Download the QR image or copy the widget iframe. A widget accepts one HTTPS website origin, and public embedding requires a deployment reachable over HTTPS. Disabling a channel closes its form. Its retention period applies to new receipts.

Use **Record feedback** for staff and telephone submissions. Search by reference or complete keywords. Filter by branch, department, source, status, sentiment, priority or UTC date range. List view supports bulk status changes and Kanban groups the current page by status. Open a feedback record for classification, duplicate candidates and internal notes. Access to contact email requires a separately assigned permission.

## Sprint 4 classification review

From **Feedback inbox**, choose **AI classification review**. Newly submitted first-party records can remain queued until the next scheduler run. Open a record to see the original recommendation, language, risk signals and scoped aspect suggestions. Accept, correct, or dismiss it. A correction or dismissal requires a reason and appears in review history. Cases and assignments are separate functions. For older feedback, use the operator backfill procedure in the [AI architecture](../architecture/ai-architecture.md).

## Sprint 5 cases and departmental tickets

Open **Cases and tickets** to record a grievance. Select a branch and an accountable owner, then add departmental tickets. Use a short operational title and keep personal details in protected investigation notes. From a feedback record, choose **Open or create case** to link the original receipt and prefill options from its accepted or corrected classification. Confirm the ticket list and any positive recognition recommendation before saving.

Use **Ticket list** or **Ticket Kanban** to review the work. **My tickets** filters to the current assignee. Start an investigation, record findings or internal comments, then submit a resolution action summary. An authorised reviewer can verify or return the ticket. High and urgent priorities require a verifier independent of the assignee and resolution submitter. Resolve required prerequisites and mandatory child tickets before closing a parent case.

For automatic assignment, set a department strategy and optionally select default and backup staff. A transfer requires permissions in both departments and retains ownership history. An assignee may return work to the department with a reason.

## Sprint 6 workflow policies

Open **Workflow policies** with your verified administrator session. Select **Copy as draft** on a published version, choose a department and priority, and adjust the transition rules and working-minute targets. Publish to start a new version. Policy selection prefers a department and priority match, then department, then priority, then the installation baseline. Existing tickets retain their version and calendar at enrolment.

Set branch time zone, working hours and holidays in **Organisation structure**. Department hours override branch hours when present. A calendar with no configured hours runs all day with branch holidays excluded. Assign the relevant department, branch, quality and executive roles for escalation routing. Staff can opt in to email notices in **My account**.

## Sprint 7 response approval

In **Cases and tickets**, apply **Responses I can review** to see pending reviews within your scope. Open the case and choose the relevant audience under **Resolution responses**. Public responses require explicit review for personal and clinical information. Reviewers must be independent of the author.

After approval, **Release response** adds a private message to the customer preview, subject to the corrective-action checks. **Record public release approval** records readiness for later publication. Use **Version history** to review earlier wording and decisions.

## Sprint 8 customer access

Link first-party feedback when creating a case to make it available through **Track feedback**. In the case, **Customer replies and validation** shows customer messages, survey ratings and reopening reasons. A reopening may require selecting a replacement owner when nobody else is currently eligible.

Set `CUSTOMER_OTP_ENABLED=true` when the installation has an approved mail transport. Local Compose uses Mailpit. The scheduler command `customer:follow-up` records portal follow-ups and unverified administrative closure. The default cadence and survey version are configured in `config/customer.php` and copied when a validation begins.

## Sprint 9 reports and actions

Open **Reports and actions** for a summary of feedback, service outcomes and work that needs attention. Use **Work queues** to find items to act on, **Outcomes** for rates and satisfaction, **Trends** for charts, or **All metrics** to search the full list.

Use **Change filters** to set a date range, branch or department. The active scope stays visible as you move between views. Select a metric or queue to open its **Records** view. A record reference opens its case, ticket or feedback detail when you have the corresponding staff permission. Open **Report tools** to find role dashboards and the reporting tools available in your edition.

**Response coverage** compares customer decisions with cases offered validation. **Customer satisfaction** averages explicit survey scores. Closed cases with no customer confirmation contribute to eligible cases and have no satisfaction score. Use **Export CSV** to download authorised rows from the selected metric. Database updates between report requests can change live counts.

## Recognition approval

Assign branch managers to approve recognition within their branches and quality assurance managers to verify recommendations within their departments. A verifier must be able to open the source feedback. The nominator and recipient are excluded from both review decisions. Approval appears in the recipient’s internal notices.

## Scheduled reports

From **Reports and actions**, open **Report tools → Scheduled reports**. Choose a branch, metric and cadence. Another authorised staff member approves the schedule. The owner receives a notice when a run completes and can open the count under **My report runs**.

Set `SCHEDULED_REPORT_EMAIL_ENABLED=true` only with an approved mail transport. Accounts need a verified address and enabled email notifications. Email contains a generic sign-in link. Operators can inspect the delivery state in the report run history.

## Management assistant

Open **Management assistant**, choose a suggested question and set the reporting scope or date range as needed. Use **Sources** to review the underlying metric. From an improvement plan, select **Ask about this plan** to load its reference. The assistant cites the saved effectiveness review and related tickets you can open.

## Visual workflow designer

In **Workflow policies**, open **Preview workflow** to inspect a published version. Choose **Copy as draft** to edit a copy. Select a path on the map to change its enabled state, role or reason requirement. Use **Validate draft** to check it before publication. Publishing creates a new version for future tickets that match the selected scope.

## Comparing reporting periods

In **Reports and actions**, apply your date and scope filters and open a metric. Select **Compare with previous period** to see both totals and expand either daily breakdown. **View previous records** opens the same metric for the earlier period.

## Managed integration connections

In **Integration connections**, choose a connection name and active branch. Save the displayed signing secret in your approved secret store and use the listed webhook path in the sender. Rotation immediately replaces the key. Revocation permanently stops the connection. The list shows when the last event was accepted.

## Offline licence evaluation

Run the checker with local files and the expected installation ID from your deployment records. Obtain the issuer public key through a trusted channel and store it separately from the licence. For Compose, use paths readable inside the app container.

```sh
php artisan yaandu:licence-check /path/to/licence.json /path/to/licence.sig /path/to/issuer.pem site-id
```

The command accepts a version 1 JSON manifest with five fields. Use an integer `version` of 1, a case-sensitive `installation_id`, a lowercase `edition` identifier, and `issued_at` and `expires_at` as UTC timestamps in YYYY-MM-DDTHH:MM:SSZ format. The issuer signs the exact JSON bytes using RSA PKCS#1 v1.5 with SHA-256. Supply the detached signature as standard Base64 and the issuer's RSA public key as a PEM public key of at least 2048 bits. Keep the installation clock accurate. The expiry time is exclusive.

A valid result prints JSON containing the edition and exits with status 0. A rejection prints a machine-readable reason and exits with status 1. The command reads local files and evaluates the licence against the installation ID and clock. Edition access continues to use the installation's local feature flags.

## Operations console

After MFA, open **Operations** with an installation-wide organisation administrator account. System health shows database and queue connectivity, Horizon's status, classifier settings and the release label if the operator set `APP_VERSION`. Feedback retention shows aggregate estimates and the last ten purge runs. Audit history supports contact access and report export filters and lists staff IDs, resource identifiers and timestamps. The console omits audit payloads and provides read-only access.

## Configurable feedback questions

The installation operator can set `questions` in `config/feedback.php` and rebuild the application. The same single-choice questions appear on direct, QR and embedded public feedback. Use unique, stable lowercase IDs with letters, numbers and underscores, starting with a letter. Supply both English and Tamil for every question and option. For example, one question entry can be configured as follows.

```php
[
    'id' => 'arrival',
    'required' => false,
    'label' => ['en' => 'Was arrival straightforward?', 'ta' => 'வருகை எளிதாக இருந்ததா?'],
    'options' => [
        'yes' => ['en' => 'Yes', 'ta' => 'ஆம்'],
        'no' => ['en' => 'No', 'ta' => 'இல்லை'],
    ],
],
```

A customer must refresh a form if its questions change before submission. Staff with access to a feedback item can view the submitted question and answer labels in its detail. The labels remain as submitted even after configuration changes.

## Guided installation setup

After the initial administrator is created with `yaandu:bootstrap-admin` and signs in with MFA, open **Guided setup**. The seven steps lead to the existing configuration screens for account security, organisation and branding, branches and department templates, intake channels, email and classification, workflow and SLA, and a final review. Use **Return to guided setup** after saving changes to refresh the step's checks.

The review checks for an active branch, an active department and a published default workflow. The Email and classification step reads operator configuration. Configure provider credentials and services in the deployment environment and verify live delivery in staging. Completing the setup checks leaves the pilot acceptance and deployment approvals open.

## Sentiment and action queues

In **Reports and actions**, apply the date, branch and department filters. **Sentiment distribution** shows the share of visible unexpired feedback in each classification, including unclassified feedback in the denominator. Select a classification to open its scoped records. **Work queues** includes critical feedback and pending customer validation. Critical feedback includes urgent records and unreviewed critical safety flags. Dismissed feedback is excluded. Pending validation counts the latest eligible pending invitation for each case.

## Notification templates

Open **Operations → Notification templates** as an MFA-verified installation administrator. Select a notice, edit its plain-text message and save. **Restore default** publishes a new revision with the original wording. Use generic wording and omit personal details. Workflow email, where already configured and allowed by staff preferences, uses the notice's stored text. Scheduled report emails keep their separate sign-in reminder. Edits apply to notices created after the change.

## Report builder

With an edition that includes **Report builder**, open it from **Reports and actions**. Pick up to 12 metrics, the number of UTC calendar days including today, and an optional branch or department. **Run report** calculates the current results. Select a metric in the results to open the normal report drill-down and its permission-checked export. **Save report** stores the named definition on your account. Each run checks your current permissions, including after branch or department access changes.

## Response draft starters

In a case, open **Resolution responses**, choose an audience and starter language, then click **Suggest draft starter**. Private starters can use an allowed topic from the linked staff-reviewed classification when the author also has access to the feedback. Public starters use general wording. **Use starter in draft** inserts text into the editor. Review and edit the text and follow the usual save, independent approval and release steps.

## Email verification at feedback submission

The installation operator can enable `FEEDBACK_INTAKE_OTP_ENABLED` after configuring an approved mail transport. When enabled, a public customer who provides an email address must request and enter a six-digit code before submitting. Codes expire after ten minutes and stop working after five wrong attempts. Customers can submit anonymously without a code. Staff who can view contact details see whether the address was verified at submission. Case-tracking OTP remains independently configurable.

## Role dashboards

Open **Report tools → Role dashboards** from **Reports and actions**. The role layouts cover executive management, branch management, customer experience, department management, department executives and quality assurance. Staff see layouts for their active grants. Installation administrators can inspect all six. Each layout uses the caller's current reporting permissions and the last 30 UTC calendar days. Select a metric to open the normal report, where date, branch and department filters and permitted exports are available.

## Managed webhook delivery history

In **Integration connections**, open **Delivery history** for a managed inbound connection. Each day shows accepted submissions, identical retries, signed rejections and conflicts. The last 30 UTC calendar days are available. Requests that fail signature authentication are excluded. The history contains aggregate counters and omits event IDs, signing material and feedback content.

For a transient failure, retry from the sending system with a fresh timestamp and signature and the same event ID and payload. If the payload needs a correction, issue a new event ID. Review the [webhook contract](../../contracts/openapi/operations.yaml) for the authentication and response details.

## Customer feedback attachments

When the approved scanner is running, an operator can enable `FEEDBACK_ATTACHMENTS_ENABLED` together with `CASEWORK_EVIDENCE_SCANNER`. A customer can then attach one PDF, PNG or JPEG up to 512 KiB to a direct, QR or embedded form. Sending feedback without a file remains available. The scanner must accept the file before the submission is saved.

Files and names are encrypted in PostgreSQL with the feedback record. Only staff with sensitive feedback access can view or download the attachment from its detail. Downloads use short-lived signed URLs and are audited. The feedback expiry policy removes the attachment with its parent. Site backup retention remains governed by the deployment's approved backup policy.

## Outcome measures

**Reports and actions → Outcomes** calculates rates and averages from the selected UTC cohort and reporting scope. Business response rate counts cases with a released private response out of cases created. Customer-confirmed resolution counts confirmed decisions out of the latest eligible validations. Feedback ratings and customer satisfaction remain separate averages.

SLA compliance counts measured first-cycle resolutions that met the recorded effective deadline. The average acknowledgement and resolution times are elapsed calendar minutes from ticket creation to the first-cycle milestone. The resolution average uses the same measured resolutions as the SLA rate. Reopened cycles are outside these first-cycle measures. Each card links to its records and percentage cards also link to the denominator.

## Optional local model writing

With an approved local model enabled, sensitive-feedback staff can request a translation of eligible anonymous first-party feedback into English or Tamil. Confirm that you reviewed the text for personal and clinical details and verify the translation before relying on it. Contact-bearing feedback, records without public consent, and text flagged by the input checks require manual handling.

In **Resolution responses**, **Suggest model wording** generates an editable acknowledgement from the approved starter. It does not send the original feedback, case history or reviewer notes to the model. Translations and model suggestions are previews. Staff save, approve and release responses through the usual workflow.

## Operational reporting queues

Reports include actionable grievances, reopened cases, escalated tickets and approved recognition. **Work queues** includes recurring complaints and plans with pending corrective actions. Recurrence groups visible negative and mixed feedback by branch and mapped service category. A group qualifies when two or more records occur within the applied period. Recognition and corrective-action detail still requires access to the source workspace. The new counts open the records that made up the measure.

## Sender-side webhook retries

Run the sender command from the system holding the original event and its signing key. The event ID and exact payload file must be reused for the same event.

```sh
python3 scripts/deliver-feedback-event.py \
  --url 'https://cx.example.test/api/v1/integrations/feedback/01ARZ3NDEKTSV4RRFFQ69G5FAV/events' \
  --secret-file /secure/webhook-secret \
  --event-id ee954d60-fb99-421b-8e56-d8c8367a786e \
  --payload /secure/original-event.json
```

The command signs each attempt with the current timestamp. It retries temporary HTTP and connection failures within the configured attempt budget. Conflicts and other permanent HTTP responses stop immediately. Exit status 0 means accepted or already accepted. Status 1 means rejected and status 75 means retain the event for a later retry. The command prints outcome metadata without printing the secret or payload.

## Trends and breakdowns

Open **Reports and actions → Trends**. Select a chart and apply the usual reporting date and scope filters. Time charts show UTC days for periods up to 31 days and calendar months for longer periods. Dates follow the underlying report's cohort. Feedback trends use receipt dates, ticket/SLA trends use ticket creation dates, and satisfaction uses the response release cohort. The recurrence chart measures recurring complaints within each displayed day or month.

Branch performance measures private response coverage. Department performance measures first-resolution SLA compliance. Workload counts open departmental tickets. Complaint categories group actionable feedback with a mapped category. Grouped charts show up to 20 entries. Select a group to open its records. Percentage charts also open the eligible records used as the denominator.

Aspect charts count positive and negative topics from accepted or corrected staff reviews. Run `php artisan reports:backfill-reviewed-aspects` after the upgrade to include historical reviews. It is repeatable and prints aggregate counts only.

## Daily work and case navigation

From **Staff workspace**, use **My tickets** for assigned tickets or **New feedback** for the unreviewed queue. In the inbox, open **Filters** for branch, date, priority and other criteria. Remove an applied filter using its chip.

Open a case to see the owner, priority and any required tickets blocking closure. Use **Departmental tickets** to work through those tickets, **Resolution** for responses and customer validation, and **Activity** for the history. Choose **Close case detail** to return to the queue. Account settings and sign-out are available from the avatar.

In **Scheduled reports**, use **New schedule** to request a schedule. **Pending approval**, **Active**, **Disabled**, and **Run history** show their respective schedules or runs.

## Passwords and custom roles

After verifying your authenticator, open **My account → Change password**. Enter the current password and a new password of at least 12 characters. A successful change signs you out on all devices. **Forgot password** on the sign-in page sends a reset link when the installation has a working mail transport. Configure an approved SMTP transport before relying on password reset email.

The installation administrator has access to all modules available in the edition after MFA verification. From **Staff → Roles and permissions → Create role**, create a role with the permissions required for your organisation. Choose whether it applies to the entire organisation, a branch, or a department. Assign it from the staff member’s record, selecting the actual branch or department where required. Custom role permission edits apply to current grants. To change scope, create a new role, move the staff grants, and revoke the old grants.


### Direct staff account setup

Under **Staff → Directory → Create staff**, enter the person's name and work email, set an initial password, and assign a built-in or custom role. Choose a branch or department where required by the role. The account becomes active immediately without an email invitation. Share the initial password privately. Staff can change it from **My account** after completing their sign-in and MFA setup. For a pending invitation, select the staff record and choose **Set up pending account** to reuse the record and invalidate the old invitation.

### Bulk staff setup and role maintenance

In **Staff → Directory → Bulk create staff**, add up to 50 accounts. Paste two spreadsheet columns containing names and work emails to start with multiple rows. Choose a role and its required scope for each person, or copy the first account’s role and scope to all rows. Enter and confirm a separate initial password for each account. Share credentials privately. If any row is invalid, the entire batch is held until you correct it and submit again.

In **Roles and permissions**, choose a role to inspect its permissions. Installation administrators can create custom roles, edit their names and permissions, and delete custom roles with no active grants. Revoke or replace any active grants before deleting a role. Built-in roles are protected. To change a custom role’s scope, create a replacement and move the affected staff grants.

### Automatic customer feedback follow-up

The analysis worker opens a linked case for a direct, QR or widget submission when the rating is 1–4 out of 5, classification identifies a complaint, or the text matches a supported suggestion phrase. The case is assigned to an eligible branch case manager, with an installation administrator as fallback. If there is no eligible owner, the feedback remains available for manual review. An existing linked case is reused.

For a concern or suggestion, each distinct active department matched by the classifier in the feedback branch receives a required ticket. The ticket includes the matched service category when available and uses the department’s assignment rules. If there is no classifier match, the active department selected at intake is used. When there is no match or intake department, the case owner handles triage. The case and tickets are open immediately. Staff with case management or ticket work permissions can accept or reject the routing. A rejected ticket is flagged on the parent case for correction and remains open. Staff can open the linked case from Feedback inbox and classification review if their case permissions allow it. Customer replies and resolutions use the existing approval process.

Rule-based scores describe the classifier's heuristic. They are not calibrated probabilities. Operators can disable automatic case creation with `FEEDBACK_AI_AUTOMATIC_CASEWORK=false`.

For an unreviewed recommendation produced by older rules, select **Reclassify with updated rules**, then **Refresh recommendation** after the analysis worker runs. Existing reviewed decisions stay in the audit history. Reclassification can refresh the recommendation for linked feedback without changing existing case or ticket assignments.

### Following feedback through resolution

Open the linked case from **Feedback inbox** or **AI classification review**. In **Case overview**, **Next action** shows whether the case needs triage, departmental work, or a customer response. Use **Open source feedback** and **Open classification review** to return to records you have permission to view. Each departmental ticket shows its own next action and a link to the parent case.

Customers with an anonymous tracking code can use **Track feedback** to verify receipt before a case is opened. Once a linked case is available, the same feedback reference and code open the case. Email sign-in is available for eligible linked cases when configured. The portal shows what is happening and whether the customer has an action to take. Customers can read published replies, confirm a resolution, or report that the issue persists. Use **Refresh status** to check for changes.

### Managing an existing account

In **Staff → Directory**, choose **Manage** on a row to open its account page. **Edit profile** changes the name or work email. Changing the sign-in email ends the account’s sessions and invalidates older password reset links. Use **Assign role** to add a scoped grant, or **Revoke** next to an existing grant to remove that access. **Deactivate account** disables sign-in and keeps the account’s history. Use **Reactivate account** to restore access.

Use **Edit** or **Reset password** on the directory row to open the relevant form directly. An installation administrator can set and confirm a new password for another active staff account. The change ends the staff member's sessions and invalidates remembered sign-ins and reset links. Share the new password privately. Administrators can change their own passwords in **My account**.

### Industry-neutral access roles

Built-in role names describe access responsibilities, such as **Location administrator**, **Feedback and case coordinator**, and **Department staff**. A location can be a hospital site, school campus, or business branch. Installation administrators can open **Staff → Roles and permissions → Create role**, choose the scope and permissions, and give the role a local title such as **Patient Relations Lead** or **Student Services Lead**. The new role appears under **Organisation-defined roles** during individual setup, bulk setup, and role assignment. Existing grants retain their scope and permissions when a built-in display name changes.

### Staff-recorded feedback

Use **Feedback inbox → Record feedback** for comments received in person or by telephone. **Intake department** records where the feedback was captured. Staff with case management access can choose **Open a follow-up case** and select up to ten departments in the same branch. Saving creates one case with a ticket for each selected department. Leave the department checklist empty to open a case for triage, or leave follow-up unchecked to record feedback only. Open the linked case from the saved feedback.

Staff can optionally record a mobile number when capturing feedback. It is stored encrypted and appears in the feedback detail only for staff with contact access. Recording the number does not send an SMS.

### Reviewing recorded feedback

Opening a feedback record replaces the inbox list. The detail shows saved triage and, when available, the contextual classification. Select **Edit triage** to correct the suggestions or change status. For new, unclassified feedback, the editor prefills sentiment and priority from analysis and fills missing routing fields when there is a single matching target. Existing department and category selections are retained. Use **Refresh classification** while the worker is processing. Internal notes are optional and intended for extra follow-up context.

Feedback rated 1 or 2 out of 5 starts at high priority. Follow-up cases and their initial tickets inherit this default. Urgent classifier recommendations can raise the priority further. Older saved priorities are preserved. Sentiment measures the tone expressed in the feedback. Category identifies a configured service issue for routing and reporting, and remains empty when a match is unclear.

Classification recommends at least high priority for negative feedback or a rating of 1 or 2 out of 5. An older Normal recommendation or review remains in history. Use **Revise to High priority** in classification review to prepare a correction. Saving that correction updates the review record. To change the operational priority of an existing feedback record or case, use its own controls.

### From feedback to customer follow-up

Open the linked case from feedback to see who coordinates the response. The case owner checks the outstanding departmental tickets and prepares the customer response when the required work is complete. Department staff use **Work** on their ticket to acknowledge it, record findings or corrective action, and submit an outcome for verification. A staff member with verification access reviews the outcome. Use **Deadlines**, **Evidence**, or **Activity** for supporting information.

### Start the workday

The staff workspace opens new feedback, open cases, active departmental tickets and response reviews in sequence. Use **My tickets** and **My cases** to open your own work directly. **Escalations and updates** shows recent unread notices with higher escalation levels first. Open an SLA notice to go directly to the ticket deadlines when you have access to the ticket.

Workflow policies show the four escalation levels. Assign the corresponding permissions to scoped staff roles. At each level, the case owner receives the notice if there is no eligible recipient. A ticket uses the reminder and escalation intervals of its pinned policy version.

Each workflow notice shows when it was created. Linked ticket notices also show the ticket creation date, current status and who has the next action. Use the case and feedback links when those records are available to your role. Case ownership remains visible separately from ticket responsibility.

### Organisation profile and appearance

In **Organisation settings**, administrators can save a logo, office address, website, contact email and phone. The logo accepts PNG, JPEG and WebP up to 256 KB and 2048 pixels per side. The staff workspace uses the selected accent and font. The default locale remains available for English and Tamil. Save settings to apply changes.

### Console appearance and queues

Organisation settings shows a live example of the display name, logo and accent. Save settings applies edits. Light accents are darkened behind white text. Inter is the default. Select Montserrat to retain the earlier typeface.

On phones, Open my tickets filters for active assignments. A plus after the count means more tickets are available beyond the first page. Users with report access can follow deadline and assignment links. Add note opens the internal comment field in Activity and leaves submission to the user.

The board groups the current page by workflow state. Open a ticket to change its state. Recognition filters also apply to the current page. Review the source and record a decision individually.

### Configuration pages and queues

Use the tabs in Organisation settings to reach branch records, taxonomy, AI configuration, retention and audit history. Classification and retention are read-only summaries. The industry choice in Guided setup opens the selected value in settings. Check it before saving. Apply branch templates separately.

The notification bell opens the four most recent notices. All notices opens the queue. List shows individual notices and By ticket groups related work. Opening the preview does not mark a notice as read.

In Casework, Escalation queue lists tickets on the current page with available running timers due within an hour or already overdue. Open the ticket to inspect the actual milestone and escalation. Pause or resume a deadline submits a request for review. Policy changes use a new workflow draft. Reporting users can open Customer validation and filter by decision status within the current reporting period.
