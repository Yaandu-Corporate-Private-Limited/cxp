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
