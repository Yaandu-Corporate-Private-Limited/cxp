# Sprint 13.2 enterprise SSO

The optional enterprise entry point supports one configured OpenID Connect issuer. A provider identity links explicitly to an active existing staff account, and users complete the existing Yaandu CX second factor before gaining staff access. Local password sign-in remains available. See the [enterprise SSO setup guide](../deployment/enterprise-sso.md).

The local deployment keeps the feature disabled. Verification uses a synthetic identity provider response and temporary keys. A staging test with the chosen provider and the organisation’s activation approval remain pending.

## Verification

All 53 backend tests passed on SQLite and PostgreSQL. The SSO tests checked the PKCE exchange, state replay, nonce, audience, signature, expiration, explicit subject binding and the local second factor. The browser regression suite passed all nine password sign-in and workspace checks on desktop, tablet and mobile. Type checking, Vitest, Pint and the production asset build passed. The local migration and readiness check passed and the disabled route returned HTTP 404.
