# UI design system specification

Use the semantic tokens in [staff-theme.css](../../resources/css/staff-theme.css) for the staff shell, authentication, customer portal and scoped component styles. Tailwind aliases in app.css consume the same values. Keep organisation overrides scoped to the branded surface.

| Token | Values |
|---|---|
| Typography | Local Inter with Noto Sans Tamil fallback. Staff body 13.5 px at default zoom, portal body 16 px, desktop staff title 24 px at weight 650 and tabular KPI value 32 px. |
| Surface and text | Surface #FFFFFF, canvas #F3F4F8, text #0F1629, muted #586075, border #E5E7EF. Field borders use #788196 for contrast. |
| Interaction | Accent #4F46E5, hover #3930BC. Use the 2 px focus ring with 2 px offset and a light indicator on ink. |
| Status | Danger #C2271A, warning #B45309, success #0A7A4B. Pair colour with an icon or readable status. |
| Space and geometry | 4 px steps, 28 px page inset, 18 px cards and 14 × 18 px table cells with compact responsive overrides. Card radius 14 px, control 10 px, dialog 16 px, chip 20 px. |

Evaluate Reka UI as the headless accessible primitive library and theme it with Tailwind tokens. Validate primitives at Sprint 1 before standardising. Use ECharts for visualisations with accompanying data summary or table, labels, units and actionable drill-down. Use Lucide-style consistent stroke icons with text for unfamiliar actions. Validate contrast for final light, hover, focus and error combinations.

Components include buttons, text and search fields, selects, date pickers, tabs, data table and pagination, saved filters, chart wrappers, status and priority labels, SLA timers, timeline, workflow steps, cards, dialogs, drawers, file uploads, approval and validation controls. Design default, loading, empty, error, success, focus, disabled, read-only and destructive states. Use semantic headings and ensure localized content can wrap.

## Implemented visual baseline

The shared stylesheet is the source of truth for current Vue screens. It uses a locally bundled font, a white surface, cool grey workspace and borders, soft card elevation, and violet for primary actions and selected controls. The computed palette lives in `resources/css/app.css`. Use colour with a descriptive label on urgency, errors and case states. Preserve focus rings on interactive controls and keep the programmatically focused main landmark free of a page-wide outline.

Staff inputs and buttons are 40 px minimum at desktop widths. Narrow staff layouts and public entry screens use 44 px primary controls. Use a 13.5 px staff body, 14 px metadata and labels, and tabular figures for metrics. Filter groups and dense operational lists scale to the available width and wrap without page-level horizontal scroll.

Group staff navigation into service operations, performance and administration. Use a drawer below 768 px and a compact rail at tablet widths. Home shortcuts use the session's existing feature and role visibility. Keep the dominant action separate from view selectors. Operational list rows prioritize the record title, then ownership and state.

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

The layout rules live in `resources/css/staff-shell.css`. Use the shared theme’s semantic accent, danger, muted, border and surface variables for staff styles. Shared staff primitives live under `resources/js/components/staff-ui`. Use their loading, empty, error and focus behavior when building a queue or detail view. Collapse the desktop sidebar to an icon rail at tablet widths and use the keyboard-dismissable drawer on mobile.

The staff date utilities in `resources/js/staff-display.ts` format report periods as UTC calendar dates and convert event timestamps to the available staff time zone. Date filter values stay in the format expected by the API. Trends uses a lazy-loaded SVG and a labelled data table that preserves keyboard drill-down. Measured zero days use muted baseline bars. The table starts with non-zero days and can show the complete series.

Local font versions, licenses, and hashes are in [Font provenance](font-provenance.md). The responsive reference captures and accessibility checks are in [Visual QA](../qa/visual-qa-redesign/README.md).

## Staff theme typography

Change the default staff font in `resources/css/staff-theme.css`. Its `--staff-font` token feeds the staff console, sign-in screens and Tailwind staff font utility. Inter is the default, with Noto Sans Tamil for Tamil glyphs. Organisation settings can select Montserrat, system sans-serif or Georgia for the signed-in console without an application rebuild. Montserrat remains available as an explicit preference.

Staff navigation links and expandable rows share the menu typography tokens in `resources/css/staff-theme.css` at 14 pixels with the default browser text size. Smaller uppercase section captions and count badges are separate from menu row labels.

## C2 shared controls

Use staff-ui FormField for required markers, hints and validation. Give icon buttons an accessible name and supply disabledReason when users need to know how to enable an action. Distinguish denied access from empty results. Keep wide tables scrollable inside their container. Use SegmentedTabs for both underline and segmented navigation.

Use ActionDialog for forms and drawers and ConfirmDialog for destructive confirmations. Focus Cancel first for destructive actions. Return focus to the opener on dismissal. Keep page button rules scoped to their own toolbar so they cannot override dialog actions. Exercise new control states in StaffUiGallery with the production theme.
