# Sprint 13.2 managed integration connections

Organisation administrators can create a signed first-party feedback connection for an active branch, rotate its key or revoke it. The signing secret is encrypted in storage and shown at creation or rotation. The connection list displays metadata and the last accepted event. Lifecycle changes are audited without including the secret.

Each connection uses the existing signed payload format and a dedicated event namespace. Rotation invalidates the previous key and preserves the event namespace so retried deliveries still deduplicate. Revocation invalidates the key permanently. The legacy environment-configured endpoint remains available for existing integrations.

The managed endpoint is `POST /api/v1/integrations/feedback/{connection}/events`. See the [operations contract](../../contracts/openapi/operations.yaml) for the signature format. This increment supports inbound feedback. Enterprise SSO remains separate work.

## Verification

All 50 backend tests passed on SQLite and PostgreSQL. Coverage includes connection isolation, credential rotation, replay safety and revocation. Nine Chromium checks passed across desktop, tablet and mobile. The signing secret was hidden before visual captures. Type checking, the production build, Pint and the API contract parse passed. The local migration and readiness check passed.
