# Pilot UAT and operator handover

Use only the disposable fixture server for this rehearsal. Build the frontend with `npm run build`, then start `YAANDU_BROWSER_PORT=8106 YAANDU_PILOT_VIEWPORTS=1 node tests/browser/server.mjs`. The server creates a temporary SQLite database, seeds synthetic accounts and removes the database on normal shutdown. Fixture account definitions are in the repository’s browser seeder. Use a dedicated fixture account for each rehearsal run. Stop the fixture server before automated tests reuse the port.

## Operator walkthrough

1. Sign in with a synthetic administrator and verify the second factor. Create a branch and department, then assign a branch manager and department staff with the minimum usable scope.
2. Open the public feedback form. Submit a synthetic message and save the receipt offline. Triage it as staff, review its classification and create a case with a departmental ticket.
3. Work the ticket. Review deadlines and assignment, record the investigation, and submit for independent verification. For the scanned evidence exercise, use a separate synthetic Compose installation with the evidence profile.
4. Draft a private response. Have another authorised user review it. Release the approved response after the mandatory work is verified. Use the customer portal to read the response, reply and request reopening.
5. Check who owns the reopened case. Open reports and drill from the reopening count to the source case. Export only with an authorised role.
6. As an operator, verify readiness and worker status, review the scheduled workflow, customer follow-up and retention jobs, and practise using the encrypted recovery runbook in quarantine.

## Human sign-off

Attach the build identifier, data fixture version, test results and exceptions to the decision record. Use the Sprint 11 report to identify outstanding gates.

| Approval | Accountable reviewer | Decision |
|---|---|---|
| Scope and user acceptance | Pilot sponsor and workflow owner | Pending |
| Keyboard and assistive-technology coverage | Accessibility reviewer | Pending |
| Clinical safety evaluation and thresholds | Clinical safety owner | Pending |
| Data boundaries, retention and release security | Privacy and security owners | Pending |
| Recovery, staffing and handover | Operations owner | Pending |
| Live pilot deployment authorisation | Pilot sponsor | Pending |

An approved pilot plan must identify when staff intervene manually and who handles escalations. Production access and external providers require separately approved deployment settings.
