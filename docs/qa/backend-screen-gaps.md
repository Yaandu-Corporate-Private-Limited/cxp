# Eight workflow screens · 21 December 2026

Local review on codex/backend-screen-gaps after C19. The supplied PNG for each screen was compared with the candidate at 1440, 768 and 390 CSS pixels. All 24 pairs decoded in the local gallery. No page overflow at those widths. The same reference is used across widths. These are visual checks, without a pixel equality claim.

| Screen | Browser review and implementation differences |
|---|---|
| 08 Tickets | Selected row and dark action bar. Corrected Clear contrast and compact alignment. Assignment opens a reason dialog. One department, up to 30 authorised references, atomic rollback. |
| 38 Reopening | Narrow customer form, reason and private evidence picker. Simulated failure and retry. One scanned PDF, PNG or JPEG up to 512 KB. |
| 44 Customer validation | Expanded history inside the validation report instead of a separate list. Follow-ups are records of attempts. Closure requires exhausted attempts, elapsed waiting period and cleared blockers. |
| 47 Improvement | Plan detail with five optional answers and separately authorised excerpts. Sensitive fields masked in visual evidence. |
| 52 AI configuration | Versioned review threshold with reason. Mandatory review safeguards remain active. No provider activation. |
| 53 Retention | Proposal form and decision history. A different administrator must approve. The cap affects new first-party feedback. Deletion approval records a decision only. |
| 54 Audit | Filtered table and tested CSV download. Requires organisation management and global export authority. Up to 5,000 metadata rows. |
| 57 Escalations | Running timers due within 60 minutes or overdue, filtered before paging. Removed bulk controls here. Reason dialog opens. Internal notices only. |

Staff checks used synthetic accounts and isolated PostgreSQL. Browser checks included named controls, keyboard dialog dismissal and responsive layouts. Customer responses were simulated. No comprehensive assistive technology audit. Backend tests covered workflow mutations separately. No shared records used for browser mutations.

## Checks and operations

- Ran bash /tmp/gaps/test against a guarded disposable PostgreSQL cluster. PHPUnit feature selection below passed 224 tests and 5,070 assertions including scope denial, rollback, scanner rejection, closure timing and independent approval.
- Ran npm run typecheck, npm run build -- --outDir /tmp/gaps/build --emptyOutDir and npm test. Build and type check passed, 29 unit tests passed. Ruby YAML parsing passed for the four updated OpenAPI files.
- Ran the temporary Playwright scripts check.cjs for staff and customer.cjs for the customer flow. gallery.cjs checked image decoding and gallery widths. The temporary scripts and masked gallery are local artifacts.
- Verified the existing PostgreSQL connection before and after deployment. Tagged the previous local app image yaandu-cx-app:before-screen-workflows. Ran the commands below using the candidate local tag. Published staged assets with the manifest last. Only the app container was recreated.
- node scripts/check-local-ui.mjs verified 79 assets, five lazy routes and a 42,770-byte gzipped entry. Live login keyboard focus passed at all three widths with no external requests. Eight route shells returned HTTP 200. Reopening evidence was enabled and ClamAV accepted a synthetic clean probe. No end-to-end upload on the shared preview. Stopped the three isolated QA stacks and rechecked login (200).
- For recovery restore the previous app image and matching frontend assets from the previous revision. Leave the additive schema intact. If the scanner is unavailable, disable reopening evidence in the preview override and recreate just the app. Never bypass scanning.

```bash
vendor/bin/phpunit tests/Feature/{Casework,Workflow,OrganisationAccess,CustomerPortal,GrantScopeInvariant,ScopedRouteDenyMatrix,RouteAuthorizationInventory,FeedbackAnalysis,FeedbackIntake,Improvement,Reporting,Resolution,Operations,Recognition,ScheduledReports}Test.php
docker compose -f compose.yaml -f compose.preview.yaml run --rm --no-deps --pull never -T app php artisan migrate --force --path=database/migrations/2026_12_21_000001_add_screen_workflows.php
docker compose -f compose.yaml -f compose.preview.yaml up -d --no-deps --no-build --pull never app
```
