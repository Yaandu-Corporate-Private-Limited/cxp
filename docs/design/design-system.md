# UI design system specification

Use a dense, calm enterprise workspace with a white content plane, neutral supporting surfaces and a restrained teal accent. The staff shell has a collapsible sidebar, branch selector, global search, notifications and profile controls. The mobile-first branded portal uses its own simple navigation from submission through tracking and validation. Use locally bundled fonts for restricted networks.

| Token | Values |
|---|---|
| Typography | Inter with system fallback. 13 px metadata, 14 px staff table and form text, 16 px portal body, 20 px section, 26 px page title. Body line height 1.5. Use tabular figures for times and KPI values. |
| Surface and text | White #FFFFFF, workspace #F5F7F8, primary text #18242D, secondary #475662, divider #D8E0E5. |
| Interaction | Primary #09665F with white text, hover #08544E, focus #175CD3 with 2 px offset. Inactive controls carry a discoverable reason where appropriate. |
| Status | Critical #9E2424, warning #815000, verified #146341, informational #174F96. Use an icon and readable label with colour. |
| Space and geometry | 4, 8, 12, 16, 24, 32 and 48 px rhythm. 4/8 px radius and restrained overlay shadow. 40 px standard staff controls, 44 px portal targets. |

Evaluate Reka UI as the headless accessible primitive library and theme it with Tailwind tokens. Validate primitives at Sprint 1 before standardising. Use ECharts for visualisations with accompanying data summary or table, labels, units and actionable drill-down. Use Lucide-style consistent stroke icons with text for unfamiliar actions. Validate contrast for final light, hover, focus and error combinations.

Components include buttons, text and search fields, selects, date pickers, tabs, data table and pagination, saved filters, chart wrappers, status and priority labels, SLA timers, timeline, workflow steps, cards, dialogs, drawers, file uploads, approval and validation controls. Design default, loading, empty, error, success, focus, disabled, read-only and destructive states. Use semantic headings and ensure localized content can wrap.

## Implemented visual baseline

The shared stylesheet is the source of truth for current Vue screens. It uses a local system font stack, a white surface, cool grey workspace and borders, soft card elevation, and teal for primary actions and selected controls. The computed palette lives in `resources/css/app.css`. Use colour with a descriptive label on urgency, errors and case states. Preserve focus rings on interactive controls and keep the programmatically focused main landmark free of a page-wide outline.

Staff inputs and buttons are 40 px minimum at desktop widths. Narrow staff layouts and public entry screens use 44 px primary controls. Use a 15 px staff body, 14 px metadata and labels, and tabular figures for metrics. Filter groups and dense operational lists scale to the available width and wrap without page-level horizontal scroll.

Group staff navigation into service operations, performance and administration. At 800 px and below, begin with the menu collapsed. Home shortcuts use the session's existing feature and role visibility. Keep the dominant action separate from view selectors. Operational list rows prioritize the record title, then ownership and state.

Put report action queues above secondary diagnostics. Pair each count with its drill-down and preserve the applied report scope. Include readable values, units and cohort counts with charts. Keep chart lists keyboard-scrollable. Use legible labels and a concise period on role dashboard cards.

Public forms use a single reading column with a full-width primary button. Pair only closely related short fields when width permits. In tracking, show case status and released updates before the resolution decision, then private replies. Present receipts and tracking credentials with enough room for long codes to wrap. The embedded form uses its host page's surface.
