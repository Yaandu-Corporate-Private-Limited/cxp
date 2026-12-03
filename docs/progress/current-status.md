# Sprint 0 completion report

See the [operations and feedback questions report](operations-and-feedback-questions.md), [pilot release readiness follow-up](pilot-release-readiness.md), [pilot safety classification follow-up](pilot-safety-classification.md), [industry templates and offline licence report](sprint-13-templates-licence.md), [enterprise SSO report](sprint-13-enterprise-sso.md), [managed integration connections report](sprint-13-integration-connections.md), [Sprint 13.2 reporting comparisons report](sprint-13-report-comparisons.md), [workflow designer report](sprint-13-workflow-designer.md) and [Sprint 11 technical pilot rehearsal](sprint-11.md) for implementation and pilot status.

**Date** 29 November 2026

**Status** Discovery deliverables prepared for sponsor approval. Sprint 1 awaits approval.

## Objective and evidence

Define the product, design and rollout for a standalone CX and operational excellence platform. The root repository had an unborn main branch, no configured remotes, and five untracked KMCH pilot files. The pilot is static HTML and JavaScript with browser-local case data and a Python workbook preparation script. Its workflow wording and taxonomy groupings are candidates for reuse. Backend/runtime, shared account, RBAC, CI, audit, migrations and multi-user operational features are greenfield.

Created AGENTS.md and the product, architecture, security, integration, design, QA, deployment, user guide scope and progress documents indexed below. No existing files were modified. There are no application features, partial implementations, migrations, endpoints or screens from Sprint 0. The proposed interfaces and layout are architecture artifacts.

Runtime commands identified the installed binaries and the unavailable Docker daemon. Official Google, Laravel, MinIO and Indian government sources were reviewed. There is no application test suite to execute and no screen capture evidence. Documentation verification and Git status appear below.

## Decisions, risks and next sprint

The proposed design uses isolated deployments, module ownership, versioned workflows and SLAs, scoped permissions, human approval gates and a first-party intake baseline. Google production capabilities are gated. Security design and privacy review are specified, with no assessment of a running product or legal compliance. Outstanding dependencies and blockers are tracked in [known issues](known-issues.md).

Approve the architecture and foundation scope, resolve [the Laravel support decision](../architecture/decisions/0003-runtime-support.md), and target a reproducible Compose build, scoped authentication, organisation setup, staff layout and CI in Sprint 1. The commercial MVP remains a preliminary 16-week planning target. Product implementation has yet to begin.

## Deliverable index

- [PRD](../product/PRD.md), [functional and non-functional requirements](../product/functional-requirements.md), [business rules](../product/business-rules.md), [module inventory](../product/module-inventory.md) and [screen inventory](../product/screen-inventory.md)
- [Roadmap](../product/implementation-roadmap.md), [task backlog](../product/product-backlog.md) and [sprint acceptance criteria](../product/acceptance-criteria.md)
- [System architecture](../architecture/system-architecture.md), [PostgreSQL design and ERD](../architecture/database-design.md), [API](../architecture/api-architecture.md), [AI](../architecture/ai-architecture.md) and [deployment](../architecture/deployment-architecture.md)
- [Standalone architecture decision](../architecture/decisions/0001-standalone-monolith.md), [lifecycle decision](../architecture/decisions/0002-lifecycle-and-provenance.md) and [runtime decision](../architecture/decisions/0003-runtime-support.md)
- [Google feasibility](../integrations/google-feasibility.md) and [operational gate](../integrations/google-business-profile.md)
- [Threat model](../security/threat-model.md), [privacy and retention](../security/privacy-and-retention.md) and [RBAC matrix](../security/rbac-matrix.md)
- [Design system](../design/design-system.md), [UI guidance](../design/ui-guidelines.md), [test strategy](../qa/test-strategy.md), [AI evaluation](../qa/ai-evaluation.md) and [visual QA plan](../qa/visual-qa-report.md)
- [Local development plan](../deployment/installation-guide.md), [upgrade plan](../deployment/upgrade-guide.md) and [recovery plan](../deployment/backup-and-recovery.md)
- [Administrator guide scope](../user/admin-guide.md), [department guide scope](../user/department-user-guide.md), [customer guide scope](../user/customer-portal-guide.md) and [repository instructions](../../AGENTS.md)

## Documentation verification

Validated 35 Markdown files, 31 required document paths and 43 local links. Coverage includes 24 modules, 13 mandatory journeys and 39 unique work packages.

The first verification run used an incorrect expected backlog count. The corrected check validated all 39 task IDs. Diagram syntax was checked for balanced Markdown fences. Diagram rendering, app tests and container startup remain for the implementation sprints.

## Git

Sprint 0 uses `codex/sprint-0-discovery`. The commit containing this report is the discovery baseline. Only AGENTS.md and docs are in scope for that commit. The KMCH pilot is local and untracked.
