# UI design system specification

Use a dense, calm enterprise workspace with a white content plane, neutral supporting surfaces and a restrained violet accent and a midnight navigation rail. The staff shell has a collapsible sidebar, branch selector, global search, notifications and profile controls. The mobile-first branded portal uses its own simple navigation from submission through tracking and validation. Use locally bundled fonts for restricted networks.

| Token | Values |
|---|---|
| Typography | Montserrat with Tamil, Inter and system fallbacks. 13 px metadata, 14 px staff table and form text, 16 px portal body, 20 px section, 26 px page title. Body line height 1.5. Use tabular figures for times and KPI values. |
| Surface and text | White #FFFFFF, workspace #F5F6FB, primary text #182037, secondary #506078, divider #E0E4EF. |
| Interaction | Primary #5242BF with white text, hover #4032A4, focus #175CD3 with 2 px offset. Inactive controls carry a discoverable reason where appropriate. |
| Status | Critical #9E2424, warning #815000, verified #146341, informational #174F96. Use an icon and readable label with colour. |
| Space and geometry | 4, 8, 12, 16, 24, 32 and 48 px rhythm. 4/8 px radius and restrained overlay shadow. 40 px standard staff controls, 44 px portal targets. |

Evaluate Reka UI as the headless accessible primitive library and theme it with Tailwind tokens. Validate primitives at Sprint 1 before standardising. Use ECharts for visualisations with accompanying data summary or table, labels, units and actionable drill-down. Use Lucide-style consistent stroke icons with text for unfamiliar actions. Validate contrast for final light, hover, focus and error combinations.

Components include buttons, text and search fields, selects, date pickers, tabs, data table and pagination, saved filters, chart wrappers, status and priority labels, SLA timers, timeline, workflow steps, cards, dialogs, drawers, file uploads, approval and validation controls. Design default, loading, empty, error, success, focus, disabled, read-only and destructive states. Use semantic headings and ensure localized content can wrap.

## Implemented visual baseline

The shared stylesheet is the source of truth for current Vue screens. It uses a locally bundled font, a white surface, cool grey workspace and borders, soft card elevation, and violet for primary actions and selected controls. The computed palette lives in `resources/css/app.css`. Use colour with a descriptive label on urgency, errors and case states. Preserve focus rings on interactive controls and keep the programmatically focused main landmark free of a page-wide outline.

Staff inputs and buttons are 40 px minimum at desktop widths. Narrow staff layouts and public entry screens use 44 px primary controls. Use a 15 px staff body, 14 px metadata and labels, and tabular figures for metrics. Filter groups and dense operational lists scale to the available width and wrap without page-level horizontal scroll.

Group staff navigation into service operations, performance and administration. At 800 px and below, begin with the menu collapsed. Home shortcuts use the session's existing feature and role visibility. Keep the dominant action separate from view selectors. Operational list rows prioritize the record title, then ownership and state.

Put report action queues above secondary diagnostics. Pair each count with its drill-down and preserve the applied report scope. Include readable values, units and cohort counts with charts. Keep chart lists keyboard-scrollable. Use legible labels and a concise period on role dashboard cards.

Public forms use a single reading column with a full-width primary button. Pair only closely related short fields when width permits. In tracking, show case status and released updates before the resolution decision, then private replies. Present receipts and tracking credentials with enough room for long codes to wrap. The embedded form uses its host page's surface.


## Workspace and entry surfaces

The staff shell uses a dark desktop rail with line icons and a high-contrast selected state. On smaller screens it retains the menu disclosure and grouped navigation. The workspace leads with a route to the feedback inbox and role-appropriate shortcuts. The sign-in view pairs a branded desktop panel with the existing form and reduces to a compact brand header on mobile. Artwork is decorative and local to the stylesheet. It adds no external asset requests.

Inbox and ticket board lanes use a muted background, white cards, and counts scoped to the loaded page. Empty lanes explain that no records are present on that page. Report actions with nonzero counts use a visible tint while retaining their numeric labels and existing drill-downs.

## Staff work and record detail

Lead staff landing pages with scoped work. Queue shortcuts carry the starting filter into the destination. Keep search visible and group less frequent filters behind a disclosure. Display applied filters as removable controls and keep them distinguishable from unapplied inputs.

In a complex case, place the title, status, owner and closure blockers above the section navigation. Keep the queue out of the detail view and restore focus to the originating row when the user closes the case. Separate case overview, departmental tickets, resolution and activity. Use textual labels alongside semantic status colours.

Place account actions behind the avatar, with the navigation and account controls on one header row at small sizes. Use flat white panels for everyday work. Use elevation for menus and overlays.

Customer tracking presents organisation messages and customer replies in chronological order. Keep the resolution decision and private reply form distinct. Make the reference easy to identify and copy.

## Light console and reporting hierarchy

Use a white navigation rail and a pale neutral canvas. Deep teal marks navigation selection, primary actions and data-focused feature panels. Reserve amber for work that needs attention. Use a dark feature panel for a single focal point within a view, with supporting measures on white surfaces.

Compare period counts against one shared scale. Keep both values visible as text, including zero. Render the comparison only when the current scope and edition support it. Present related rates and satisfaction below the feature without giving each metric its own accent.

## Staff console implementation

The staff shell tokens live in `resources/css/staff-shell.css`. Use its semantic accent, danger, muted, border and surface variables for staff styles. Shared staff primitives live under `resources/js/components/staff-ui`. Use their loading, empty, error and focus behavior when building a queue or detail view. Collapse the desktop sidebar to an icon rail at tablet widths and use the keyboard-dismissable drawer on mobile.

The staff date utilities in `resources/js/staff-display.ts` format report periods as UTC calendar dates and convert event timestamps to the available staff time zone. Date filter values stay in the format expected by the API. Trends uses a lazy-loaded SVG and a labelled data table that preserves keyboard drill-down. Measured zero days use muted baseline bars. The table starts with non-zero days and can show the complete series.

Local font versions, licenses, and hashes are in [Font provenance](font-provenance.md). The responsive reference captures and accessibility checks are in [Visual QA](../qa/visual-qa-redesign/README.md).

## Staff theme typography

Change the default staff font in `resources/css/staff-theme.css`. Its `--staff-font` token feeds the staff console, sign-in screens and Tailwind staff font utility. Montserrat is self-hosted, with Noto Sans Tamil for Tamil glyphs and Inter as an additional fallback. Organisation settings can select Montserrat, system sans-serif or Georgia for the signed-in console without an application rebuild. Existing Montserrat preferences select the default face.

Staff navigation links and expandable rows share the menu typography tokens in `resources/css/staff-theme.css` at 14 pixels with the default browser text size. Smaller uppercase section captions and count badges are separate from menu row labels.
