# Google Business Profile operational gate

Live access remains disabled. The current adapter uses synthetic reviews. Record the approved project owner, deployment model, API scopes, permitted actions, verified location mappings and quotas before enabling live access. See [Google feasibility](google-feasibility.md).

## Customer connection

Once enabled, an authorised installation administrator opens **Integration connections → Connect Google Business Profile**. They sign into Google as an owner or manager and approve access on Google's consent screen. Yaandu then lists eligible verified locations, suggests the matching branch when the match is unambiguous, and asks the administrator to confirm. A single location and branch can be preselected. Customers never create an API key, supply a client secret, or set up a Cloud project for this flow.

The operator configures the approved OAuth client and exact callback URL on the server. Google issues OAuth tokens after consent using the `business.manage` scope. Bind the callback to the initiating administrator, installation and session using expiring, single-use state. Recheck authority before saving the confirmed mapping. Keep OAuth tokens encrypted on the server and isolate each installation's authorisation. [Google OAuth setup](https://developers.google.com/my-business/content/oauth-setup)

The first release provides a user-initiated live review view for mapped locations, with pagination. The connection page shows the mapped branch and offers reconnect and disconnect. Explain denied consent, missing verified locations, and expired access in plain language. Disconnect removes the local authorisation and mapping and supports removal of the Google grant. Background fetching and durable review storage require separate approval. [Review listing](https://developers.google.com/my-business/reference/rest/v4/accounts.locations.reviews/list) · [Google API policies](https://developers.google.com/my-business/content/policies)

## Release acceptance

- Confirm Google's approval for Basic API Access and the project ownership and credential model for Yaandu's standalone deployments. Record approval for live, user-initiated review reads.
- Verify consent cancellation and retry, single and multiple location selection, branch confirmation, and recovery from revoked access using synthetic cases and a separately authorised verified profile for live testing.
- Verify that unauthorised staff and other installations cannot complete a callback, read a mapped location, or reuse credentials. Confirm that disconnect takes effect and review content stays out of durable storage, logs, analytics and AI.
