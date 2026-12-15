# Staff console comparison with merged main

Reviewed the 26 PNGs in the supplied Staff Console Redesign archive, including two versions of Workflow notices. The supplied HTML is a bundled design reference. The PNGs provide the visual acceptance states. Use notices v2 for layout while preserving the later explicit request for one compact row per notice.

GitHub main resolved to `43d4cc82ea81f3f35e4f83658c4425fd029315f0`. Its tree (`01723561627055cd9843702bf5b904feb8b380eb`) matched the consolidated checkout used for the local evidence. The desktop review paired each reference with the newest applicable consolidated, B6, or UI-fixes capture. Dataset differences and missing states are called out below. This review used existing captures and did not rerun browser assertions or establish mobile visual parity.

| Reference | Remaining work or verification |
|---|---|
| Workspace | Match the greeting and compact status cards. Capture populated Needs action and deadline rows. The priority split requires scoped source counts. |
| Role dashboards | The selected role is visible. Match the attention banner and card hierarchy with a populated role fixture. |
| Feedback inbox | Align the search, filter chips, list and detail proportions. Verify the selected item's linked action against real permissions. |
| AI classification review | Align the queue density and recommendation panel. The list has identifiers where the reference uses excerpts. |
| Feedback channels | Match the panel header and form spacing. Capture a configured channel alongside the creation form. |
| Cases | Align the filter toolbar and status treatments. Linked ticket progress needs a list projection to match the reference. |
| Tickets list | Align the table filters, selection state and deadline indicators. Bulk assignment and manual escalation require separate backend scope. |
| Ticket detail · Work | Align the header, stepper, feedback and deadline column while keeping the single current primary action. |
| Ticket detail · Evidence | Keep ticket status, feedback and deadline context visible while switching to evidence. Verify the existing upload policies. |
| Ticket detail · Activity | Keep the same ticket context across tabs. Match the activity timeline and composer hierarchy. |
| Reports · Overview | Align filter placement, the Needs attention panel and period comparison. Verify a populated comparison range. |
| Reports · Work queues | Align card spacing and grouping. Verify nonzero queues and drill-downs. |
| Reports · Outcomes | Match the three-column desktop card grid while retaining scoped drill-down links. |
| Reports · Trends | Match chart and sentiment-panel sizing. Verify against the existing 7-day, 30-day and sparse states. |
| Reports · All metrics | Match the dense metric presentation while preserving grouping, search and drill-downs. |
| Report builder | The clipping fix is present. Align checkbox card grid and form layout with the reference. |
| Scheduled reports | Match the main header action and full-width empty state. Verify populated and approval states. |
| Workflow notices | Group header and compact rows are present. Compare multi-ticket grouping and notice emphasis with a populated fixture. |
| Staff · Directory | Directory row actions exist. Verify the selected-user state and keep keyboard access to edit, password reset and status actions. |
| Staff · Roles and permissions | The role list, permission table and duplicate action are present. Match panel spacing and verify both built-in and custom roles. |
| Management assistant | Match the question, suggested prompts and completed answer layout. The available capture shows the input state. |
| Workflow policies | Align the escalation cards and published-versions table. The available capture is in the draft editor state. |
| Operations | Match health and retention cards and the audit table. Capture settled health and populated audit states. Names require an authorised projection. |
| Integration connections | Revoke confirmation exists. Capture the resting state and verify webhook display, copy and action hierarchy. |
| Notification templates | Replace the dropdown layout with a persistent template list and editor with live preview. Preserve revision handling and save/reset behavior. |
| Workflow notices · v2 | Verify open-ticket context, three-row collapse, and single-row actions across multiple groups. |

Before release, capture updated desktop, tablet and mobile states using synthetic fixtures and run the applicable keyboard and role-scoped regression checks. Treat the reference's global search, branch switcher, list projections and bulk actions as separate functionality where the existing staff API cannot support them. Hostinger cutover remains gated on redesign verification and resolving the pending production migrations.
