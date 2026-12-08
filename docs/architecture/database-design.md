# PostgreSQL design

This is the logical ERD. Module migrations expand table definitions when implemented.

```mermaid
erDiagram
    ORGANISATIONS ||--o{ BRANCHES : contains
    BRANCHES ||--o{ BRANCH_DEPARTMENTS : offers
    DEPARTMENTS ||--o{ BRANCH_DEPARTMENTS : assigned_to
    USERS ||--o{ SCOPED_GRANTS : receives
    ROLES ||--o{ SCOPED_GRANTS : confers
    ROLES ||--o{ ROLE_PERMISSIONS : includes
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : maps
    BRANCHES ||--o{ SCOPED_GRANTS : bounds
    SOURCE_CONNECTIONS ||--o{ INTEGRATION_EVENTS : receives
    SOURCE_CONNECTIONS ||--o{ SYNC_RUNS : schedules
    SOURCE_CONNECTIONS ||--o{ RESTRICTED_CONTENT : may_cache
    CUSTOMERS o|--o{ FEEDBACK : submits
    CUSTOMERS ||--o{ CUSTOMER_CONTACTS : has
    CUSTOMERS ||--o{ CUSTOMER_CONSENTS : records
    BRANCHES ||--o{ FEEDBACK : receives
    FEEDBACK ||--o{ FEEDBACK_ASPECTS : contains
    FEEDBACK_CATEGORIES o|--o{ FEEDBACK_ASPECTS : classifies
    FEEDBACK ||--o| CASES : originates
    USERS ||--o{ CASES : owns
    CASES ||--o{ TICKETS : contains
    BRANCH_DEPARTMENTS ||--o{ TICKETS : handles
    WORKFLOWS ||--|{ WORKFLOW_VERSIONS : publishes
    WORKFLOW_VERSIONS ||--o{ WORKFLOW_TRANSITIONS : defines
    WORKFLOW_VERSIONS ||--o{ TICKETS : governs
    TICKETS ||--o{ TICKET_ASSIGNMENTS : logs
    TICKETS ||--o{ TICKET_DEPENDENCIES : has
    TICKETS ||--o{ TICKET_STATUS_HISTORY : records
    SLA_POLICY_VERSIONS ||--o{ SLA_TIMERS : controls
    TICKETS ||--o{ SLA_TIMERS : tracks
    SLA_TIMERS ||--o{ ESCALATION_EVENTS : raises
    TICKETS ||--o{ RESOLUTION_ACTIONS : records
    RESOLUTION_ACTIONS ||--o{ RESOLUTION_APPROVALS : receives
    RESOLUTION_ACTIONS ||--o{ RESOLUTION_EVIDENCE : contains
    CASES ||--o{ CUSTOMER_VALIDATION_REQUESTS : sends
    CUSTOMER_VALIDATION_REQUESTS ||--o{ CUSTOMER_RESPONSES : records
    CASES ||--o{ PRIVATE_MESSAGES : exchanges
    RESPONSE_DRAFTS ||--o{ RESPONSE_APPROVALS : receives
    RESPONSE_DRAFTS ||--o{ RESPONSE_PUBLICATIONS : publishes
    FEEDBACK ||--o{ AI_PROCESSING_JOBS : queues
    FEEDBACK_ASPECTS ||--o{ CLASSIFICATION_CORRECTIONS : corrects
    FEEDBACK_ASPECTS ||--o{ RECOGNITION_RECORDS : recommends
    ROOT_CAUSE_ANALYSES ||--o{ CORRECTIVE_ACTIONS : plans
    ROOT_CAUSE_ANALYSES ||--o{ PREVENTIVE_ACTIONS : plans
    ROOT_CAUSE_ANALYSES ||--o{ EFFECTIVENESS_REVIEWS : evaluates
```

| Module | Additional entities and integrity |
|---|---|
| Organisation | Singleton organisation row, settings, feature flags, services, holidays, calendars and service mappings. Hierarchy FKs and cycle checks. Branch department join is unique per pair. |
| Identity | Permissions, invites, MFA factors, staff memberships, scoped grants, delegations and sessions. Expiry and revocation checked on every request. Redacted audit stores actor, action, scope, object and timestamp. |
| Intake | Tags and feedback tag join, channel provenance, versioned form and consent, retention policy and optional independently supplied contact. External event unique by connection and provider event ID. Idempotency key bound to operation, principal or intake namespace, and request digest. |
| Casework | Unique opaque public case reference and unique ticket reference. Composite scope FK binds ticket to its branch and department, and parent to the same branch unless an explicit future cross-branch workflow is approved. Separate assignment, comments, activity and dependency histories. Deny dependency cycles. |
| SLA | Calendar and policy versions, workflow rules, escalation rules and timers. Unique escalation by timer, cycle and rule level. Pause intervals and forward-only history. |
| Resolution | Draft versions and approvals tied to exact versions. Attachment metadata holds object key, scan state and expiry. Typed attachment joins cover ticket comments, customer messages and resolution evidence. Surveys and versions preserve interpretation of recorded scores. |
| AI and reporting | Model configurations and job metadata, correction versions, recognition, cases linked to root cause analyses. Notifications, delivery attempts and outbox work each have individual idempotency keys. |
| Privacy | Retention policies and versions, holds, deletion cases and tombstones, restricted content with hard expiry. No FK from durable operational tables into a restricted content store until explicitly approved. |

Use UTC timestamptz with calendar versions carrying IANA zones. Index scoped lists by branch, department and sort key, timer work by active deadline, outbox readiness by available time, and optional source storage by expiry. Restrict durable history payloads to minimum metadata. Encrypt contact and restricted fields under per-installation keys, using a separately keyed deterministic digest only where equality checks are approved. Explicitly model FK deletion behaviour to avoid orphan or resurrection. Hard-delete eligible data and verify propagation under the retention policy.

## Sprint 0 physical design reconciliation

The existing migrations use branch-owned departments. The logical BRANCH_DEPARTMENTS node above represents branch membership in that implementation and does not require a physical join table. Approve this mapping before schema expansion. Declare the case/branch and department/branch keys, same-case ticket activities and dependencies, aspect-to-action lineage, and exact resolution/workflow/SLA revision references in the physical constraint map. Require database enforcement for structural scope and uniqueness. Serialize cycle detection and state transitions in the application transaction where predicates span records. Race tests must run against PostgreSQL.

Use first-party provenance and approved data classes to drive FK cascade, restrict or detach choices. A detached case must remain subject to its own approved retention policy and review of copied content. Design legal holds and purge claims to serialize against one another. Record minimal erase markers and reconcile retries across object storage and derived stores. Restore into quarantine and replay applicable erasures before opening traffic. Restricted source content must stay outside durable operational records and backups unless expressly permitted.
