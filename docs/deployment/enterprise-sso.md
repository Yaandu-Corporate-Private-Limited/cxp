# Enterprise SSO

The optional staff sign-in uses a single OpenID Connect provider with the authorization code flow, S256 PKCE, browser-session state and a signed nonce. The token endpoint uses HTTP Basic client authentication. Yaandu CX verifies RS256 with a pinned provider public key and checks the issuer, single configured audience, subject and freshness. Staff complete Yaandu CX authenticator or recovery-code verification after the provider callback. [OpenID Connect Core](https://openid.net/specs/openid-connect-core-1_0.html#IDTokenValidation) · [RFC 7636](https://www.rfc-editor.org/rfc/rfc7636.html)

## Configure an approved provider

- Register a confidential client and the exact HTTPS callback URI `https://your-cx-host/sso/callback`.
- Set the issuer, authorization endpoint, token endpoint, redirect URI, client ID and secret with the `ENTERPRISE_SSO_` settings in the environment template.
- Put the base64-encoded PEM RSA public signing key in `ENTERPRISE_SSO_PUBLIC_KEY_BASE64`. Use a trusted copy from the provider and update the pin as part of key rotation. The provider must issue RS256 ID tokens with this client as the sole audience.
- Run `docker compose exec app php artisan yaandu:sso-link` for each existing staff account. Enter the subject verified through the provider's administration process. The account needs an active confirmed authenticator.
- Set `ENTERPRISE_SSO_ENABLED=true` and restart the application processes. Test the authorization redirect, callback and local second factor in staging.

The binding is keyed by issuer and subject. Staff keep their existing roles, scopes and password access. Use `yaandu:sso-link --unlink` to remove an identity and block pending SSO entry. Use the existing session revocation controls to terminate a session that has already completed MFA.
