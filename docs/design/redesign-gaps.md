# Staff console redesign gaps

## B1 shell

| Reference element | Current behavior |
|---|---|
| Global search and Ctrl K | The shell displays a disabled search field and explains the available page filters. The shortcut is a reference hint. The console has page-specific search, with no shared search endpoint. |
| Active branch and branch switcher | Staff structure data can identify a branch when exactly one accessible branch is active. The sidebar omits a branch label in other cases. The shell disables switching because the current product applies branch filters per page. |
| Sidebar counts | Pills use the role dashboard's scoped period counts when it returns the relevant metrics. Cases shows open cases. Tickets shows tickets with breached deadlines. Feedback shows feedback awaiting triage. |
| Unread notifications | The bell reflects unread notices in the current scoped endpoint response, limited to the latest 50. It refreshes on workspace load, periodically, and after marking a notice read. The API supplies no separate account-wide unread total. |
| Organisation time zone | The staff identity response omits organisation timezone. Check permitted settings projections and cover the gap before changing page-level date formatting. |
| Inter coverage | Inter subsets from the reference bundle cover the scripts in the supplied font CSS. Tamil uses the platform fallback. |
| Compact search field | The placeholder can clip at rail widths. The full disabled-state explanation remains available on hover and keyboard focus. |
